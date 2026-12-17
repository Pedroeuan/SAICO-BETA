<?php

namespace App\Services\Analytics;

use DateTimeImmutable;

/** Read-only preparation rules. Eligibility never certifies provenance. */
class FuelDataset
{
    public const VERSION = '1.1.0';

    public static function prepare(array $source, ?DateTimeImmutable $asOf = null): array
    {
        $asOf ??= new DateTimeImmutable('now');
        $rows = []; $dateCounts = []; $fingerprints = [];
        foreach ($source as $raw) {
            $flags = [];
            $date = self::date($raw['fecha_carga'] ?? null);
            $km = self::number($raw['kilometraje'] ?? null);
            $liters = self::number($raw['litros'] ?? null);
            $cost = self::number($raw['costo_total'] ?? null);
            $price = self::number($raw['precio_por_litro'] ?? null);
            if ($date === null) $flags[] = 'fecha_invalida';
            elseif ($date > $asOf->format('Y-m-d')) $flags[] = 'fecha_carga_futura_revisar';
            if ($km === null || $km < 0 || floor($km) !== $km) { $flags[] = 'kilometraje_invalido'; $km = null; }
            if ($liters === null || $liters <= 0) { $flags[] = 'litros_invalidos'; $liters = null; }
            if ($cost === null || $cost < 0) { $flags[] = 'costo_invalido'; $cost = null; }
            if ($cost === 0.0) $flags[] = 'costo_cero_revisar';
            $calculated = $liters !== null && $cost !== null ? round($cost / $liters, 4) : null;
            if ($price === null || $price < 0) $flags[] = 'precio_ausente_o_invalido';
            elseif ($calculated !== null && abs($price - $calculated) > 0.00011) $flags[] = 'precio_no_coincide';
            $type = $raw['tipo_combustible'] ?? null;
            if (!in_array($type, ['magna', 'premium', 'diesel', 'otro'], true)) $flags[] = 'tipo_invalido';
            $full = match ($raw['tanque_lleno'] ?? null) { true, 1, '1' => true, false, 0, '0' => false, default => null };
            if ($full === null) $flags[] = 'tanque_no_indicado';
            if (empty($raw['vehicle_exists'])) $flags[] = 'vehiculo_inexistente';
            $created = self::timestamp($raw['created_at'] ?? null, $asOf);
            $updated = self::timestamp($raw['updated_at'] ?? null, $asOf);
            if ($created === null) $flags[] = 'fecha_registro_ausente_o_invalida';
            elseif ($date !== null && $created->format('Y-m-d') > $date) $flags[] = 'captura_posterior_fecha_carga_revisar';
            if ($updated === null) $flags[] = 'fecha_actualizacion_ausente_o_invalida';
            elseif ($created !== null && $updated != $created) $flags[] = 'registro_modificado_revisar';
            if ($updated !== null && $created !== null && $updated < $created) $flags[] = 'actualizacion_anterior_registro';
            $available = $created !== null && $updated !== null ? max($created, $updated) : null;
            if ($available !== null && $available > $asOf) $flags[] = 'informacion_posterior_corte';
            $row = ['carga_id' => $raw['id'], 'vehiculo_id' => $raw['vehiculo_id'],
                'fecha_carga' => $date, 'kilometraje' => $km, 'litros' => $liters, 'costo_total' => $cost,
                'precio_guardado' => $price, 'precio_calculado' => $calculated,
                'tipo_combustible' => $type, 'tanque_lleno' => $full,
                'creado_en' => $raw['created_at'] ?? null, 'actualizado_en' => $raw['updated_at'] ?? null,
                'disponible_desde' => $available?->format(DATE_ATOM),
                'procedencia_verificada' => 0, 'aprobado_entrenamiento' => 0, 'alertas' => $flags];
            $fingerprint = json_encode([$row['vehiculo_id'], $date, $km, $liters, $cost, $type, $full]);
            $fingerprints[$fingerprint][] = count($rows);
            if ($date !== null) $dateCounts[$row['vehiculo_id']][$date] = ($dateCounts[$row['vehiculo_id']][$date] ?? 0) + 1;
            $rows[] = $row;
        }
        foreach ($fingerprints as $indices) if (count($indices) > 1) {
            foreach ($indices as $index) $rows[$index]['alertas'][] = 'posible_duplicado';
        }
        $groups = [];
        foreach ($rows as $row) {
            if ($row['fecha_carga'] !== null && $dateCounts[$row['vehiculo_id']][$row['fecha_carga']] > 1) {
                $row['alertas'][] = 'orden_mismo_dia_ambiguo';
            }
            $groups[$row['vehiculo_id']][] = $row;
        }
        $prepared = []; $intervals = [];
        foreach ($groups as $vehicle => $group) {
            usort($group, fn ($a, $b) => [$a['fecha_carga'] ?? '9999-99-99', $a['carga_id']] <=> [$b['fecha_carga'] ?? '9999-99-99', $b['carga_id']]);
            $unknownDate = count(array_filter($group, fn ($r) => $r['fecha_carga'] === null)) > 0;
            $previousKm = null; $baseline = null; $between = [];
            foreach ($group as $row) {
                if ($row['kilometraje'] !== null && $previousKm !== null) {
                    if ($row['kilometraje'] < $previousKm) $row['alertas'][] = 'kilometraje_decreciente';
                    elseif ($row['kilometraje'] === $previousKm) $row['alertas'][] = 'kilometraje_sin_avance_revisar';
                }
                if ($row['kilometraje'] !== null) $previousKm = $row['kilometraje'];
                $row['alertas'] = array_values(array_unique($row['alertas']));
                $prepared[] = $row;
                if ($baseline !== null) $between[] = $row;
                if ($row['tanque_lleno'] !== true) continue;
                if ($baseline !== null) {
                    $reasons = $baseline['alertas'];
                    foreach ($between as $r) $reasons = array_merge($reasons, $r['alertas']);
                    if ($unknownDate) $reasons[] = 'vehiculo_con_fechas_invalidas';
                    $km = $row['kilometraje'] !== null && $baseline['kilometraje'] !== null ? $row['kilometraje'] - $baseline['kilometraje'] : null;
                    if ($km === null || $km <= 0) $reasons[] = 'distancia_no_positiva_o_ausente';
                    if (count(array_unique(array_column(array_merge([$baseline], $between), 'tipo_combustible'))) !== 1) $reasons[] = 'combustibles_mezclados';
                    $liters = count(array_filter($between, fn ($r) => $r['litros'] === null)) ? null : round(array_sum(array_column($between, 'litros')), 3);
                    $cost = count(array_filter($between, fn ($r) => $r['costo_total'] === null)) ? null : round(array_sum(array_column($between, 'costo_total')), 2);
                    if ($unknownDate) { $liters = null; $cost = null; }
                    $reasons = array_values(array_unique($reasons));
                    $availability = array_column(array_merge([$baseline], $between), 'disponible_desde');
                    $intervals[] = ['vehiculo_id' => $vehicle, 'carga_inicio_id' => $baseline['carga_id'],
                        'carga_fin_id' => $row['carga_id'], 'fecha_inicio' => $baseline['fecha_carga'], 'fecha_fin' => $row['fecha_carga'],
                        'cargas_incluidas' => implode('|', array_column($between, 'carga_id')),
                        'etiqueta_disponible_desde' => in_array(null, $availability, true) ? null : max($availability),
                        'km_recorridos' => $km, 'litros_repuestos_intervalo' => $liters,
                        'gasto_compras_intervalo' => $cost,
                        'litros_por_100km_candidato' => !$reasons && $km > 0 && $liters !== null ? round(100 * $liters / $km, 4) : null,
                        'candidato_balance_tanque' => (int) !$reasons,
                        'procedencia_verificada' => 0, 'aprobado_entrenamiento' => 0,
                        'motivos_revision' => implode('|', $reasons)];
                }
                $baseline = $row; $between = [];
            }
        }
        foreach ($prepared as &$row) {
            $row['alertas'] = implode('|', $row['alertas']);
            $row['tanque_lleno'] = $row['tanque_lleno'] === null ? null : (int) $row['tanque_lleno'];
        }
        unset($row);
        return ['registros' => $prepared, 'intervalos' => $intervals];
    }

    private static function number(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) return null;
        $number = (float) $value;
        return is_finite($number) ? $number : null;
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private static function timestamp(mixed $value, DateTimeImmutable $asOf): ?DateTimeImmutable
    {
        if (!is_string($value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $asOf->getTimezone());
        return $date && $date->format('Y-m-d H:i:s') === $value ? $date : null;
    }
}
