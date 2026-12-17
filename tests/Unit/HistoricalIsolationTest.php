<?php
namespace Tests\Unit;

use App\Http\Resources\Mobile\MobileFuelResource;
use App\Models\Vehiculos\CargaCombustible;
use Tests\TestCase;

class HistoricalIsolationTest extends TestCase
{
    public function test_historical_mode_rejects_original_port_before_authentication(): void
    {
        config(['academic_environment.enabled' => true]);
        $this->postJson('/api/mobile/v1/auth/login', ['email' => 'invalid@example.invalid', 'password' => 'invalid'])->assertStatus(503);
        $this->getJson('/api/mobile/v1/combustible/vehiculos')->assertStatus(503);
    }

    public function test_normal_mode_keeps_existing_authentication(): void
    {
        config(['academic_environment.enabled' => false]);
        $this->getJson('/api/mobile/v1/combustible/vehiculos')->assertUnauthorized();
    }

    public function test_missing_historical_odometer_and_full_tank_remain_null(): void
    {
        $fuel = (new CargaCombustible)->forceFill(['id' => 5, 'vehiculo_id' => 3,
            'fecha_carga' => '2026-01-01', 'kilometraje' => null, 'litros' => '20.000',
            'costo_total' => '500.00', 'precio_por_litro' => '23.0000', 'tanque_lleno' => null]);
        $data = (new MobileFuelResource($fuel))->resolve();
        $this->assertNull($data['kilometraje']);
        $this->assertNull($data['tanque_lleno']);
        $this->assertSame('23.0000', $data['precio_por_litro']);
        $this->assertSame('500.00', $data['costo_total']);
    }
}
