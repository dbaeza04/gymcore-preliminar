<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class MercadoPago
{
    public function configured(): bool
    {
        return filled(config('services.mercadopago.access_token'))
            && filled(config('services.mercadopago.webhook_secret'));
    }

    public function request(): PendingRequest
    {
        return Http::baseUrl('https://api.mercadopago.com')
            ->withToken(config('services.mercadopago.access_token'))
            ->acceptJson()->connectTimeout(4)->timeout(10);
    }

    public function acceptsChargeMode(array $charge): bool
    {
        return ($charge['live_mode'] ?? false) === true || app()->environment('local', 'pilot', 'testing');
    }

    public function matchesAmount(array $charge, string $amount, string $currency): bool
    {
        return ($charge['currency_id'] ?? null) === $currency
            && is_numeric($charge['transaction_amount'] ?? null)
            && number_format((float) $charge['transaction_amount'], 2, '.', '') === $amount;
    }
}
