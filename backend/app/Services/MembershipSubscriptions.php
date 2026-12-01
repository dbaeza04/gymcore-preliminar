<?php

namespace App\Services;

use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MembershipSubscriptions
{
    public function __construct(private MercadoPago $provider, private PaymentService $payments) {}

    public function current(User $user): ?MembershipSubscription
    {
        return MembershipSubscription::where('user_id', $user->id)
            ->where('status', '!=', 'cancelled')->latest('id')->first();
    }

    public function start(User $user, MembershipPlan $plan): MembershipSubscription
    {
        abort_unless($this->provider->configured(), 503, 'La renovación automática requiere Mercado Pago.');
        $result = Cache::lock('membership-subscription:'.$user->id, 30)->get(function () use ($user, $plan) {
            $subscription = $this->current($user);
            if ($subscription) {
                abort_unless($subscription->membership_plan_id === $plan->id, 409,
                    'Cancela la renovación actual antes de elegir otro plan.');
                if ($subscription->provider_id) {
                    return $subscription;
                }
            } else {
                abort_unless($plan->is_active && (float) $plan->price > 0 && $plan->duration_days > 0, 422,
                    'Selecciona un plan de pago vigente.');
                $subscription = MembershipSubscription::create([
                    'user_id' => $user->id,
                    'membership_plan_id' => $plan->id,
                    'reference' => (string) Str::uuid(),
                    'amount' => $plan->price,
                    'duration_days' => $plan->duration_days,
                ]);
            }

            $resource = $this->provider->request()
                ->withHeader('X-Idempotency-Key', $subscription->reference)
                ->post('/preapproval', [
                    'reason' => 'GymCore - '.$plan->name,
                    'external_reference' => $subscription->reference,
                    'payer_email' => $user->email,
                    'back_url' => rtrim(config('app.frontend_url'), '/').'/app?section=store',
                    'auto_recurring' => [
                        'frequency' => $subscription->duration_days,
                        'frequency_type' => 'days',
                        'transaction_amount' => (float) $subscription->amount,
                        'currency_id' => 'MXN',
                    ],
                    'status' => 'pending',
                ])->throw()->json();

            $this->sync($resource);
            $subscription->refresh();
            abort_unless($subscription->provider_id && $subscription->checkout_url, 502,
                'Mercado Pago no devolvió un enlace para autorizar la renovación.');

            return $subscription;
        });

        abort_unless($result, 409, 'La renovación se está procesando. Intenta de nuevo en unos segundos.');

        return $result;
    }

    public function cancel(User $user, MembershipSubscription $subscription): MembershipSubscription
    {
        abort_unless($subscription->user_id === $user->id, 404);
        abort_unless($this->provider->configured(), 503, 'La conexión con Mercado Pago no está configurada.');
        $result = Cache::lock('membership-subscription:'.$user->id, 30)->get(function () use ($subscription) {
            $subscription->refresh();
            if ($subscription->status === 'cancelled') {
                return $subscription;
            }

            if ($subscription->provider_id) {
                $resource = $this->provider->request()->put('/preapproval/'.rawurlencode($subscription->provider_id), [
                    'status' => 'canceled',
                ])->throw()->json();
                abort_unless(in_array($resource['status'] ?? '', ['canceled', 'cancelled'], true), 502,
                    'Mercado Pago aún no confirmó la cancelación.');
            }

            $subscription->update(['status' => 'cancelled', 'checkout_url' => null]);

            return $subscription;
        });

        abort_unless($result, 409, 'La renovación se está procesando. Intenta de nuevo en unos segundos.');

        return $result;
    }

    public function sync(array $resource): void
    {
        $reference = $resource['external_reference'] ?? null;
        $providerId = (string) ($resource['id'] ?? '');
        $status = match ($resource['status'] ?? '') {
            'pending', 'authorized', 'paused' => $resource['status'],
            'cancelled', 'canceled' => 'cancelled',
            default => null,
        };

        if (!$reference || !$providerId || !$status) {
            return;
        }

        DB::transaction(function () use ($reference, $providerId, $status, $resource) {
            $subscription = MembershipSubscription::where('reference', $reference)->lockForUpdate()->first();
            if (!$subscription || $subscription->status === 'cancelled'
                || ($subscription->provider_id && $subscription->provider_id !== $providerId)) {
                return;
            }

            $checkout = $resource['init_point'] ?? $subscription->checkout_url;
            $subscription->update([
                'provider_id' => $providerId,
                'status' => $status,
                'checkout_url' => $status === 'pending' ? $checkout : null,
            ]);
        }, 3);
    }

    public function receiveInvoice(array $invoice): void
    {
        $reference = $invoice['external_reference'] ?? null;
        $providerId = (string) ($invoice['preapproval_id'] ?? '');
        $invoiceId = (string) ($invoice['id'] ?? '');
        $paymentId = (string) ($invoice['payment']['id'] ?? '');
        if (!$reference || !$providerId || !ctype_digit($invoiceId) || !ctype_digit($paymentId)) {
            return;
        }

        $subscription = MembershipSubscription::where('reference', $reference)->first();
        if (!$subscription) {
            return;
        }

        if (!$subscription->provider_id) {
            $resource = $this->provider->request()->get('/preapproval/'.rawurlencode($providerId))->throw()->json();
            if (($resource['external_reference'] ?? null) !== $reference || (string) ($resource['id'] ?? '') !== $providerId) {
                return;
            }
            $this->sync($resource);
        } elseif ($subscription->provider_id !== $providerId) {
            return;
        }

        $charge = $this->provider->request()->get('/v1/payments/'.$paymentId)->throw()->json();
        if ((string) ($charge['id'] ?? '') !== $paymentId || !$this->provider->acceptsChargeMode($charge)) {
            return;
        }

        DB::transaction(function () use ($reference, $providerId, $invoiceId, $paymentId, $invoice, $charge) {
            $subscription = MembershipSubscription::where('reference', $reference)->lockForUpdate()->first();
            if (!$subscription || $subscription->provider_id !== $providerId
                || !$this->provider->matchesAmount($invoice, $subscription->amount, 'MXN')
                || !$this->provider->matchesAmount($charge, $subscription->amount, 'MXN')) {
                return;
            }

            $providerReference = 'subscription-invoice:'.$invoiceId;
            $existingPayment = Payment::where('provider_reference', $providerReference)->lockForUpdate()->first();
            if (in_array($charge['status'] ?? '', ['refunded', 'charged_back'], true)) {
                if ($existingPayment && (string) $existingPayment->webhook_metadata['mercadopago_payment_id'] === $paymentId) {
                    $existingPayment->update(['status' => 'refunded']);
                }

                return;
            }

            if (($invoice['payment']['status'] ?? null) !== 'approved'
                || ($charge['status'] ?? null) !== 'approved' || $existingPayment) {
                return;
            }

            $payment = Payment::create([
                'user_id' => $subscription->user_id,
                'provider' => 'mercadopago',
                'provider_reference' => $providerReference,
                'status' => 'pending',
                'amount' => $subscription->amount,
                'currency' => 'MXN',
                'receipt_number' => 'GC-'.now()->format('ymd').'-'.Str::upper(Str::random(7)),
                'webhook_metadata' => [
                    'kind' => 'membership',
                    'payload' => [
                        'membership_plan_id' => $subscription->membership_plan_id,
                        'duration_days' => $subscription->duration_days,
                    ],
                    'subscription_id' => $subscription->id,
                    'mercadopago_payment_id' => $paymentId,
                    'sandbox_mode' => false,
                ],
            ]);

            $this->payments->finalize($payment);
        }, 3);
    }
}
