<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if (!$app->environment('local') || $db->getDriverName() !== 'mysql' ||
    !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Only local loopback MySQL is permitted.');
}
$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $source = $db->table('cargas_combustible as c')->select(['c.id', 'c.vehiculo_id', 'c.fecha_carga',
        'c.kilometraje', 'c.litros', 'c.costo_total', 'c.precio_por_litro', 'c.tipo_combustible',
        'c.tanque_lleno', 'c.created_at', 'c.updated_at'])
        ->selectRaw('EXISTS(SELECT 1 FROM vehiculos v WHERE v.id = c.vehiculo_id) AS vehicle_exists')
        ->orderBy('c.id')->get()->map(fn ($r) => (array) $r)->all();
} finally { $db->rollBack(); }
$cutoff = new DateTimeImmutable('now', new DateTimeZone(config('app.timezone')));
$prepared = App\Services\Analytics\FuelDataset::prepare($source, $cutoff);
$summary = ['version_reglas' => App\Services\Analytics\FuelDataset::VERSION,
    'generado_en' => $cutoff->format(DATE_ATOM), 'zona_horaria' => config('app.timezone'),
    'registros' => count($prepared['registros']), 'intervalos' => count($prepared['intervalos']),
    'candidatos_balance_tanque' => array_sum(array_column($prepared['intervalos'], 'candidato_balance_tanque')),
    'aprobados_entrenamiento' => 0, 'entrenamiento_habilitado' => false,
    'nota' => 'Las compras no son consumo por salida. Tanque lleno es declarado; procedencia, cobertura y mediciones requieren revisión.'];
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
if (!in_array('--export', $argv, true)) exit;
$directory = storage_path('app/analytics/fuel_datasets/'.date('Ymd_His').'_'.bin2hex(random_bytes(3)));
if (!mkdir($directory, 0700, true)) throw new RuntimeException('Cannot create private dataset directory.');
function fuelJson(string $path, array $data): void {
    if (file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL) === false) {
        throw new RuntimeException('Cannot write dataset file.');
    }
}
function fuelCsv(string $path, array $headers, array $rows): void {
    $file = fopen($path, 'x');
    if (!$file) throw new RuntimeException('Cannot create CSV.');
    try {
        if (fputcsv($file, $headers, ',', '"', '') === false) throw new RuntimeException('CSV header failed.');
        foreach ($rows as $row) {
            if (fputcsv($file, array_map(fn ($key) => $row[$key] ?? null, $headers), ',', '"', '') === false) throw new RuntimeException('CSV row failed.');
        }
    } finally { fclose($file); }
}
fuelJson($directory.'/fuente_minima.json', ['registros' => $source, 'zona_horaria' => config('app.timezone')]);
$recordHeaders = ['carga_id', 'vehiculo_id', 'fecha_carga', 'kilometraje', 'litros', 'costo_total',
    'precio_guardado', 'precio_calculado', 'tipo_combustible', 'tanque_lleno', 'creado_en',
    'actualizado_en', 'disponible_desde', 'procedencia_verificada', 'aprobado_entrenamiento', 'alertas'];
$intervalHeaders = ['vehiculo_id', 'carga_inicio_id', 'carga_fin_id', 'fecha_inicio', 'fecha_fin',
    'cargas_incluidas', 'etiqueta_disponible_desde', 'km_recorridos', 'litros_repuestos_intervalo', 'gasto_compras_intervalo',
    'litros_por_100km_candidato', 'candidato_balance_tanque', 'procedencia_verificada',
    'aprobado_entrenamiento', 'motivos_revision'];
fuelCsv($directory.'/cargas_preparadas.csv', $recordHeaders, $prepared['registros']);
fuelCsv($directory.'/intervalos_candidatos.csv', $intervalHeaders, $prepared['intervalos']);
$review = array_map(fn ($r) => ['carga_id' => $r['carga_id'], 'procedencia' => 'pendiente',
    'revision_mediciones' => 'pendiente', 'decision_supervisado' => 'pendiente', 'evidencia_revision' => ''], $prepared['registros']);
fuelCsv($directory.'/revision_procedencia.csv', ['carga_id', 'procedencia', 'revision_mediciones', 'decision_supervisado', 'evidencia_revision'], $review);
$dictionary = [];
foreach (array_unique(array_merge($recordHeaders, $intervalHeaders)) as $column) {
    $dictionary[$column] = ['rol' => 'auditoria_no_usar_automaticamente', 'faltante' => 'celda vacía = null, no cero'];
}
$dictionary['km_recorridos']['descripcion'] = 'Odómetro final menos inicial entre tanques llenos declarados. No distancia planificada disponible al inicio.';
$dictionary['litros_repuestos_intervalo']['descripcion'] = 'Suma de cargas posteriores al tanque inicial e incluyendo el tanque final. No consumo medido; supone cobertura completa, mismos niveles y ausencia de otras entradas/salidas de combustible.';
$dictionary['gasto_compras_intervalo']['descripcion'] = 'Suma del costo de esas compras. No costo certificado por salida ni precio constante.';
$dictionary['vehiculo_id']['descripcion'] = 'ID interno categórico, no magnitud numérica; seudonimizado, no anónimo.';
$dictionary['litros_por_100km_candidato']['descripcion'] = '100 * litros repuestos / km; derivado retrospectivo, no entrada predictiva.';
$dictionary['aprobado_entrenamiento']['descripcion'] = 'Siempre 0 en esta fase. Revisar procedencia y mediciones antes de cualquier experimento.';
$dictionary['disponible_desde']['descripcion'] = 'Máximo de creación/última actualización actuales. No reconstruye valores anteriores a una edición; metadato para evitar información posterior al corte.';
$dictionary['etiqueta_disponible_desde']['descripcion'] = 'Máxima disponibilidad observada de las cargas que intervienen. Usar además la fecha de incorporación al dataset; no prueba cuándo existían entradas históricas.';
fuelJson($directory.'/diccionario.json', $dictionary);
$hashes = [];
foreach (['fuente_minima.json', 'cargas_preparadas.csv', 'intervalos_candidatos.csv', 'revision_procedencia.csv', 'diccionario.json'] as $file) $hashes[$file] = hash_file('sha256', $directory.'/'.$file);
fuelJson($directory.'/manifest.json', array_merge($summary, ['sha256' => $hashes,
    'origen' => 'Conexión MySQL local; snapshot de solo lectura; sin datos personales, tickets ni texto libre',
    'division_temporal_realizada' => false, 'modelo_entrenado' => false]));
echo 'Dataset privado: '.$directory.PHP_EOL;
