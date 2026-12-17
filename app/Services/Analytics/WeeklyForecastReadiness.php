<?php

namespace App\Services\Analytics;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only preparation. KPI eligibility does not certify training provenance. */
class WeeklyForecastReadiness
{
    public function inspect(): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone(config('app.timezone')));
        return DB::transaction(function () use ($now) {
            $vehicles = DB::table('vehiculos')->orderBy('id')->get(['id', 'marca', 'modelo']);
            $checks = DB::table('salidas_checklists')->get(['id', 'salida_vehiculo_id', 'tipo'])->groupBy('salida_vehiculo_id');
            $conditions = DB::table('checklist_condiciones')->get(['salida_checklist_id', 'kilometraje'])->groupBy('salida_checklist_id')
                ->map(fn ($rows) => $rows->map(fn ($r) => (array) $r)->all())->all();
            $events = Schema::hasTable('salidas_tiempos_operativos')
                ? DB::table('salidas_tiempos_operativos')->get(['salida_vehiculo_id', 'tipo', 'ocurrido_at', 'registrado_at', 'zona_horaria'])->groupBy('salida_vehiculo_id') : collect();
            $exits = DB::table('salidas_vehiculos')->select(['id', 'vehiculo_id', 'estatus', 'fecha_salida', 'fecha_regreso', 'duracion_minutos', 'created_at'])
                ->selectRaw('EXISTS(SELECT 1 FROM vehiculos v WHERE v.id=salidas_vehiculos.vehiculo_id) AS vehicle_exists')
                ->selectRaw('EXISTS(SELECT 1 FROM users u WHERE u.id=salidas_vehiculos.chofer_id) AS driver_exists')
                ->selectRaw('EXISTS(SELECT 1 FROM users u WHERE u.id=salidas_vehiculos.solicitado_por) AS requester_exists')->orderBy('id')->get();
            $prepared = [];
            foreach ($exits as $exit) {
                $checkRows = $checks->get($exit->id, collect())->map(fn ($c) => (array) $c)->all();
                $row = SalidasDataset::row((array) $exit, $checkRows, $conditions, $now);
                $operational = OperationalDataset::row((array) $exit, $events->get($exit->id, collect())->map(fn ($e) => (array) $e)->all(), (bool) $row['ambos_checklists_unicos'], $now);
                $prepared[] = ['salida_id' => $exit->id, 'vehiculo_id' => $exit->vehiculo_id,
                    'fecha_registrada_salida' => $row['fecha_salida'], 'fecha_registrada_cierre' => $row['fecha_regreso'],
                    'km_salida' => $row['km_salida'], 'km_entrada' => $row['km_entrada'],
                    'km_candidato' => $row['elegible_kpi_km'] ? $row['km_recorridos'] : null,
                    'regreso_operativo' => $operational['regreso_real'],
                    'cronologia_operativa_elegible' => (bool) $operational['elegible_kpi_operativo'],
                    'disponible_desde' => $operational['etiqueta_disponible_desde'],
                    'motivos_km' => $row['motivos_exclusion_km'],
                    'motivos_temporales' => $operational['motivos_exclusion'],
                    'procedencia' => 'NO_VERIFICADA', 'aprobado_entrenamiento' => false];
            }
            $cards = [];
            foreach ($vehicles as $v) {
                $rows = array_values(array_filter($prepared, fn ($r) => $r['vehiculo_id'] == $v->id));
                $km = array_values(array_filter($rows, fn ($r) => $r['km_candidato'] !== null));
                $dated = array_values(array_filter($km, fn ($r) => $r['cronologia_operativa_elegible']));
                $dates = array_values(array_filter(array_column($km, 'fecha_registrada_cierre')));
                sort($dates);
                $cards[] = ['vehiculo_id' => $v->id, 'nombre' => trim($v->marca.' '.$v->modelo),
                    'estado' => 'DATOS_INSUFICIENTES', 'disponible' => false,
                    'motivo' => 'Historial sin validar para pronóstico semanal.',
                    'kilometros_previstos' => null, 'gasto_estimado_mxn' => null,
                    'modelo_km' => null, 'modelo_gasto' => null, 'unidad_gasto' => 'MXN',
                    'salidas' => count($rows), 'intervalos_km_candidatos' => count($km),
                    'intervalos_con_cronologia_operativa' => count($dated),
                    'primer_cierre_candidato' => $dates[0] ?? null,
                    'ultimo_cierre_candidato' => $dates ? end($dates) : null,
                    'observaciones_aprobadas' => 0, 'procedencia_historial' => 'NO_VERIFICADA'];
            }
            return ['version_preparacion' => '5.1.0', 'actualizado_en' => $now->format(DATE_ATOM),
                'zona_horaria' => config('app.timezone'),
                'periodo' => ['desde' => $now->modify('+1 day')->format('Y-m-d'), 'hasta' => $now->modify('+7 days')->format('Y-m-d'), 'dias' => 7],
                'entrenamiento_habilitado' => false, 'uso_operativo' => false,
                'ambito' => 'ACADEMICO_EXPERIMENTAL', 'vehiculos' => $cards,
                'compatibilidad_gasto' => 'NO_VALIDADA: modelo sintético por intervalo, no por semana real.',
                'registros_preparados' => $prepared];
        });
    }
}
