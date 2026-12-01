<?php
return [
    'google_health' => [
        'client_id' => env('GOOGLE_HEALTH_CLIENT_ID'),
        'client_secret' => env('GOOGLE_HEALTH_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_HEALTH_REDIRECT_URI'),
    ],
    'google'=>['client_id'=>env('GOOGLE_CLIENT_ID'),'client_secret'=>env('GOOGLE_CLIENT_SECRET'),'redirect'=>env('GOOGLE_REDIRECT_URI')],'mercadopago'=>['access_token'=>env('MERCADOPAGO_ACCESS_TOKEN'),'webhook_secret'=>env('MERCADOPAGO_WEBHOOK_SECRET'),'sandbox_fallback'=>env('PAYMENT_SANDBOX_FALLBACK',true)],'google_pay'=>['merchant_id'=>env('GOOGLE_PAY_MERCHANT_ID'),'environment'=>env('GOOGLE_PAY_ENVIRONMENT','TEST'),'sandbox_fallback'=>env('PAYMENT_SANDBOX_FALLBACK',true)],'postmark'=>['token'=>env('POSTMARK_TOKEN')]];
