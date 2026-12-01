<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\MercadoPago;
use App\Services\MembershipSubscriptions;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MercadoPagoWebhookController extends Controller
{
    public function __construct(
        private MercadoPago $provider,
        private PaymentService $payments,
        private MembershipSubscriptions $subscriptions,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->provider->configured(), 503, 'Mercado Pago requiere credenciales y una firma de webhook.');

        $id = (string) ($request->query('data_id') ?? $request->input('data.id', ''));
        $topic = $request->query('type', $request->input('type', 'payment'));
        $requestId = (string) $request->header('x-request-id');
        $parts = [];
        foreach (explode(',', (string) $request->header('x-signature')) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[trim($key)] = trim($value);
        }

        abort_unless(preg_match('/^[a-z0-9-]{1,80}$/iD', $id) && $requestId
            && ctype_digit($parts['ts'] ?? '') && isset($parts['v1']), 401, 'Firma de Mercado Pago incompleta.');
        $manifest = 'id:'.strtolower($id).';request-id:'.$requestId.';ts:'.$parts['ts'].';';
        abort_unless(hash_equals(hash_hmac('sha256', $manifest, config('services.mercadopago.webhook_secret')), $parts['v1']),
            401, 'Firma de Mercado Pago inválida.');

        try {
            if ($topic === 'subscription_preapproval') {
                $resource = $this->provider->request()->get('/preapproval/'.$id)->throw()->json();
                if ((string) ($resource['id'] ?? '') === $id) {
                    $this->subscriptions->sync($resource);
                }
            } elseif ($topic === 'subscription_authorized_payment' && ctype_digit($id)) {
                $invoice = $this->provider->request()->get('/authorized_payments/'.$id)->throw()->json();
                if ((string) ($invoice['id'] ?? '') === $id) {
                    $this->subscriptions->receiveInvoice($invoice);
                }
            } elseif ($topic === 'payment' && ctype_digit($id)) {
                $this->receivePayment($id);
            }
        } catch (Throwable $e) {
            Log::warning('No se pudo procesar un evento de Mercado Pago.', [
                'topic' => $topic, 'resource' => $id, 'error' => $e::class,
            ]);

            return response()->json(['message' => 'Mercado Pago aún no pudo verificarse.'], 503);
        }

        return response()->json(['received' => true]);
    }

    private function receivePayment(string $id): void
    {
        $charge = $this->provider->request()->get('/v1/payments/'.$id)->throw()->json();
        if ((string) ($charge['id'] ?? '') !== $id || !$this->provider->acceptsChargeMode($charge)) {
            return;
        }

        $reference = (string) ($charge['external_reference'] ?? '');
        $status = $charge['status'] ?? '';

        DB::transaction(function () use ($reference, $status, $charge, $id) {
            $query = Payment::where('provider', 'mercadopago');
            $payment = ctype_digit($reference)
                ? $query->whereKey($reference)->lockForUpdate()->first()
                : $query->where('webhook_metadata->mercadopago_payment_id', $id)->lockForUpdate()->first();
            if (!$payment || ($payment->webhook_metadata['sandbox_mode'] ?? false)
                || !$this->provider->matchesAmount($charge, $payment->amount, $payment->currency)) {
                return;
            }

            $prior = $payment->webhook_metadata['mercadopago_payment_id'] ?? null;
            if ($prior && $prior !== $id) {
                return;
            }

            if (in_array($status, ['refunded', 'charged_back'], true) && $payment->status === 'paid') {
                $payment->update(['status' => 'refunded']);

                return;
            }

            if (!ctype_digit($reference) || in_array($payment->status, ['paid', 'refunded'], true)) {
                return;
            }

            if ($status === 'approved') {
                $this->payments->finalize($payment, ['mercadopago_payment_id' => $id, 'provider_status' => $status]);
            } elseif (in_array($status, ['rejected', 'cancelled', 'canceled'], true)) {
                $payment->update(['status' => 'failed']);
            }
        }, 3);
    }
}
