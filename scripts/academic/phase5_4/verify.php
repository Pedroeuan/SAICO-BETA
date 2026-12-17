<?php
require dirname(__DIR__).'/phase5_2/environment.php';
$folder = storage_path('app/academic_historical/fase5_4');
$baseline = json_decode(file_get_contents($folder.'/baseline.json'), true, 512, JSON_THROW_ON_ERROR);
$config = json_decode(file_get_contents($directory.'/server_config.private.json'), true);
$pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.ACADEMIC_DB.';charset=utf8mb4', $config['DB_USERNAME'], $config['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
$current = databaseFingerprint($pdo); $pdo->rollBack();
$drift = array_keys(array_filter($current, fn ($v,$k) => ($baseline['tables'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
if (array_diff($drift, ['personal_access_tokens'])) throw new RuntimeException('Unexpected academic database change');
$unchanged = [];
foreach ($baseline['files'] as $file=>$hash) {
    if (str_starts_with($file, 'app/') || str_starts_with($file, 'mobile_apps/saico_vehiculos_mobile/lib/')) continue;
    if (!hash_equals($hash, hash_file('sha256',base_path($file)))) throw new RuntimeException('Protected original changed: '.$file);
    $unchanged[] = $file;
}
$artifacts = config('academic_fuel.artifacts');
$meta = json_decode(file_get_contents($artifacts.'/metadata.json'), true);
foreach ($meta['sha256_artefactos'] as $name=>$hash) {
    if (!hash_equals($hash,hash_file('sha256',$artifacts.'/'.$name))) throw new RuntimeException('Model artifact changed');
}
$result = ['academic_port'=>3307, 'table_drift'=>$drift, 'historical_tables_unchanged'=>true, 'protected_files_unchanged'=>$unchanged,
    'original_model_artifacts_verified'=>count($meta['sha256_artefactos']), 'fuel_records'=>$current['cargas_combustible']['rows']];
historicalJson($folder.'/final_integrity.json',$result);
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
