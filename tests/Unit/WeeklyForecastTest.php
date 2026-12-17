<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Analytics\WeeklyForecastReadiness;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WeeklyForecastTest extends TestCase
{
    private string $url = '/api/mobile/v1/academico/combustible/predicciones';
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'weekly_test', 'database.connections.weekly_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array']);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('rol'); });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token', 64)->unique();
            $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable(); $t->timestamps();
        });
        Schema::create('vehiculos', function (Blueprint $t) { $t->id(); $t->string('marca'); $t->string('modelo'); });
        Schema::create('salidas_vehiculos', function (Blueprint $t) {
            $t->id(); $t->integer('vehiculo_id'); $t->integer('chofer_id'); $t->integer('solicitado_por');
            $t->string('estatus'); $t->dateTime('fecha_salida'); $t->dateTime('fecha_regreso')->nullable();
            $t->double('duracion_minutos')->nullable(); $t->dateTime('created_at');
        });
        Schema::create('salidas_checklists', function (Blueprint $t) { $t->id(); $t->integer('salida_vehiculo_id'); $t->string('tipo'); });
        Schema::create('checklist_condiciones', function (Blueprint $t) { $t->id(); $t->integer('salida_checklist_id'); $t->integer('kilometraje'); });
        DB::table('users')->insert(['id' => 1, 'rol' => 'Administrador']);
        DB::table('vehiculos')->insert(['id' => 1, 'marca' => 'Unidad de prueba aislada', 'modelo' => 'A']);
        $this->headers = ['Authorization' => 'Bearer '.User::findOrFail(1)->createToken('sqlite-test')->plainTextToken];
    }

    protected function tearDown(): void { DB::purge('weekly_test'); parent::tearDown(); }

    public function test_empty_history_is_unavailable_not_zero_and_never_writes(): void
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace|create|drop|alter)\b/i', $query->sql)) $writes[] = $query->sql;
        });
        $response = $this->getJson($this->url, $this->headers)->assertOk()
            ->assertJsonPath('data.entrenamiento_habilitado', false)
            ->assertJsonPath('data.vehiculos.0.estado', 'DATOS_INSUFICIENTES')
            ->assertJsonPath('data.vehiculos.0.kilometros_previstos', null)
            ->assertJsonPath('data.vehiculos.0.gasto_estimado_mxn', null)
            ->assertJsonPath('data.periodo.dias', 7);
        $this->assertArrayNotHasKey('registros_preparados', $response->json('data'));
        $this->assertSame([], $writes);
        $this->assertNull(DB::table('personal_access_tokens')->value('last_used_at'));
    }

    public function test_numeric_kilometers_do_not_imply_training_approval(): void
    {
        DB::table('salidas_vehiculos')->insert(['id' => 1, 'vehiculo_id' => 1, 'chofer_id' => 1, 'solicitado_por' => 1,
            'estatus' => 'finalizado', 'fecha_salida' => '2026-01-01 10:00:00', 'fecha_regreso' => '2026-01-01 11:00:00',
            'duracion_minutos' => 60, 'created_at' => '2026-01-01 09:00:00']);
        foreach (['salida' => 100, 'entrada' => 120] as $type => $km) {
            $id = DB::table('salidas_checklists')->insertGetId(['salida_vehiculo_id' => 1, 'tipo' => $type]);
            DB::table('checklist_condiciones')->insert(['salida_checklist_id' => $id, 'kilometraje' => $km]);
        }
        $result = (new WeeklyForecastReadiness)->inspect();
        $this->assertSame(1, $result['vehiculos'][0]['intervalos_km_candidatos']);
        $this->assertSame(0, $result['vehiculos'][0]['observaciones_aprobadas']);
        $this->assertFalse($result['entrenamiento_habilitado']);
        $this->assertNull($result['vehiculos'][0]['modelo_km']);
        $this->assertSame('NO_VERIFICADA', $result['registros_preparados'][0]['procedencia']);
    }

    public function test_authentication_and_permission_are_required(): void
    {
        $this->getJson($this->url)->assertUnauthorized();
        DB::table('users')->update(['rol' => 'Operador']);
        $this->getJson($this->url, $this->headers)->assertForbidden();
    }
}
