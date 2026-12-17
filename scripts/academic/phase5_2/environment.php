<?php
// Shared CLI safeguards. Never points a write connection at the operational DB.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
const ACADEMIC_DB = 'saico_beta_academic_f52';
const SQL_HASH = 'a6c7d204453bd011d87d0611f42fd0a5af73bb28159e79c905147ec7fd41c69e';
const XLSX_HASH = 'b0194fe92eddb1acd0ea0bb93abcac6ecb5f3bf169179072fb4316d4dff7d5cc';
$connection = config('database.connections.mysql');
if (! $app->environment('local') || ! in_array($connection['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Local loopback environment required');
}
$directory = storage_path('app/academic_historical/fase5_2');
if (! is_dir($directory)) mkdir($directory, 0700, true);
function historicalPdo(?string $database = null): PDO {
    global $connection;
    if ($database !== null && ! preg_match('/^[a-zA-Z0-9_]+$/D', $database)) throw new RuntimeException('Invalid DB');
    return new PDO('mysql:host='.$connection['host'].';port='.$connection['port'].';charset=utf8mb4'.($database ? ';dbname='.$database : ''),
        $connection['username'], $connection['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function historicalJson(string $path, mixed $data): void {
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}
function tableFingerprint(PDO $pdo, string $table, array $excludeIds = []): array {
    if (! preg_match('/^[a-zA-Z0-9_]+$/D', $table)) throw new RuntimeException('Invalid table');
    $where = $excludeIds ? ' WHERE id NOT IN ('.implode(',', array_map('intval', $excludeIds)).')' : '';
    $rows = $pdo->query("SELECT * FROM `$table`".$where)->fetchAll(PDO::FETCH_ASSOC);
    $lines = array_map(fn ($r) => json_encode($r, JSON_THROW_ON_ERROR), $rows);
    sort($lines, SORT_STRING);
    return ['rows' => count($rows), 'sha256' => hash('sha256', implode("\n", $lines))];
}
function databaseFingerprint(PDO $pdo): array {
    $result = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $row) $result[$row[0]] = tableFingerprint($pdo, $row[0]);
    ksort($result);
    return $result;
}
