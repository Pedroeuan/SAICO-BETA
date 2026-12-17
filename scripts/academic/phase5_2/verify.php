<?php
require __DIR__.'/environment.php';
$before = json_decode(file_get_contents($directory.'/operational_before.json'), true, 512, JSON_THROW_ON_ERROR);
$original = historicalPdo($before['database']);
$original->exec('SET TRANSACTION READ ONLY');
$original->beginTransaction();
try {
    $current = databaseFingerprint($original);
    $changed = array_keys(array_filter($current, fn ($value, $key) => ($before['tables'][$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
    $vehicleTables = ['vehiculos', 'salidas_vehiculos', 'salidas_checklists', 'checklist_condiciones', 'checklist_documentos', 'checklist_evidencias', 'checklist_herramientas', 'cargas_combustible', 'salidas_tiempos_operativos', 'users'];
    if (array_intersect($changed, $vehicleTables)) throw new RuntimeException('Operational vehicle table fingerprint changed');
} finally { $original->rollBack(); }
$target = historicalPdo(ACADEMIC_DB);
$target->exec("SET time_zone='+00:00'");
$tables = json_decode(file_get_contents($directory.'/imported_sql_tables.json'), true, 512, JSON_THROW_ON_ERROR);
$access = json_decode(file_get_contents($directory.'/local_access.private.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($tables as $table => $hash) {
    $found = tableFingerprint($target, $table, $table === 'users' ? [$access['id']] : []);
    if ($found !== $hash) throw new RuntimeException('Imported historical rows changed: '.$table);
}
$checks = [
    'checklists_without_exit' => 'SELECT COUNT(*) FROM salidas_checklists c LEFT JOIN salidas_vehiculos s ON s.id=c.salida_vehiculo_id WHERE s.id IS NULL',
    'conditions_without_checklist' => 'SELECT COUNT(*) FROM checklist_condiciones c LEFT JOIN salidas_checklists s ON s.id=c.salida_checklist_id WHERE s.id IS NULL',
    'exits_without_vehicle' => 'SELECT COUNT(*) FROM salidas_vehiculos s LEFT JOIN vehiculos v ON v.id=s.vehiculo_id WHERE v.id IS NULL',
    'exits_without_driver' => 'SELECT COUNT(*) FROM salidas_vehiculos s LEFT JOIN users u ON u.id=s.chofer_id WHERE u.id IS NULL',
];
$relationships = [];
foreach ($checks as $name => $sql) $relationships[$name] = (int) $target->query($sql)->fetchColumn();
$result = ['operational_unchanged' => ! $changed, 'operational_vehicle_tables_unchanged' => true,
    'changed_tables_outside_vehicle_module' => $changed, 'historical_sql_unchanged' => true,
    'relationships' => $relationships,
    'staged_excel' => (int) $target->query("SELECT COUNT(*) FROM academic_row_origins WHERE table_name='staging_excel'")->fetchColumn(),
    'imported_fuel' => (int) $target->query('SELECT COUNT(*) FROM cargas_combustible')->fetchColumn(),
    'links' => (int) $target->query('SELECT COUNT(*) FROM academic_fuel_links')->fetchColumn()];
historicalJson($directory.'/integrity.json', $result);
echo json_encode($result, JSON_PRETTY_PRINT).PHP_EOL;
