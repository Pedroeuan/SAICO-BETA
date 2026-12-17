<?php

namespace Tests\Unit;

use App\Services\Analytics\FuelEstimationHistory;
use DateTimeImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FuelEstimationTest extends \Tests\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'fuel_estimation_test', 'database.connections.fuel_estimation_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'cache.default'=>'array']);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('rol'); $t->timestamps(); });
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token',64)->unique();
            $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps();
        });
        DB::table('users')->insert(['id'=>1,'rol'=>'Administrador']);
        Schema::create('cargas_combustible', function (Blueprint $t) {
            $t->id(); $t->integer('vehiculo_id'); $t->date('fecha_carga'); $t->integer('kilometraje')->nullable();
            $t->double('litros'); $t->double('costo_total'); $t->double('precio_por_litro'); $t->string('tipo_combustible');
            $t->boolean('tanque_lleno')->nullable(); $t->timestamps();
        });
    }

    private function auth(): array
    {
        return ['Authorization'=>'Bearer '.\App\Models\User::findOrFail(1)->createToken('phase54')->plainTextToken];
    }

    public function test_full_to_full_weighted_yield_liters_and_budget_are_calculated(): void
    {
        $rows = $this->fuelRows();
        $report = FuelEstimationHistory::summarize($rows, new DateTimeImmutable('2026-11-26'));
        $this->assertSame(1, $report['rendimiento']['intervalos']);
        $this->assertEqualsWithDelta(10, $report['rendimiento']['km_l'], 1e-10);
        $result = FuelEstimationHistory::budget($report, 420);
        $this->assertEqualsWithDelta(42, $result['litros'], 1e-10);
        $this->assertEqualsWithDelta(1008, $result['presupuesto_mxn'], 1e-10);
        $this->assertSame('L', $result['unidad_litros']);
        $this->assertFalse($result['comparacion_con_regresion']);
    }

    private function fuelRows(): array
    {
        return array_map(fn ($i) => ['id'=>$i+1, 'vehiculo_id'=>5, 'vehicle_exists'=>true,
            'fecha_carga'=>'2026-01-0'.($i+1), 'kilometraje'=>[1000,1100,1300][$i], 'litros'=>[40,10,20][$i],
            'costo_total'=>[960,240,480][$i], 'precio_por_litro'=>24, 'tipo_combustible'=>'magna',
            'tanque_lleno'=>[true,false,true][$i], 'created_at'=>'2026-01-0'.($i+1).' 12:00:00', 'updated_at'=>'2026-01-0'.($i+1).' 12:00:00'], [0,1,2]);
    }

    public function test_missing_unknown_mixed_and_ambiguous_data_never_become_consumption(): void
    {
        foreach (['tank','odometer','type','duplicate','price'] as $case) {
            $rows = $this->fuelRows();
            if ($case === 'tank') foreach ($rows as &$r) $r['tanque_lleno'] = null;
            unset($r);
            if ($case === 'odometer') $rows[2]['kilometraje'] = null;
            if ($case === 'type') $rows[1]['tipo_combustible'] = 'diesel';
            if ($case === 'duplicate') $rows[] = $rows[2];
            if ($case === 'price') $rows[2]['precio_por_litro'] = 3;
            $report = FuelEstimationHistory::summarize($rows, new DateTimeImmutable('2026-11-26'));
            $this->assertNull($report['rendimiento']['km_l'], $case);
            $this->assertNull(FuelEstimationHistory::budget($report, 420)['litros']);
        }
        $report = FuelEstimationHistory::summarize([], new DateTimeImmutable('2026-11-26'));
        $this->assertNull($report['precio']);
        $this->assertNull($report['rendimiento']['km_l']);
    }

    public function test_new_routes_validate_scope_and_do_not_write_even_token_timestamps(): void
    {
        $headers = $this->auth();
        foreach ($this->fuelRows() as $row) { unset($row['vehicle_exists']); DB::table('cargas_combustible')->insert($row); }
        $writes = [];
        DB::listen(function ($q) use (&$writes) { if (!preg_match('/^\s*(select|pragma)\b/i', $q->sql)) $writes[] = $q->sql; });
        $base = '/api/mobile/v1/academico/combustible';
        $this->getJson($base.'/rendimiento?vehiculo_id=5',$headers)->assertOk()->assertJsonPath('data.rendimiento.intervalos',1);
        $this->getJson($base.'/rendimiento?vehiculo_id=1',$headers)->assertOk()->assertJsonPath('data.registros',0)->assertJsonPath('data.rendimiento.km_l',null);
        $this->getJson($base.'/rendimiento?vehiculo_id=8',$headers)->assertUnprocessable();
        $line = $this->getJson($base.'/modelo',$headers)->assertOk()
            ->json('data.vehiculos.4.linea');
        $estimate = $this->postJson($base.'/estimar',['vehiculo_id'=>5,'kilometros'=>420],$headers)->assertOk()
            ->assertJsonPath('data.calculo.litros',42)->assertJsonPath('data.calculo.presupuesto_mxn',1008)
            ->assertJsonPath('data.modelo_calculo.vehiculo_id',5)
            ->assertJsonPath('data.modelo_calculo.procedencia','REGISTROS_VEHICULO')
            ->assertJsonPath('data.modelo_calculo.pendiente_mxn_km',$line['pendiente_mxn_km'])
            ->assertJsonPath('data.modelo_calculo.intercepto_mxn',$line['intercepto_mxn'])
            ->assertJsonPath('data.modelo_calculo.coincide_con_modelo',true)
            ->assertJsonCount(count($line['puntos']),'data.modelo_calculo.puntos');
        $this->assertEqualsWithDelta($estimate->json('data.estimado_sintetico_mxn'),
            $estimate->json('data.modelo_calculo.resultado_calculado_mxn'), 1e-6);
        $this->postJson($base.'/comparar',['vehiculos'=>[3,5],'kilometros'=>350],$headers)->assertOk()->assertJsonPath('data.comparables_modelo',true)->assertJsonPath('data.comparables_operativos',false);
        $this->postJson($base.'/comparar',['vehiculos'=>[3,5],'kilometros'=>2000],$headers)->assertOk()
            ->assertJsonPath('data.extrapolacion',true);
        $this->postJson($base.'/comparar',['vehiculos'=>[5,5],'kilometros'=>350],$headers)->assertUnprocessable();
        $this->getJson($base.'/evaluacion',$headers)->assertOk()->assertJsonPath('data.historico.disponible',false)->assertJsonCount(8,'data.sintetico.registros');
        $this->assertSame([], $writes);
    }

    public function test_new_routes_require_authentication(): void
    {
        $base = '/api/mobile/v1/academico/combustible';
        $this->getJson($base.'/rendimiento?vehiculo_id=5')->assertUnauthorized();
        $this->getJson($base.'/evaluacion')->assertUnauthorized();
        $this->postJson($base.'/estimar',[])->assertUnauthorized();
        $this->postJson($base.'/comparar',[])->assertUnauthorized();
    }
}
