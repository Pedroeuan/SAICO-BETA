<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AcademicFuelTest extends TestCase
{
    private string $url = '/api/mobile/v1/academico/combustible/predecir';
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'academic_test', 'database.connections.academic_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array']);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('rol'); $t->timestamps(); });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token', 64)->unique();
            $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable(); $t->timestamps();
        });
        DB::table('users')->insert(['id' => 1, 'rol' => 'Administrador']);
        $user = User::findOrFail(1);
        $this->token = $user->createToken('isolated-academic-test')->plainTextToken;
    }

    protected function tearDown(): void
    {
        DB::purge('academic_test');
        parent::tearDown();
    }

    private function headers(): array { return ['Authorization' => 'Bearer '.$this->token]; }

    public function test_authentication_and_existing_permission(): void
    {
        $this->postJson($this->url, ['vehiculo_id' => 1, 'kilometros' => 300])->assertUnauthorized();
        $this->getJson('/api/mobile/v1/academico/combustible/modelo')->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer invalid'])->postJson($this->url, [])->assertUnauthorized();
        DB::table('users')->update(['rol' => 'Operador']);
        $this->postJson($this->url, ['vehiculo_id' => 1, 'kilometros' => 300], $this->headers())->assertForbidden();
    }

    public function test_calculation_uses_each_vehicles_records_without_any_sql_write(): void
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (! preg_match('/^\s*(select|pragma)\b/i', $query->sql)) $writes[] = $query->sql;
        });
        $model = $this->getJson('/api/mobile/v1/academico/combustible/modelo', $this->headers())->assertOk();
        foreach ($model->json('data.vehiculos') as $vehicle) {
            $line = $vehicle['linea'];
            $km = ($line['rango_km'][0] + $line['rango_km'][1]) / 2;
            if (empty($line['puntos'])) {
                $this->postJson($this->url, ['vehiculo_id' => $vehicle['id'], 'kilometros' => $km], $this->headers())
                    ->assertUnprocessable()->assertJsonValidationErrors('vehiculo_id');
                continue;
            }
            $response = $this->postJson($this->url, ['vehiculo_id' => $vehicle['id'], 'kilometros' => $km], $this->headers())
                ->assertOk()->assertJsonPath('data.procedencia', 'REGISTROS_VEHICULO')
                ->assertJsonPath('data.uso_operativo', false)->assertJsonPath('data.unidad', 'MXN')
                ->assertJsonPath('data.modelo', 'lineal_km_vehiculo')->assertJsonPath('data.version', 'fase4_v1');
            $expected = ($line['pendiente_mxn_km'] * $km) + $line['intercepto_mxn'];
            $this->assertEqualsWithDelta($expected, $response->json('data.estimado_sintetico_mxn'), 1e-6);
        }
        $this->assertSame([], $writes, 'Even token timestamps must remain unchanged');
        $this->assertNull(DB::table('personal_access_tokens')->value('last_used_at'));
    }

    public function test_invalid_inputs_are_json_without_launching_python(): void
    {
        foreach ([0, -1, 'invalid', true, [], null] as $km) {
            $this->postJson($this->url, ['vehiculo_id' => 3, 'kilometros' => $km], $this->headers())
                ->assertUnprocessable()->assertJsonValidationErrors('kilometros');
        }
        foreach ([8, 999] as $id) {
            $this->postJson($this->url, ['vehiculo_id' => $id, 'kilometros' => 300], $this->headers())
                ->assertUnprocessable()->assertJsonValidationErrors('vehiculo_id');
        }
        // Vehicle 1 has no fuel records, so it must not draw/calculate anything.
        $this->postJson($this->url, ['vehiculo_id' => 1, 'kilometros' => 300], $this->headers())
            ->assertUnprocessable()->assertJsonValidationErrors('vehiculo_id');
        $this->postJson($this->url, ['vehiculo_id' => '1;whoami', 'kilometros' => 300], $this->headers())
            ->assertUnprocessable()->assertJsonValidationErrors('vehiculo_id');
    }

    public function test_distance_outside_training_range_is_extrapolated(): void
    {
        $response = $this->postJson($this->url, ['vehiculo_id' => 3, 'kilometros' => 2000], $this->headers())
            ->assertOk()->assertJsonPath('data.fuera_de_rango', true)
            ->assertJsonPath('data.modelo', 'lineal_km_vehiculo');
        $this->assertGreaterThan(0, $response->json('data.estimado_sintetico_mxn'));
        $this->assertNotSame('', $response->json('data.advertencia'));
    }

    public function test_missing_model_and_load_records_are_controlled(): void
    {
        $original = config('academic_fuel.artifacts');
        config(['academic_fuel.artifacts' => storage_path('app/nonexistent-academic-model')]);
        $this->postJson($this->url, ['vehiculo_id' => 3, 'kilometros' => 300], $this->headers())
            ->assertStatus(503)->assertJsonPath('code', 'MODELO_NO_DISPONIBLE');
        config(['academic_fuel.artifacts' => $original,
            'academic_fuel.loads_artifact' => storage_path('app/nonexistent-loads.json')]);
        $this->postJson($this->url, ['vehiculo_id' => 3, 'kilometros' => 300], $this->headers())
            ->assertUnprocessable()->assertJsonValidationErrors('vehiculo_id');
    }

    public function test_model_information_is_from_verified_artifacts(): void
    {
        $response = $this->getJson('/api/mobile/v1/academico/combustible/modelo', $this->headers())->assertOk()
            ->assertJsonPath('data.observaciones', 32)->assertJsonCount(8, 'data.vehiculos')
            ->assertJsonPath('data.metricas_temporales.2.mae_mxn', 66.86254553217958);
        $loads = json_decode(file_get_contents(config('academic_fuel.loads_artifact')), true, 512, JSON_THROW_ON_ERROR);
        $counts = [];
        foreach ($loads as $load) {
            $id = (int) $load['vehiculo_id'];
            if (is_numeric($load['km_recorridos'] ?? null)) $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        foreach ($response->json('data.vehiculos') as $vehicle) {
            $line = $vehicle['linea'];
            $this->assertSame('REGISTROS_VEHICULO', $line['procedencia']);
            $this->assertFalse($line['es_sintetico']);
            $this->assertCount($counts[$vehicle['id']] ?? 0, $line['puntos']);
            foreach (['pendiente_mxn_km', 'intercepto_mxn', 'puntos', 'rango_km', 'sin_registros'] as $key) {
                $this->assertArrayHasKey($key, $line);
            }
        }
        config(['academic_fuel.metadata_sha256' => str_repeat('0', 64)]);
        $this->getJson('/api/mobile/v1/academico/combustible/modelo', $this->headers())->assertStatus(503);
    }

    public function test_expired_token_is_rejected_without_writing(): void
    {
        DB::table('personal_access_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->postJson($this->url, ['vehiculo_id' => 1, 'kilometros' => 300], $this->headers())->assertUnauthorized();
        $this->assertNull(DB::table('personal_access_tokens')->value('last_used_at'));
    }

    public function test_calculation_does_not_need_a_python_interpreter(): void
    {
        config(['academic_fuel.python' => base_path('absent-python.exe')]);
        $this->postJson($this->url, ['vehiculo_id' => 3, 'kilometros' => 420], $this->headers())
            ->assertOk()->assertJsonPath('data.procedencia', 'REGISTROS_VEHICULO');
    }
}
