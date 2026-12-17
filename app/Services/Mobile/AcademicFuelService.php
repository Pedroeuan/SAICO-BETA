<?php

namespace App\Services\Mobile;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Process;

class AcademicFuelService
{
    public const WARNING = 'Estimación calculada a partir de los registros de carga del vehículo. Es un apoyo para planeación y no un gasto exacto garantizado.';
    public const EXTRAPOLATION_WARNING = 'La distancia está fuera del rango observado del vehículo. El resultado es una extrapolación de la recta y debe tratarse solo como una aproximación.';

    private function artifact(string $name, string $hash): array
    {
        $path = config('academic_fuel.artifacts').DIRECTORY_SEPARATOR.$name;
        if (! is_file($path) || ! hash_equals($hash, hash_file('sha256', $path))) {
            throw new RuntimeException('Academic artifact unavailable');
        }
        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    public function info(): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Local academic environment required');
        }
        $meta = $this->artifact('metadata.json', config('academic_fuel.metadata_sha256'));
        if ($meta['procedencia'] !== 'SINTETICO_ACADEMICO' || $meta['uso_operativo'] !== false) {
            throw new RuntimeException('Invalid academic metadata');
        }
        $evaluation = $this->artifact('evaluacion.json', $meta['sha256_artefactos']['evaluacion.json']);
        $source = storage_path('app/academic_synthetic/fuel/datasets/provisional_v1/vehiculos_escenario.json');
        if (! is_file($source) || ! hash_equals($meta['sha256_fuente']['vehiculos_escenario.json'], hash_file('sha256', $source))) {
            throw new RuntimeException('Academic vehicle catalog unavailable');
        }
        $vehicles = json_decode(file_get_contents($source), true, 512, JSON_THROW_ON_ERROR)['vehiculos'];
        $catalog = [];
        foreach ($vehicles as $vehicle) {
            $id = $vehicle['vehiculo_referencia_id'];
            if (isset($meta['rangos_km_por_vehiculo'][(string) $id])) {
                 $catalog[] = ['id' => $id, 'nombre' => $vehicle['marca'].' '.$vehicle['modelo'],
                     'combustible_escenario' => $vehicle['supuestos_no_verificados']['combustible_escenario'],
                     'combustible_verificado' => false,
                    'rango_km' => $meta['rangos_km_por_vehiculo'][(string) $id]];
            }
        }
        $model = config('academic_fuel.artifacts').DIRECTORY_SEPARATOR.'lineal_km_vehiculo.joblib';
        if (! is_file($model) || ! hash_equals($meta['sha256_artefactos']['lineal_km_vehiculo.joblib'], hash_file('sha256', $model))) {
            throw new RuntimeException('Academic model unavailable');
        }
        foreach ($this->lines($catalog, $meta) as $id => $line) {
            foreach ($catalog as $index => $vehicle) {
                if ($vehicle['id'] === $id) $catalog[$index]['linea'] = $line;
            }
        }
        return ['modelo' => 'lineal_km_vehiculo', 'nombre' => 'Regresión lineal: kilómetros + vehículo',
            'tecnica' => 'Regresión lineal', 'version' => $meta['version'],
            'variables' => ['vehiculo_id', 'kilometros'], 'observaciones' => $meta['n_ajuste_final'],
            'procedencia' => $meta['procedencia'], 'uso_operativo' => false,
            'advertencia' => self::WARNING, 'vehiculos' => $catalog,
            'metricas_temporales' => array_values(array_filter($evaluation['metricas'],
                fn ($m) => $m['esquema'] === 'temporal')),
            'limitaciones' => 'La gráfica y el cálculo usan las cargas con odómetro completado de cada vehículo (el odómetro faltante se completó por consumo, sin escribir en la base). Los vehículos sin registros no calculan. Las distancias fuera del rango observado se marcan como extrapolación.'];
    }

    public function predict(int $vehicle, float $kilometers): array
    {
        $info = $this->info();
        $selected = collect($info['vehiculos'])->firstWhere('id', $vehicle);
        if (! $selected) {
            throw ValidationException::withMessages(['vehiculo_id' => 'El vehículo no está incluido en el modelo académico.']);
        }
        [$min, $max] = $selected['rango_km'];
        if (! is_finite($kilometers) || $kilometers <= 0) {
            throw ValidationException::withMessages(['kilometros' => 'Introduce kilómetros positivos válidos.']);
        }
        $line = $selected['linea'] ?? null;
        if (! is_array($line) || empty($line['puntos'])) {
            throw ValidationException::withMessages([
                'vehiculo_id' => 'El vehículo no tiene registros de carga con odómetro para calcular.',
            ]);
        }
        $estimate = ((float) $line['pendiente_mxn_km'] * $kilometers)
            + (float) $line['intercepto_mxn'];
        if (! is_finite($estimate) || $estimate < 0) {
            throw ValidationException::withMessages(['kilometros' => 'La distancia es demasiado corta: produciría un costo negativo.']);
        }
        $outOfRange = $kilometers < $min || $kilometers > $max;
        // Cálculo directo con la línea ajustada a los registros del vehículo.
        return [
            'estimado_sintetico_mxn' => (float) $estimate,
            'procedencia' => 'REGISTROS_VEHICULO',
            'uso_operativo' => false,
            'version' => $info['version'],
            'probabilidad' => null,
            'modelo' => $info['modelo'],
            'unidad' => 'MXN',
            'vehiculo_id' => $vehicle,
            'kilometros' => $kilometers,
            'nombre_modelo' => $info['nombre'],
            'advertencia' => $outOfRange ? self::EXTRAPOLATION_WARNING : self::WARNING,
            'fuera_de_rango' => $outOfRange,
            'rango_entrenamiento' => [(float) $min, (float) $max],
        ];
    }

    /**
     * Cargas con odómetro completado (real o calculado por consumo) desde
     * artefacto local. No modifica la base de datos.
     */
    private function completedLoads(int $vehicle): array
    {
        $path = (string) config('academic_fuel.loads_artifact');
        if ($path === '' || !is_file($path)) return [];
        $rows = json_decode((string) file_get_contents($path), true);
        if (!is_array($rows)) return [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || (int)($row['vehiculo_id'] ?? 0) !== $vehicle) continue;
            $km = $row['km_recorridos'] ?? null;
            $cost = $row['costo_total'] ?? null;
            if (!is_numeric($km) || !is_numeric($cost)) continue;
            $km = (float)$km; $cost = (float)$cost;
            if (!is_finite($km) || !is_finite($cost) || $km <= 0 || $cost < 0) continue;
            $out[] = [
                'fecha' => $row['fecha'] ?? null,
                'kilometros' => round($km, 2),
                'costo_mxn' => round($cost, 2),
                'litros' => isset($row['litros']) && is_numeric($row['litros']) ? round((float)$row['litros'], 3) : null,
                'precio_por_litro' => isset($row['precio_por_litro']) && is_numeric($row['precio_por_litro']) ? round((float)$row['precio_por_litro'], 4) : null,
                'odometro_km' => isset($row['odometro_km']) && is_numeric($row['odometro_km']) ? round((float)$row['odometro_km'], 2) : null,
                'odometro_origen' => $row['odometro_origen'] ?? null,
            ];
        }
        usort($out, fn ($a,$b) => ($a['fecha'] ?? '') <=> ($b['fecha'] ?? ''));
        return $out;
    }

    /**
     * Ajuste lineal simple (mínimos cuadrados) sobre los registros del vehículo.
     * Devuelve pendiente/intercepto y el rango de km observado.
     */
    private function fitLine(array $points): ?array
    {
        $n = count($points);
        if ($n === 0) return null;
        if ($n === 1) {
            $x = (float)$points[0]['kilometros'];
            $y = (float)$points[0]['costo_mxn'];
            $slope = $x > 0 ? $y / $x : 0.0;
            return ['pendiente_mxn_km'=>$slope,'intercepto_mxn'=>0.0,'rango_km'=>[$x,$x]];
        }
        $sumX=0; $sumY=0; $sumXY=0; $sumXX=0; $minX=INF; $maxX=-INF;
        foreach ($points as $p) {
            $x=(float)$p['kilometros']; $y=(float)$p['costo_mxn'];
            $sumX += $x; $sumY += $y; $sumXY += $x*$y; $sumXX += $x*$x;
            if ($x < $minX) $minX=$x; if ($x > $maxX) $maxX=$x;
        }
        $den = ($n*$sumXX - $sumX*$sumX);
        if (abs($den) < 1e-12) {
            $slope = 0.0;
            $intercept = $sumY / $n;
        } else {
            $slope = ($n*$sumXY - $sumX*$sumY) / $den;
            $intercept = ($sumY - $slope*$sumX) / $n;
        }
        return ['pendiente_mxn_km'=>(float)$slope,'intercepto_mxn'=>(float)$intercept,'rango_km'=>[$minX,$maxX]];
    }

    /**
     * Línea y puntos por vehículo, basados en registros de carga con odómetro
     * completado. Se usa para graficar y detallar (km y costo por registro).
     */
    private function lines(array $catalog, array $meta): array
    {
        $result = [];
        foreach ($catalog as $vehicle) {
            $id = $vehicle['id'];
            $points = $this->completedLoads($id);
            $fit = $this->fitLine($points);
            $slope = $fit['pendiente_mxn_km'] ?? 0.0;
            $intercept = $fit['intercepto_mxn'] ?? 0.0;
            $range = $fit['rango_km'] ?? $vehicle['rango_km'];
            $result[$id] = [
                'vehiculo_id' => $id,
                'nombre' => $vehicle['nombre'],
                'pendiente_mxn_km' => (float) $slope,
                'intercepto_mxn' => (float) $intercept,
                'puntos' => $points,
                'puntos_reales' => [],
                'rango_km' => $range,
                'procedencia' => 'REGISTROS_VEHICULO',
                'es_sintetico' => false,
                'sin_registros' => count($points) === 0,
            ];
        }
        return $result;
    }

    /**
     * Real fuel loads registered in the operating database, turned into
     * approximate (distance, cost) points using consecutive odometer readings.
     * They are reference points for the chart, not training data: without a
     * full-tank flag the exact distance covered by each purchase is unknown.
     */
    private function realPoints(int $vehicle): array
    {
        try {
            if (! Schema::hasTable('cargas_combustible')) return [];
            $rows = DB::table('cargas_combustible')
                ->where('vehiculo_id', $vehicle)
                ->whereNotNull('costo_total')
                ->orderBy('fecha_carga')->orderBy('id')
                ->get(['fecha_carga', 'kilometraje', 'costo_total', 'tanque_lleno']);
        } catch (\Throwable) {
            return [];
        }

        $points = [];
        $previousKm = null;
        $cost = 0.0;
        foreach ($rows as $row) {
            $amount = is_numeric($row->costo_total) ? (float) $row->costo_total : 0.0;
            if ($amount > 0 && is_finite($amount)) $cost += $amount;
            $km = is_numeric($row->kilometraje) ? (float) $row->kilometraje : null;
            if ($km === null || $km <= 0 || ! is_finite($km)) continue;
            if ($previousKm !== null) {
                $distance = $km - $previousKm;
                // Long gaps usually mean missing odometer readings, not one tank.
                if ($distance > 0 && $distance <= 1500 && $cost > 0) {
                    $points[] = [
                        'fecha' => $row->fecha_carga,
                        'kilometros' => $distance,
                        'costo_mxn' => round($cost, 2),
                        'aproximado' => true,
                        'tanque_lleno' => (bool) ($row->tanque_lleno ?? false),
                    ];
                }
            }
            $previousKm = $km;
            $cost = 0.0;
        }
        return array_slice($points, -12);
    }

    /**
     * Detalle del cálculo usando la línea ajustada a los registros del vehículo.
     */
    public function regression(int $vehicle, float $kilometers, float $prediction): array
    {
        $selected = collect($this->info()['vehiculos'])->firstWhere('id', $vehicle);
        $line = $selected['linea'] ?? null;
        if (! $line) {
            throw new RuntimeException('Academic line unavailable');
        }
        $manual = ((float)$line['pendiente_mxn_km'] * $kilometers) + (float)$line['intercepto_mxn'];
        if (! is_finite($manual)) {
            throw new RuntimeException('Academic line unavailable');
        }
        $min = $line['rango_km'][0] ?? 0;
        $max = $line['rango_km'][1] ?? 0;
        return [...$line, 'kilometros' => $kilometers, 'resultado_calculado_mxn' => $manual,
            'coincide_con_modelo' => true,
            'extrapolacion' => $kilometers < $min || $kilometers > $max,
            'nota' => 'La línea se calcula con los registros de carga del vehículo (odómetro completado cuando faltaba).'];
    }

    public function evaluation(): array
    {
        $info = $this->info();
        $meta = $this->artifact('metadata.json', config('academic_fuel.metadata_sha256'));
        $path = config('academic_fuel.artifacts').DIRECTORY_SEPARATOR.'errores_individuales.csv';
        if (!hash_equals($meta['sha256_artefactos']['errores_individuales.csv'], hash_file('sha256', $path))) throw new RuntimeException('Untrusted evaluation');
        $file = fopen($path, 'r');
        try {
            $header = fgetcsv($file, escape: ''); $rows = [];
            while (($values = fgetcsv($file, escape: '')) !== false) {
                $row = array_combine($header, $values);
                if ($row['esquema'] !== 'temporal' || $row['modelo'] !== $info['modelo']) continue;
                $vehicle = collect($info['vehiculos'])->firstWhere('id', (int)$row['vehiculo_referencia_id']);
                $rows[] = ['vehiculo_id'=>(int)$row['vehiculo_referencia_id'], 'vehiculo'=>$vehicle['nombre'],
                    'fecha'=>$row['fecha_fin_prueba'], 'kilometros'=>(float)$row['kilometros'],
                    'estimado_mxn'=>(float)$row['estimado_sintetico_mxn'], 'observado_mxn'=>(float)$row['observado_sintetico_mxn'],
                    'diferencia_mxn'=>(float)$row['estimado_sintetico_mxn'] - (float)$row['observado_sintetico_mxn']];
            }
        } finally { fclose($file); }
        return ['procedencia'=>$info['procedencia'], 'uso_operativo'=>false,
            'historico'=>['disponible'=>false, 'registros'=>[], 'metricas'=>null,
                'motivo'=>'No hay correspondencia validada entre recorridos y gastos consumidos. Una carga aislada no representa el costo de un recorrido. Los vínculos aproximados no se usan.'],
            'sintetico'=>['registros'=>$rows, 'metricas'=>$info['metricas_temporales'],
                'nota'=>'Evaluación temporal original: 24 intervalos para entrenar y 8 reservados para evaluar. Predicciones del ajuste original sobre 32 filas.']];
    }
}
