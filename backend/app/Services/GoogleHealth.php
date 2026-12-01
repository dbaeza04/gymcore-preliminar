<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleHealth
{
    private const SCOPE = 'https://www.googleapis.com/auth/googlehealth.activity_and_fitness.readonly';
    private const API = 'https://health.googleapis.com/v4/users/me';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function configured(): bool
    {
        return filled(config('services.google_health.client_id'))
            && filled(config('services.google_health.client_secret'))
            && filled(config('services.google_health.redirect_uri'));
    }

    public function authorizationUrl(User $user): string
    {
        $this->requireConfiguration();
        $state = Str::random(64);
        $verifier = Str::random(64);
        Cache::put($this->key($user, $state), $verifier, now()->addMinutes(10));

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_health.client_id'),
            'redirect_uri' => config('services.google_health.redirect_uri'),
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'scope' => self::SCOPE,
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(User $user, string $code, string $state): string
    {
        $this->requireConfiguration();
        $key = $this->key($user, $state);
        $verifier = Cache::lock($key.':lock', 10)->get(fn () => Cache::pull($key));
        abort_unless(is_string($verifier), 422, 'La autorización caducó. Inicia la conexión nuevamente.');

        $tokens = $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('services.google_health.redirect_uri'),
            'code_verifier' => $verifier,
        ]);
        abort_unless(in_array(self::SCOPE, explode(' ', (string) ($tokens['scope'] ?? '')), true)
            && is_string($tokens['refresh_token'] ?? null), 422, 'Autoriza la lectura de actividad para conectar Google Health.');

        try {
            $identity = Http::timeout(10)->acceptJson()->withToken($tokens['access_token'])->get(self::API.'/identity');
        } catch (ConnectionException) {
            abort(502, 'Google Health no respondió. Intenta conectarlo de nuevo.');
        }
        abort_unless($identity->successful(), 422, 'Abre Google Health y vincula tu cuenta de Google antes de autorizar GymCore.');

        return $tokens['refresh_token'];
    }

    public function dailySteps(string $refreshToken): array
    {
        $this->requireConfiguration();
        $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
        try {
            $response = Http::timeout(10)->acceptJson()->withToken($tokens['access_token'])
                ->post(self::API.'/dataTypes/steps/dataPoints:dailyRollUp', [
                    'range' => ['start' => $this->civilDate(today()->subDays(29)), 'end' => $this->civilDate(today()->addDay())],
                    'windowSizeDays' => 1,
                ]);
        } catch (ConnectionException) {
            abort(502, 'Google Health no respondió. Intenta sincronizar más tarde.');
        }
        abort_if($response->forbidden(), 422, 'Google Health rechazó el acceso. Vuelve a conectar la cuenta y autoriza la actividad.');
        abort_unless($response->successful(), 502, 'No se pudieron obtener los pasos de Google Health.');

        $days = [];
        foreach ($response->json('rollupDataPoints', []) as $point) {
            $date = $point['civilStartTime']['date'] ?? [];
            $count = filter_var($point['steps']['countSum'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 1000000],
            ]);
            if (isset($date['year'], $date['month'], $date['day']) && $count !== false
                && checkdate($date['month'], $date['day'], $date['year'])) {
                $days[sprintf('%04d-%02d-%02d', $date['year'], $date['month'], $date['day'])] = [
                    'steps' => $count, 'calories' => null, 'heart_rate' => null,
                ];
            }
        }

        return $days;
    }

    public function revoke(string $refreshToken): bool
    {
        try {
            return Http::asForm()->timeout(5)->post('https://oauth2.googleapis.com/revoke', ['token' => $refreshToken])
                ->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    private function key(User $user, string $state): string
    {
        return 'google-health:'.$user->id.':'.hash('sha256', $state);
    }

    private function token(array $parameters): array
    {
        try {
            $response = Http::asForm()->timeout(10)->acceptJson()->post(self::TOKEN_URL, $parameters + [
                'client_id' => config('services.google_health.client_id'),
                'client_secret' => config('services.google_health.client_secret'),
            ]);
        } catch (ConnectionException) {
            abort(502, 'Google no respondió. Inténtalo más tarde.');
        }

        abort_if($response->json('error') === 'invalid_grant', 422, 'La autorización de Google caducó o se revocó. Vuelve a conectar tu cuenta.');
        abort_unless($response->successful() && is_string($response->json('access_token')), 502, 'Google no pudo autorizar la conexión.');

        return $response->json();
    }

    private function civilDate(CarbonInterface $date): array
    {
        return ['date' => ['year' => $date->year, 'month' => $date->month, 'day' => $date->day], 'time' => ['hours' => 0]];
    }

    private function requireConfiguration(): void
    {
        abort_unless($this->configured(), 503, 'El administrador aún debe configurar Google Health.');
    }
}
