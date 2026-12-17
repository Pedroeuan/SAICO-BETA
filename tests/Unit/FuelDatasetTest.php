<?php

namespace Tests\Unit;

use App\Services\Analytics\FuelDataset;
use PHPUnit\Framework\TestCase;

class FuelDatasetTest extends TestCase
{
    private function row(int $id, string $date, int $km, bool $full, float $liters = 10, float $cost = 200): array
    {
        return ['id' => $id, 'vehiculo_id' => 1, 'fecha_carga' => $date, 'kilometraje' => $km,
            'litros' => $liters, 'costo_total' => $cost, 'precio_por_litro' => $cost / $liters,
            'tanque_lleno' => $full, 'tipo_combustible' => 'magna', 'vehicle_exists' => 1,
            'created_at' => $date.' 12:00:00', 'updated_at' => $date.' 12:00:00'];
    }

    public function test_single_charge_is_not_a_consumption_interval(): void
    {
        $data = FuelDataset::prepare([$this->row(1, '2026-01-01', 100, true)]);
        $this->assertCount(1, $data['registros']); $this->assertSame([], $data['intervalos']);
        $this->assertSame(0, $data['registros'][0]['aprobado_entrenamiento']);
    }

    public function test_partial_charges_are_accumulated_between_full_tanks_excluding_baseline(): void
    {
        $data = FuelDataset::prepare([$this->row(1, '2026-01-01', 100, true, 40, 1000),
            $this->row(2, '2026-01-02', 150, false, 5, 100), $this->row(3, '2026-01-03', 200, true, 10, 250)]);
        $interval = $data['intervalos'][0];
        $this->assertEquals(100, $interval['km_recorridos']);
        $this->assertEquals(15, $interval['litros_repuestos_intervalo']);
        $this->assertEquals(350, $interval['gasto_compras_intervalo']);
        $this->assertSame('2|3', $interval['cargas_incluidas']);
        $this->assertSame(1, $interval['candidato_balance_tanque']);
        $this->assertSame(0, $interval['aprobado_entrenamiento']);
    }

    public function test_bad_order_duplicates_and_missing_values_remain_flagged(): void
    {
        $rows = [$this->row(1, '2026-01-01', 100, true), $this->row(2, '2026-01-02', 90, false),
            $this->row(3, '2026-01-03', 200, true)];
        $data = FuelDataset::prepare($rows);
        $this->assertSame(0, $data['intervalos'][0]['candidato_balance_tanque']);
        $this->assertStringContainsString('kilometraje_decreciente', $data['intervalos'][0]['motivos_revision']);
        $rows[1] = $rows[0]; $rows[1]['id'] = 2; $rows[2]['litros'] = '';
        $data = FuelDataset::prepare($rows);
        $this->assertCount(3, $data['registros']);
        $this->assertStringContainsString('posible_duplicado', $data['registros'][0]['alertas']);
        $this->assertNull($data['registros'][2]['litros']);
        $this->assertSame(0, $data['intervalos'][0]['candidato_balance_tanque']);
    }

    public function test_same_day_or_unknown_chronology_never_invents_order(): void
    {
        $data = FuelDataset::prepare([$this->row(1, '2026-01-01', 100, true), $this->row(2, '2026-01-01', 200, true)]);
        $this->assertStringContainsString('orden_mismo_dia_ambiguo', $data['intervalos'][0]['motivos_revision']);
        $data = FuelDataset::prepare([$this->row(1, '2026-01-01', 100, true), $this->row(2, 'bad', 150, false),
            $this->row(3, '2026-01-03', 200, true)]);
        $this->assertStringContainsString('vehiculo_con_fechas_invalidas', $data['intervalos'][0]['motivos_revision']);
        $this->assertNull($data['intervalos'][0]['litros_por_100km_candidato']);
    }

    public function test_retrospective_edits_and_future_information_are_reviewed(): void
    {
        $row = $this->row(1, '2026-01-01', 100, true);
        $row['created_at'] = '2026-01-02 12:00:00'; $row['updated_at'] = '2026-01-04 12:00:00';
        $result = FuelDataset::prepare([$row], new \DateTimeImmutable('2026-01-03 12:00:00'))['registros'][0];
        $this->assertStringContainsString('captura_posterior_fecha_carga_revisar', $result['alertas']);
        $this->assertStringContainsString('registro_modificado_revisar', $result['alertas']);
        $this->assertStringContainsString('informacion_posterior_corte', $result['alertas']);
        $this->assertSame(0, $result['aprobado_entrenamiento']);
    }
}
