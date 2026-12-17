<?php
require dirname(__DIR__).'/phase5_2/environment.php';
$config = json_decode(file_get_contents($directory.'/server_config.private.json'), true);
$pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.ACADEMIC_DB.';charset=utf8mb4', $config['DB_USERNAME'], $config['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET TRANSACTION READ ONLY'); $pdo->beginTransaction();
$result = ['tables' => databaseFingerprint($pdo), 'fuel' => $pdo->query('SELECT COUNT(*) registros, SUM(kilometraje IS NULL) sin_odometro, SUM(tanque_lleno IS NULL) sin_tanque FROM cargas_combustible')->fetch(PDO::FETCH_ASSOC),
    'links' => $pdo->query('SELECT confirmed, COUNT(*) cantidad FROM academic_fuel_links GROUP BY confirmed')->fetchAll(PDO::FETCH_ASSOC), 'files' => []];
$pdo->rollBack();
foreach (['.env','app/Services/Mobile/AcademicFuelService.php','mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/academic_fuel_screen.dart','storage/app/academic_synthetic/fuel/experiments/fase4_v1/metadata.json','storage/app/academic_synthetic/fuel/experiments/fase4_v1/coeficientes_finales.json','mobile_apps/saico_vehiculos_mobile/build/app/outputs/flutter-apk/app-fase5-3-debug.apk'] as $file) $result['files'][$file] = hash_file('sha256', base_path($file));
$out = storage_path('app/academic_historical/fase5_4');
if (!is_dir($out)) mkdir($out, 0700, true);
if (is_file($out.'/baseline.json')) throw new RuntimeException('Baseline already exists');
historicalJson($out.'/baseline.json', $result);
echo json_encode(['fuel'=>$result['fuel'],'links'=>$result['links'],'baseline'=>'storage/app/academic_historical/fase5_4/baseline.json'], JSON_PRETTY_PRINT).PHP_EOL;
