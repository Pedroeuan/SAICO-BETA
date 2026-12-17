<?php

namespace App\Services\Mobile;

use App\Models\Vehiculos\CargaCombustible;
use App\Models\Vehiculos\Vehiculo;
use App\Services\Vehiculos\CargaCombustibleService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MobileFuelService
{
    public function __construct(private readonly CargaCombustibleService $fuel) {}

    public function create(Vehiculo $vehicle, array $payload, int $userId): array
    {
        // Use the existing database cache on the SAME connection so the receipt
        // and fuel record commit together. The vehicle row serializes retries.
        $cacheConnection = config('cache.stores.database.connection') ?? config('database.default');
        abort_unless($cacheConnection === config('database.default'), 503, 'La caché de combustible requiere la misma conexión de base de datos.');
        $key = 'mobile:fuel:'.$userId.':'.$vehicle->id.':'.$payload['idempotency_key'];
        unset($payload['idempotency_key']);
        $canonical = $payload;
        if (($canonical['ticket_url'] ?? null) instanceof UploadedFile) {
            $canonical['ticket_url'] = hash_file('sha256', $canonical['ticket_url']->getRealPath());
        }
        ksort($canonical);
        $fingerprint = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($vehicle, $payload, $key, $fingerprint) {
            $locked = Vehiculo::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $cache = Cache::store('database');
            $previous = $cache->get($key);
            if ($previous !== null) {
                if (! hash_equals($previous['fingerprint'], $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Este envío ya se utilizó con otros datos. Revisa el historial antes de registrar otra carga.']);
                }
                $fuel = CargaCombustible::where('vehiculo_id', $locked->id)->find($previous['id']);
                abort_unless($fuel, 409, 'La carga original ya no está disponible. Revisa el historial.');
                return ['fuel' => $fuel, 'replayed' => true];
            }
            // Vehiculo::saving deletes expired PDFs. Registering fuel must not
            // remove historical documents or refresh unrelated documentation.
            $fuel = Vehiculo::withoutEvents(fn () => $this->fuel->create($locked, $payload));
            if (! $cache->put($key, ['id' => $fuel->id, 'fingerprint' => $fingerprint], now()->addDay())) {
                throw new \RuntimeException('Could not persist fuel receipt.');
            }
            return ['fuel' => $fuel, 'replayed' => false];
        });
    }
}
