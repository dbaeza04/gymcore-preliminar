<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{User, WearableConnection};
use App\Services\{GoogleHealth, WearableImport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WearableController extends Controller
{
    private const FILE_PROVIDERS = ['apple_watch', 'garmin_import', 'google_fit_import'];

    public function __construct(private GoogleHealth $google)
    {
    }

    public function index(Request $request)
    {
        $connections = WearableConnection::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('provider', [...self::FILE_PROVIDERS, 'google_health'])
            ->with(['metrics' => fn ($query) => $query->latest('measured_at')->limit(7)])
            ->get();

        return response()->json(['data' => $connections, 'google_health_available' => $this->google->configured()]);
    }

    public function import(Request $request, WearableImport $import)
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(self::FILE_PROVIDERS)],
            'file' => ['required', 'file', 'max:51200'],
        ], ['file.max' => 'El archivo debe pesar como máximo 50 MB.', 'file.uploaded' => 'No se pudo cargar el archivo. El límite es de 50 MB.'], ['file' => 'archivo']);
        $file = $data['file'];
        $extensions = match ($data['provider']) {
            'apple_watch' => ['xml', 'zip'],
            'google_fit_import' => ['csv', 'zip'],
            'garmin_import' => ['csv'],
        };
        abort_unless(in_array(strtolower($file->getClientOriginalExtension()), $extensions, true), 422,
            'El tipo de archivo no corresponde a la fuente seleccionada.');
        $days = $import->read($data['provider'], $file);

        DB::transaction(function () use ($request, $data, $days) {
            $connection = $this->connection($request->user(), $data['provider']);
            $connection->update(['connected_at' => now()]);
            $this->saveDays($connection, $days);
        });

        return response()->json(['days' => count($days)], 201);
    }

    public function beginGoogleAuthorization(Request $request)
    {
        return response()->json(['url' => $this->google->authorizationUrl($request->user())]);
    }

    public function complete(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:4096', 'state' => 'required|alpha_num:ascii|size:64']);
        $refreshToken = $this->google->exchange($request->user(), $data['code'], $data['state']);

        DB::transaction(function () use ($request, $refreshToken) {
            $connection = $this->connection($request->user(), 'google_health');
            if ($connection->refresh_token !== $refreshToken) {
                $connection->metrics()->delete();
            }
            $connection->update(['refresh_token' => $refreshToken, 'connected_at' => now()]);
        });

        return response()->json(['message' => 'Google Health se conectó. Ya puedes sincronizar tus pasos.']);
    }

    public function sync(Request $request)
    {
        $connection = WearableConnection::where('user_id', $request->user()->id)
            ->where('provider', 'google_health')->first();
        abort_unless($connection?->refresh_token, 422, 'Conecta Google Health antes de sincronizar.');
        $days = $this->google->dailySteps($connection->refresh_token);

        DB::transaction(function () use ($request, $connection, $days) {
            $this->lockUser($request->user());
            $current = WearableConnection::find($connection->id);
            abort_unless($current && $current->getRawOriginal('refresh_token') === $connection->getRawOriginal('refresh_token'),
                409, 'La conexión cambió. Intenta sincronizar de nuevo.');
            $this->saveDays($current, $days);
        });

        return response()->json(['days' => count($days)]);
    }

    public function remove(Request $request, string $provider)
    {
        abort_unless(in_array($provider, [...self::FILE_PROVIDERS, 'google_health'], true), 404);
        $refreshToken = DB::transaction(function () use ($request, $provider) {
            $this->lockUser($request->user());
            $connection = WearableConnection::where('user_id', $request->user()->id)
                ->where('provider', $provider)->first();

            $token = $provider === 'google_health' ? $connection?->refresh_token : null;
            $connection?->delete();

            return $token;
        });

        if ($refreshToken && !$this->google->revoke($refreshToken)) {
            return response()->json(['message' => 'Se retiró el acceso en GymCore. También puedes revocarlo en tu Cuenta de Google.']);
        }

        return response()->json(['message' => 'Se eliminaron los datos de la fuente de tu cuenta.']);
    }

    private function connection(User $user, string $provider): WearableConnection
    {
        $this->lockUser($user);

        return WearableConnection::firstOrCreate(['user_id' => $user->id, 'provider' => $provider]);
    }

    private function lockUser(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function saveDays(WearableConnection $connection, array $days): void
    {
        foreach ($days as $date => $values) {
            $connection->metrics()->updateOrCreate(['measured_at' => $date.' 12:00:00'], $values);
        }
    }
}
