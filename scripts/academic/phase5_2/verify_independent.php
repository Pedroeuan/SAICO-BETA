<?php
require __DIR__.'/environment.php';
$copy = json_decode(file_get_contents($directory.'/independent_copy_integrity.json'), true, 512, JSON_THROW_ON_ERROR);
$credentials = json_decode(file_get_contents($directory.'/server_config.private.json'), true, 512, JSON_THROW_ON_ERROR);
$target = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.ACADEMIC_DB.';charset=utf8mb4', $credentials['DB_USERNAME'], $credentials['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$target->exec("SET time_zone='+00:00'");
$source = historicalPdo(ACADEMIC_DB); $source->exec("SET time_zone='+00:00'");
if (databaseFingerprint($source) !== $copy['tables']) throw new RuntimeException('Original academic source changed');
$current = databaseFingerprint($target);
$drift = array_keys(array_filter($current, fn ($v, $k) => ($copy['tables'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
// Auth/cache/audit are allowed to evolve only inside the new instance.
$historical = ['users','vehiculos','salidas_vehiculos','salidas_checklists','checklist_condiciones','checklist_documentos','checklist_herramientas','checklist_evidencias','cargas_combustible','academic_fuel_links','academic_row_origins'];
if (array_intersect($drift, $historical)) throw new RuntimeException('Historical independent data changed');
$before = json_decode(file_get_contents($directory.'/operational_independent_before.json'), true, 512, JSON_THROW_ON_ERROR);
$original = historicalPdo($before['database']);
$original->exec('SET TRANSACTION READ ONLY'); $original->beginTransaction();
$originalAfter = databaseFingerprint($original); $original->rollBack();
$originalDrift = array_keys(array_filter($originalAfter, fn ($v, $k) => ($before['tables'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
if (array_intersect($originalDrift, $historical)) throw new RuntimeException('Original operational vehicle data changed');
$checks = [
    'checklists_without_exit' => 'SELECT COUNT(*) FROM salidas_checklists c LEFT JOIN salidas_vehiculos s ON s.id=c.salida_vehiculo_id WHERE s.id IS NULL',
    'conditions_without_checklist' => 'SELECT COUNT(*) FROM checklist_condiciones c LEFT JOIN salidas_checklists s ON s.id=c.salida_checklist_id WHERE s.id IS NULL',
    'evidence_without_checklist' => 'SELECT COUNT(*) FROM checklist_evidencias c LEFT JOIN salidas_checklists s ON s.id=c.salida_checklist_id WHERE s.id IS NULL',
    'exits_without_vehicle' => 'SELECT COUNT(*) FROM salidas_vehiculos s LEFT JOIN vehiculos v ON v.id=s.vehiculo_id WHERE v.id IS NULL',
    'fuel_without_vehicle' => 'SELECT COUNT(*) FROM cargas_combustible c LEFT JOIN vehiculos v ON v.id=c.vehiculo_id WHERE v.id IS NULL',
];
$relationships = [];
foreach ($checks as $name => $sql) {
    $relationships[$name] = (int) $target->query($sql)->fetchColumn();
    if ($relationships[$name] !== 0) throw new RuntimeException('Broken vehicle relationship');
}
if ((int) $target->query('SELECT COUNT(*) FROM academic_fuel_links WHERE confirmed<>0')->fetchColumn() !== 0) throw new RuntimeException('Exploratory link was confirmed');
if ((int) $target->query('SELECT COUNT(*) FROM cargas_combustible WHERE vehiculo_id=1')->fetchColumn() !== 0) throw new RuntimeException('SCUBY was imported without approval');
$result = ['independent_port' => 3307, 'academic_source_unchanged' => true, 'historical_target_rows_unchanged' => true,
    'original_vehicle_tables_unchanged' => true, 'original_other_table_drift' => $originalDrift,
    'target_support_table_drift' => $drift, 'relationships' => $relationships,
    'fuel_count' => (int) $target->query('SELECT COUNT(*) FROM cargas_combustible')->fetchColumn(),
    'unconfirmed_links' => (int) $target->query('SELECT COUNT(*) FROM academic_fuel_links WHERE confirmed=0')->fetchColumn(),
    'scuby_pending' => true, 'env_sha256' => hash_file('sha256', base_path('.env'))];
historicalJson($directory.'/independent_final_integrity.json', $result);
echo json_encode($result, JSON_PRETTY_PRINT).PHP_EOL;
