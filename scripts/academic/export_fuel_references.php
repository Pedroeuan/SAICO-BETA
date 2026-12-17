<?php

// Read-only reference snapshot. Never seeds, updates odometers or starts services.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('local') || config('database.default') !== 'mysql' ||
    !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Only local loopback MySQL is permitted.');
}
$db = Illuminate\Support\Facades\DB::connection();
$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $vehicles = $db->table('vehiculos')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $fuel = $db->table('cargas_combustible')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $fingerprints = ['vehiculos' => hash('sha256', json_encode($vehicles, JSON_THROW_ON_ERROR)),
        'cargas_combustible' => hash('sha256', json_encode($fuel, JSON_THROW_ON_ERROR))];
    $vehicleColumns = Illuminate\Support\Facades\Schema::getColumnListing('vehiculos');
} finally { $db->rollBack(); }
$verify = null;
foreach ($argv as $argument) if (str_starts_with($argument, '--verify=')) $verify = substr($argument, 9);
if ($verify !== null) {
    $snapshot = json_decode(file_get_contents($verify), true, 512, JSON_THROW_ON_ERROR);
    if (($snapshot['tipo_archivo'] ?? null) !== 'REFERENCIAS_LOCALES_SOLO_LECTURA' || $snapshot['huellas_tablas_operativas'] !== $fingerprints) {
        throw new RuntimeException('Operational source differs. Do not restore or alter records automatically.');
    }
    echo 'Verified unchanged: '.count($vehicles).' vehicles and '.count($fuel)." existing fuel records.\n";
    exit;
}
$safeVehicles = array_map(fn ($r) => array_intersect_key($r, array_flip(['id', 'marca', 'modelo', 'anio', 'kilometraje_actual'])), $vehicles);
$safeFuel = array_map(fn ($r) => array_intersect_key($r, array_flip(['id', 'vehiculo_id', 'fecha_carga', 'kilometraje',
    'litros', 'costo_total', 'precio_por_litro', 'tipo_combustible', 'tanque_lleno'])), $fuel);
$directory = storage_path('app/academic_synthetic/fuel/references');
if (!is_dir($directory) && !mkdir($directory, 0700, true)) throw new RuntimeException('Cannot create reference directory.');
$path = $directory.'/'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.json';
$data = ['tipo_archivo' => 'REFERENCIAS_LOCALES_SOLO_LECTURA', 'generado_en' => now()->toIso8601String(),
    'zona_horaria' => config('app.timezone'), 'vehiculos' => $safeVehicles, 'cargas_existentes' => $safeFuel,
    'columnas_catalogo' => $vehicleColumns, 'huellas_tablas_operativas' => $fingerprints,
    'nota' => 'Snapshot de referencia, no ficha técnica. No contiene placas, proveedores, tickets, fotografías ni documentos. Las huellas incluyen todas las columnas operativas sin exportarlas.'];
$handle = fopen($path, 'x');
if (!$handle) throw new RuntimeException('Cannot create reference snapshot.');
try {
    if (fwrite($handle, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL) === false) {
        throw new RuntimeException('Cannot write reference snapshot.');
    }
} finally { fclose($handle); }
echo $path.PHP_EOL;
