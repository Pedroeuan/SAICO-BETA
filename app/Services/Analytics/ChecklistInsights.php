<?php

namespace App\Services\Analytics;

/** Presentation aggregates of scoped, recorded checklists. Never diagnoses a fault. */
class ChecklistInsights
{
    public const FIELDS = [
        'aceite' => ['Aceite', ['escaso', 'no_hay']],
        'liquido_frenos' => ['Líquido de frenos', ['escaso', 'no_hay']],
        'anticongelante' => ['Anticongelante', ['escaso', 'no_hay']],
        'liquido_limpiaparabrisas' => ['Líquido limpiaparabrisas', ['escaso', 'no_hay']],
        'estado_llantas' => ['Estado de llantas', ['regular', 'malo']],
        'llanta_delantera_izq_calibracion' => ['Calibración delantera izquierda', ['baja', 'alta']],
        'llanta_delantera_der_calibracion' => ['Calibración delantera derecha', ['baja', 'alta']],
        'llanta_trasera_izq_calibracion' => ['Calibración trasera izquierda', ['baja', 'alta']],
        'llanta_trasera_der_calibracion' => ['Calibración trasera derecha', ['baja', 'alta']],
        'limpio_exterior' => ['Limpieza exterior', [false, 0, '0']],
        'limpio_interior' => ['Limpieza interior', [false, 0, '0']],
    ];
    private array $vehicles = [];
    private array $frequency = [];
    private array $groups = [];

    public function add(array $exit, array $checks, array $conditions, string $vehicleName, array $flags): void
    {
        $vehicle = (int) $exit['vehiculo_id'];
        foreach ($checks as $check) {
            $rows = $conditions[$check['id']] ?? [];
            if (! in_array($check['tipo'], ['salida', 'entrada'], true) || count($rows) !== 1) continue;
            $condition = $rows[0];
            $findings = []; $fields = [];
            foreach (self::FIELDS as $field => [$label, $adverse]) {
                $value = $condition[$field] ?? null;
                $known = str_starts_with($field, 'limpio_')
                    ? in_array($value, [true, false, 0, 1, '0', '1'], true)
                    : in_array($value, SalidasDataset::CONDITIONS[$field], true);
                $unfavorable = $known && in_array($value, $adverse, true);
                $fields[] = ['campo' => $field, 'etiqueta' => $label,
                    'valor' => $known ? $value : null, 'desfavorable' => $unfavorable];
                if ($unfavorable) {
                    $findings[] = $label;
                    $this->frequency[$field]['etiqueta'] = $label;
                    $this->frequency[$field]['checklists'][$check['id']] = true;
                }
            }
            $notes = trim((string) ($condition['observaciones'] ?? ''));
            if ($notes !== '') {
                $this->frequency['observaciones']['etiqueta'] = 'Observaciones registradas';
                $this->frequency['observaciones']['checklists'][$check['id']] = true;
            }
            $duplicates = count(array_filter($checks, fn ($c) => $c['tipo'] === $check['tipo'])) > 1;
            $date = $check['created_at'] ?? null;
            $parsed = is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date) : false;
            if (! $parsed || $parsed->format('Y-m-d H:i:s') !== $date) $date = null;
            $record = ['salida_id' => (int) $exit['id'], 'checklist_id' => (int) $check['id'],
                'tipo' => $check['tipo'], 'fecha_registro' => $date, 'duplicado' => $duplicates,
                'campos' => $fields, 'hallazgos' => $findings, 'observaciones' => $notes !== '' ? $notes : null,
                'acceso_detalle' => ! $duplicates];
            $this->vehicles[$vehicle] ??= ['vehiculo_id' => $vehicle, 'nombre' => $vehicleName,
                'checklists_evaluados' => 0, 'ultima_revision' => null];
            $this->vehicles[$vehicle]['checklists_evaluados']++;
            $previous = $this->vehicles[$vehicle]['ultima_revision'];
            if ($previous === null || [$date ?? '', (int) $check['id']] > [$previous['fecha_registro'] ?? '', $previous['checklist_id']]) {
                $this->vehicles[$vehicle]['ultima_revision'] = $record;
            }
        }
        foreach (array_unique($flags) as $flag) {
            $category = $this->category($flag, $checks, $conditions);
            $definition = self::definition($flag);
            foreach (['salida','entrada'] as $type) {
                if ($flag === 'checklist_'.$type.'_ausente_o_duplicado') $definition['descripcion'] = $category === 'duplicados' ? 'Varios checklists de '.$type.' para la misma salida' : 'Checklist de '.$type.' sin registrar';
                if ($flag === 'condicion_'.$type.'_ausente_o_duplicada') $definition['descripcion'] = $category === 'duplicados' ? 'Condiciones de '.$type.' duplicadas' : 'Condiciones de '.$type.' sin registrar';
            }
            $this->groups[$category]['alertas'][$flag] ??= ['codigo' => $flag, ...$definition, 'cantidad' => 0];
            $this->groups[$category]['alertas'][$flag]['cantidad']++;
            $this->groups[$category]['registros'][$exit['id']] ??= ['salida_id' => (int) $exit['id'],
                'vehiculo_id' => $vehicle, 'vehiculo' => $vehicleName, 'fecha_salida' => $exit['fecha_salida'],
                'detalle_tipo' => in_array('entrada', array_column($checks, 'tipo'), true) ? 'entrada' : (in_array('salida', array_column($checks, 'tipo'), true) ? 'salida' : null),
                'detalles' => array_values(array_unique(array_filter(array_column($checks, 'tipo'), fn ($type) => in_array($type, ['salida','entrada'], true)))),
                'alertas' => []];
            $this->groups[$category]['registros'][$exit['id']]['alertas'][] = ['codigo' => $flag, ...$definition];
        }
    }

    private function category(string $code, array $checks, array $conditions): string
    {
        if (str_contains($code, 'activa_mayor')) return 'activas';
        if (str_contains($code, 'duplicad')) {
            foreach (['salida', 'entrada'] as $type) {
                if (! str_contains($code, $type)) continue;
                $matching = array_values(array_filter($checks, fn ($c) => $c['tipo'] === $type));
                if (count($matching) > 1 || (count($matching) === 1 && count($conditions[$matching[0]['id']] ?? []) > 1)) return 'duplicados';
            }
            return 'checklists';
        }
        if (str_contains($code, 'kilometraje') || str_starts_with($code, 'km_')) return 'kilometrajes';
        if (str_contains($code, 'fecha') || str_contains($code, 'duracion') || str_contains($code, 'solicitud_registrada') || $code === 'activa_con_regreso') return 'fechas';
        if (str_contains($code, 'checklist') || str_contains($code, 'condicion_')) return 'checklists';
        if (preg_match('/^(salida|entrada)_/', $code)) return 'campos';
        return 'otros';
    }

    public static function definition(string $code): array
    {
        $labels = [
            'duracion_mayor_24h_revisar' => 'Intervalo administrativo mayor a 24 horas',
            'duracion_no_positiva' => 'Duración cero o negativa',
            'activa_mayor_30_dias' => 'Salida activa por más de 30 días',
            'solicitud_registrada_despues_de_salida' => 'Solicitud capturada después de la salida',
            'duracion_guardada_difiere' => 'Duración guardada distinta de las fechas',
            'duracion_guardada_ausente_o_invalida' => 'Duración guardada sin dato válido',
            'fecha_creacion_ausente_o_invalida' => 'Fecha de solicitud inválida',
            'fecha_salida_ausente_o_invalida' => 'Fecha de salida inválida',
            'fecha_regreso_ausente_o_invalida' => 'Fecha de regreso inválida',
            'fecha_regreso_invalida' => 'Fecha de regreso inválida',
            'fecha_salida_futura' => 'Fecha de salida futura', 'fecha_regreso_futura' => 'Fecha de regreso futura',
            'activa_con_regreso' => 'Salida activa con regreso registrado',
            'kilometraje_decreciente' => 'Kilometraje de entrada menor al de salida',
            'kilometraje_sin_cambio' => 'Kilometraje sin cambio',
            'vehiculo_inexistente' => 'Vehículo no encontrado', 'chofer_inexistente' => 'Chofer no encontrado',
            'solicitante_inexistente' => 'Solicitante no encontrado', 'estado_desconocido' => 'Estado de salida no reconocido',
            'tipo_checklist_desconocido' => 'Tipo de checklist no reconocido',
        ];
        if (isset($labels[$code])) return ['descripcion' => $labels[$code], 'unidad' => 'salidas', 'tipo' => null];
        if (preg_match('/^(salida|entrada)_(.+)_(faltante|valor_desconocido)$/D', $code, $m)) {
            $label = self::FIELDS[$m[2]][0] ?? ['nivel_gasolina' => 'Nivel de gasolina'][$m[2]] ?? 'Campo';
            return ['descripcion' => $label.($m[3] === 'faltante' ? ' sin registrar' : ' con valor no reconocido'),
                'unidad' => 'checklists de '.$m[1], 'tipo' => $m[1]];
        }
        foreach (['salida', 'entrada'] as $type) {
            if ($code === 'checklist_'.$type.'_ausente_o_duplicado') return ['descripcion' => 'Checklist de '.$type.' ausente o duplicado', 'unidad' => 'salidas', 'tipo' => $type];
            if ($code === 'condicion_'.$type.'_ausente_o_duplicada') return ['descripcion' => 'Condiciones de '.$type.' ausentes o duplicadas', 'unidad' => 'salidas', 'tipo' => $type];
            if ($code === 'km_'.$type.'_ausente_o_invalido') return ['descripcion' => 'Kilometraje de '.$type.' sin dato válido', 'unidad' => 'salidas', 'tipo' => $type];
        }
        return ['descripcion' => str_replace('_', ' ', $code), 'unidad' => 'salidas', 'tipo' => null];
    }

    public function vehicleSummary(): array
    {
        ksort($this->vehicles);
        $vehicles = array_values($this->vehicles);
        $frequency = [];
        foreach ($this->frequency as $field => $entry) $frequency[] = ['campo' => $field, 'etiqueta' => $entry['etiqueta'], 'checklists' => count($entry['checklists'])];
        return ['vehiculos' => $vehicles, 'vehiculos_con_hallazgos_ultima_revision' => count(array_filter($vehicles,
            fn ($v) => count($v['ultima_revision']['hallazgos']) > 0)), 'frecuencias_periodo' => $frequency,
            'nota' => 'Condiciones registradas, no diagnóstico mecánico actual. Último registro fechado dentro de las salidas filtradas; frecuencias por checklist, no vehículos distintos.'];
    }

    public function recordGroups(): array
    {
        $names = ['kilometrajes' => 'Kilometrajes', 'checklists' => 'Checklists incompletos', 'fechas' => 'Fechas e intervalos',
            'campos' => 'Campos sin registrar', 'duplicados' => 'Duplicados', 'activas' => 'Activas antiguas', 'otros' => 'Otros registros'];
        $result = [];
        foreach ($names as $code => $name) {
            $data = $this->groups[$code] ?? ['alertas' => [], 'registros' => []];
            $result[] = ['categoria' => $code, 'titulo' => $name, 'salidas_afectadas' => count($data['registros']),
                'alertas' => array_values($data['alertas']), 'registros' => array_values($data['registros'])];
        }
        return $result;
    }
}
