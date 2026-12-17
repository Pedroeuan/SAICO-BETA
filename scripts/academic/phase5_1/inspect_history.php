<?php

// Private diagnostics only; a read-only MySQL transaction prevents accidental writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if (! $app->environment('local') || $db->getDriverName() !== 'mysql' ||
    ! in_array(config('database.connections.mysql.host'), ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('Local loopback MySQL only');
}
$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $diagnostic = (new App\Services\Analytics\WeeklyForecastReadiness)->inspect();
    $hashes = [];
    foreach (['vehiculos', 'salidas_vehiculos', 'salidas_checklists', 'checklist_condiciones', 'salidas_tiempos_operativos', 'cargas_combustible'] as $table) {
        $rows = $db->table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $hashes[$table] = ['filas' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
    }
    $diagnostic['huellas_tablas'] = $hashes;
} finally { $db->rollBack(); }
$args = getopt('', ['export', 'verify:']);
if (isset($args['verify'])) {
    $before = json_decode(file_get_contents($args['verify']), true, 512, JSON_THROW_ON_ERROR);
    if ($before['huellas_tablas'] !== $hashes) throw new RuntimeException('Table fingerprints changed');
    echo "All six table fingerprints unchanged.\n";
    exit;
}
if (isset($args['export'])) {
    $dir = storage_path('app/academic_synthetic/forecast_readiness');
    if (! is_dir($dir)) mkdir($dir, 0700, true);
    $path = $dir.'/'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.json';
    file_put_contents($path, json_encode($diagnostic, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    echo $path.PHP_EOL;
}
unset($diagnostic['registros_preparados']);
echo json_encode($diagnostic, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
