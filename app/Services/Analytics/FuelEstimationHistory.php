<?php

namespace App\Services\Analytics;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Read-only, conservative full-to-full balance; no joins by approximate dates. */
class FuelEstimationHistory
{
    public static function summarize(array $rows, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $prepared = FuelDataset::prepare($rows, $now);
        $valid = array_values(array_filter($prepared['intervalos'], fn ($i) => $i['candidato_balance_tanque'] === 1));
        $types = array_unique(array_column($rows, 'tipo_combustible'));
        // Do not merge intervals from different fuels into a single reference.
        if (count($types) !== 1 || !in_array(reset($types), ['magna','premium','diesel'], true)) $valid = [];
        $distance = array_sum(array_column($valid, 'km_recorridos'));
        $liters = array_sum(array_column($valid, 'litros_repuestos_intervalo'));
        $performance = $distance > 0 && $liters > 0 ? $distance / $liters : null;
        $trend = array_map(fn ($i) => ['desde'=>$i['fecha_inicio'], 'hasta'=>$i['fecha_fin'],
            'km'=>$i['km_recorridos'], 'litros'=>$i['litros_repuestos_intervalo'],
            'km_l'=>$i['km_recorridos'] / $i['litros_repuestos_intervalo']], $valid);
        $prices = array_values(array_filter($prepared['registros'], fn ($r) => $r['fecha_carga'] !== null && $r['fecha_carga'] <= $now->format('Y-m-d')
            && in_array($r['tipo_combustible'], ['magna','premium','diesel'], true) && $r['precio_calculado'] > 0
            && !array_intersect(explode('|', $r['alertas']), ['precio_no_coincide','litros_invalidos','costo_invalido','posible_duplicado'])));
        usort($prices, fn ($a,$b) => $b['fecha_carga'] <=> $a['fecha_carga']);
        $latest = $prices ? array_values(array_filter($prices, fn ($r) => $r['fecha_carga'] === $prices[0]['fecha_carga'])) : [];
        // A date alone cannot order several prices. Never choose an arbitrary ID.
        $price = count($latest) === 1 ? ['mxn_l'=>$latest[0]['precio_calculado'], 'fecha'=>$latest[0]['fecha_carga'],
            'combustible'=>$latest[0]['tipo_combustible'], 'carga_id'=>$latest[0]['carga_id'], 'origen'=>'Precio calculado del importe y litros registrados'] : null;
        return ['registros'=>count($rows), 'sin_odometro'=>count(array_filter($rows, fn ($r) => ($r['kilometraje'] ?? null) === null)),
            'sin_tanque'=>count(array_filter($rows, fn ($r) => ($r['tanque_lleno'] ?? null) === null)),
            'rendimiento'=>['km_l'=>$performance, 'unidad'=>'km/L', 'intervalos'=>count($valid), 'tendencia'=>$trend,
                'desde'=>$trend[0]['desde'] ?? null, 'hasta'=>$trend ? end($trend)['hasta'] : null,
                'origen'=>$performance !== null ? 'Balance calculado entre tanques llenos registrados; no medición instrumental' : null,
                'motivo'=>$performance === null ? 'Faltan intervalos válidos entre tanques llenos con odómetros, litros y fechas consistentes.' : null],
            'precio'=>$price, 'motivo_precio'=>$price === null ? 'Sin precio utilizable o varias cargas en la última fecha; no se presume su orden.' : null];
    }

    /**
     * Consumo simulado/calibrado por vehículo (artefacto fase 5.4). Es solo una
     * referencia para poder estimar litros cuando no hay intervalos reales de
     * tanque lleno. No se escribe en la base ni reentrena el modelo.
     */
    private static function simulatedPerformance(int $vehicleId): ?array
    {
        $path = storage_path('app/academic_historical/fase5_4/consumo_vehiculos_simulados.json');
        if (!is_file($path)) return null;
        $rows = json_decode((string) file_get_contents($path), true);
        if (!is_array($rows)) return null;
        foreach ($rows as $row) {
            if (!is_array($row) || (int)($row['vehiculo_id'] ?? 0) !== $vehicleId) continue;
            $kmL = $row['km_por_litro'] ?? null;
            if (!is_numeric($kmL) || !is_finite((float)$kmL) || (float)$kmL <= 0) return null;
            return [
                'km_l' => (float)$kmL,
                'unidad' => 'km/L',
                'intervalos' => 0,
                'tendencia' => [],
                'desde' => null,
                'hasta' => null,
                'origen' => 'Consumo estimado del vehículo',
                'motivo' => null,
                'simulado' => true,
                'litros_por_100km' => isset($row['litros_por_100km']) && is_numeric($row['litros_por_100km']) ? (float)$row['litros_por_100km'] : null,
                'fuente' => $row['fuente'] ?? null,
            ];
        }
        return null;
    }

    public function vehicle(int $id): array
    {
        $rows = DB::table('cargas_combustible')->where('vehiculo_id', $id)->orderBy('id')->get()->map(fn ($r) => ['vehicle_exists'=>true, ...(array)$r])->all();
        $summary = self::summarize($rows);
        if (($summary['rendimiento']['km_l'] ?? null) === null) {
            $sim = self::simulatedPerformance($id);
            if ($sim !== null) $summary['rendimiento'] = $sim;
        }
        return ['vehiculo_id'=>$id, ...$summary];
    }

    public static function budget(array $history, float $km): array
    {
        $performance = $history['rendimiento'];
        $yield = $performance['km_l'];
        $liters = is_numeric($yield) && is_finite((float)$yield) && $yield > 0 && is_finite($km) && $km > 0 ? $km / $yield : null;
        $price = $history['precio'];
        $amount = $liters !== null && $price !== null ? $liters * $price['mxn_l'] : null;
        return ['litros'=>$liters, 'unidad_litros'=>'L', 'presupuesto_mxn'=>$amount,
            'kilometros'=>$km > 0 && is_finite($km) ? $km : null,
            'rendimiento_km_l'=>is_numeric($yield) && is_finite((float)$yield) && $yield > 0 ? (float)$yield : null,
            'rendimiento_simulado'=>($performance['simulado'] ?? false) === true,
            'metodo'=>'Distancia / rendimiento; presupuesto = litros × precio histórico. No se suma a la regresión.',
            'comparacion_con_regresion'=>false];
    }
}
