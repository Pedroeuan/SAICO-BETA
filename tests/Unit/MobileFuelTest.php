<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\Vehiculos\CargaCombustible;
use App\Http\Requests\Vehiculos\CargaCombustibleRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileFuelTest extends TestCase
{
    private string $url = '/api/mobile/v1/vehiculos/1/combustible';
    private string $key = 'b39c7a97-51a7-4c72-8d2e-5f619d655d15';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'fuel_test', 'database.connections.fuel_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.stores.database.connection' => 'fuel_test']);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Storage::fake('public');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('rol'); });
        Schema::create('vehiculos', function (Blueprint $t) {
            $t->id(); $t->string('placa'); $t->string('marca'); $t->string('modelo');
            $t->integer('kilometraje_actual'); $t->string('estatus')->nullable();
            $t->string('documentacion_estatus')->nullable();
            $t->string('poliza_seguro_pdf')->nullable(); $t->string('tarjeta_circulacion_pdf')->nullable();
            $t->date('poliza_seguro_vencimiento')->nullable(); $t->date('tarjeta_circulacion_vencimiento')->nullable();
            $t->timestamps();
        });
        Schema::create('cargas_combustible', function (Blueprint $t) {
            $t->id(); $t->integer('vehiculo_id'); $t->date('fecha_carga'); $t->integer('kilometraje');
            $t->decimal('litros', 10, 3); $t->decimal('costo_total', 10, 2); $t->decimal('precio_por_litro', 10, 4)->nullable();
            $t->string('tipo_combustible'); $t->string('proveedor')->nullable(); $t->boolean('tanque_lleno')->default(false);
            $t->string('ticket_url')->nullable(); $t->text('observaciones')->nullable(); $t->timestamps();
        });
        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary(); $t->mediumText('value'); $t->integer('expiration');
        });
        DB::table('vehiculos')->insert([
            ['id' => 1, 'placa' => 'TEST-1', 'marca' => 'Unidad', 'modelo' => 'A', 'kilometraje_actual' => 100],
            ['id' => 2, 'placa' => 'TEST-2', 'marca' => 'Unidad', 'modelo' => 'B', 'kilometraje_actual' => 200],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('fuel_test');
        parent::tearDown();
    }

    private function login(string $role = 'Administrador'): void
    {
        Sanctum::actingAs((new User)->forceFill(['id' => 1, 'rol' => $role]));
    }

    private function payload(): array
    {
        return ['fecha_carga' => '2026-11-08', 'kilometraje' => 125, 'litros' => '20',
            'costo_total' => '500', 'precio_por_litro' => 999, 'tipo_combustible' => 'magna',
            'proveedor' => ' Estación ', 'tanque_lleno' => true, 'observaciones' => ' Nota '];
    }

    public function test_auth_and_same_web_role_are_required(): void
    {
        $this->getJson($this->url)->assertUnauthorized();
        $this->postJson($this->url, $this->payload())->assertUnauthorized();
        $this->login('Operador');
        $this->getJson('/api/mobile/v1/combustible/vehiculos')->assertForbidden();
        $this->getJson($this->url)->assertForbidden();
        $this->postJson($this->url, $this->payload())->assertForbidden();
        $this->login('Super Administrador');
        $this->getJson('/api/mobile/v1/combustible/vehiculos')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_create_reuses_web_validation_price_and_mileage_service(): void
    {
        $this->login();
        $this->postJson($this->url, $this->payload(), ['Idempotency-Key' => $this->key])
            ->assertCreated()->assertJsonPath('data.precio_por_litro', '25.0000')
            ->assertJsonPath('data.proveedor', 'Estación')->assertJsonPath('data.observaciones', 'Nota');
        $this->assertSame(125, DB::table('vehiculos')->where('id', 1)->value('kilometraje_actual'));
        $row = CargaCombustible::firstOrFail();
        $this->assertSame('20.000', $row->litros);
        $webRules = (new CargaCombustibleRequest)->rules();
        $mobileRules = (new \App\Http\Requests\Mobile\MobileFuelStoreRequest)->rules();
        foreach ($webRules as $field => $rules) $this->assertSame($rules, $mobileRules[$field]);
        // Historical loads remain allowed by the web contract; never lower master mileage.
        $old = $this->payload(); $old['kilometraje'] = 50;
        $this->postJson($this->url, $old, ['Idempotency-Key' => 'd26e572b-62ac-4a52-a4bd-953b12d03d08'])->assertCreated();
        $this->assertSame(125, DB::table('vehiculos')->where('id', 1)->value('kilometraje_actual'));
    }

    public function test_idempotent_replay_and_changed_payload_do_not_duplicate(): void
    {
        $this->login(); $headers = ['Idempotency-Key' => $this->key];
        $first = $this->postJson($this->url, $this->payload(), $headers)->assertCreated()->json('data.id');
        $this->postJson($this->url, $this->payload(), $headers)->assertOk()
            ->assertJsonPath('data.id', $first)->assertJsonPath('meta.replayed', true);
        $changed = $this->payload(); $changed['litros'] = 30;
        $this->postJson($this->url, $changed, $headers)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertSame(1, DB::table('cargas_combustible')->count());
    }

    public function test_validation_is_json_and_does_not_write(): void
    {
        $this->login();
        $this->postJson($this->url, [], ['Idempotency-Key' => $this->key])->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_carga', 'kilometraje', 'litros', 'costo_total', 'tipo_combustible']);
        foreach (['litros' => 0, 'costo_total' => -1, 'kilometraje' => -1, 'tipo_combustible' => 'invalid'] as $field => $value) {
            $p = $this->payload(); $p[$field] = $value;
            $this->postJson($this->url, $p, ['Idempotency-Key' => $this->key])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($this->url, $this->payload())->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertSame(0, DB::table('cargas_combustible')->count());
    }

    public function test_history_is_scoped_and_paginated(): void
    {
        $this->login();
        for ($i = 1; $i <= 17; $i++) {
            DB::table('cargas_combustible')->insert(array_merge($this->payload(), ['id' => $i, 'vehiculo_id' => 1]));
        }
        DB::table('cargas_combustible')->insert(array_merge($this->payload(), ['id' => 18, 'vehiculo_id' => 2]));
        $one = $this->getJson($this->url)->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('meta.total', 17)->json('data');
        $two = $this->getJson($this->url.'?page=2')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertCount(17, array_unique(array_column(array_merge($one, $two), 'id')));
        $this->getJson('/api/mobile/v1/vehiculos/999/combustible')->assertNotFound();
    }

    public function test_optional_ticket_and_historical_documents_are_preserved(): void
    {
        $this->login();
        Storage::disk('public')->put('historical.pdf', 'existing document');
        DB::table('vehiculos')->where('id', 1)->update(['poliza_seguro_pdf' => 'historical.pdf',
            'tarjeta_circulacion_pdf' => 'historical.pdf', 'poliza_seguro_vencimiento' => '2020-01-01',
            'tarjeta_circulacion_vencimiento' => '2020-01-01']);
        $p = $this->payload(); $p['ticket_url'] = UploadedFile::fake()->create('ticket.pdf', 5, 'application/pdf');
        $this->post($this->url, $p, ['Accept' => 'application/json', 'Idempotency-Key' => $this->key])
            ->assertCreated()->assertJsonStructure(['data' => ['ticket_url']]);
        $this->post($this->url, $p, ['Accept' => 'application/json', 'Idempotency-Key' => $this->key])
            ->assertOk()->assertJsonPath('meta.replayed', true);
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $this->assertSame(1, DB::table('cargas_combustible')->count());
        Storage::disk('public')->assertExists(CargaCombustible::firstOrFail()->ticket_url);
        Storage::disk('public')->assertExists('historical.pdf');
        $this->assertSame('historical.pdf', DB::table('vehiculos')->where('id', 1)->value('poliza_seguro_pdf'));
    }
}
