<?php
require __DIR__.'/environment.php';
if (! hash_equals(XLSX_HASH, hash_file('sha256', getenv('USERPROFILE').'/Downloads/Libro1(1).xlsx'))) throw new RuntimeException('Changed Excel');
$prepared = json_decode(file_get_contents($directory.'/prepared_excel.json'), true, 512, JSON_THROW_ON_ERROR);
if ($prepared['source_sha256'] !== XLSX_HASH) throw new RuntimeException('Wrong preparation');
$target = historicalPdo(ACADEMIC_DB);
if ($target->query("SELECT COUNT(*) FROM academic_row_origins WHERE origin='HISTORICO_XLSX'")->fetchColumn()) throw new RuntimeException('Refusing duplicate import');
$target->beginTransaction();
try {
    $origin = $target->prepare('INSERT INTO academic_row_origins(table_name,record_id,origin,source_key,source_json) VALUES(?,?,?,?,?)');
    $insert = $target->prepare('INSERT INTO cargas_combustible(vehiculo_id,fecha_carga,kilometraje,litros,costo_total,precio_por_litro,tipo_combustible,proveedor,tanque_lleno,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,NULL,NOW(),NOW())');
    $count = 0;
    foreach ($prepared['records'] as $i => $row) {
        $raw = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $origin->execute(['staging_excel', $i + 1, 'HISTORICO_XLSX', $row['key'], $raw]);
        if ($row['vehicle_id'] === null) continue;
        if (! in_array($row['fuel'], ['magna', 'premium', 'diesel', 'otro'], true) || ! is_numeric($row['liters']) || $row['liters'] <= 0 || ! is_numeric($row['total']) || $row['total'] < 0 || ! $row['date']) throw new RuntimeException('Unimportable historical row');
        // Direct insert deliberately bypasses recalculation and odometer-master updates.
        $insert->execute([$row['vehicle_id'], $row['date'], $row['odometer_after'], $row['liters'], $row['total'], $row['price'], $row['fuel'], $row['supplier']]);
        $id = (int) $target->lastInsertId();
        $origin->execute(['cargas_combustible', $id, 'HISTORICO_XLSX', $row['key'], $raw]);
        $count++;
    }
    $link = $target->prepare('INSERT INTO academic_fuel_links(excel_key,checklist_id,reading_column,difference_km,difference_days,relation_level,confirmed) VALUES(?,?,?,?,?,?,0)');
    foreach ($prepared['links'] as $row) $link->execute([$row['excel_key'], $row['checklist_id'], $row['reading_column'], $row['difference_km'], $row['difference_days'], $row['relation_level']]);
    $target->commit();
} catch (Throwable $e) { $target->rollBack(); throw $e; }
// Database-scoped audit: future application inserts are removable test activity;
// updates/deletes retain old row values without changing the business operation.
foreach (['users', 'vehiculos', 'salidas_vehiculos', 'salidas_checklists', 'checklist_condiciones', 'checklist_documentos', 'checklist_herramientas', 'checklist_evidencias', 'salidas_tiempos_operativos', 'cargas_combustible'] as $table) {
    $columns = $target->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    $json = implode(',', array_map(fn ($c) => "'".$c['Field']."',OLD.`".$c['Field'].'`', $columns));
    $target->exec("CREATE TRIGGER `f52_{$table}_insert` AFTER INSERT ON `$table` FOR EACH ROW INSERT INTO academic_row_origins(table_name,record_id,origin,source_key) VALUES('$table',NEW.id,'GENERATED_FUNCTIONAL',CONCAT('APP:',NEW.id))");
    foreach (['UPDATE', 'DELETE'] as $event) {
        $suffix = strtolower($event);
        $target->exec("CREATE TRIGGER `f52_{$table}_{$suffix}` AFTER $event ON `$table` FOR EACH ROW INSERT INTO academic_change_log(table_name,record_id,action_name,old_row) VALUES('$table',OLD.id,'$event',JSON_OBJECT($json))");
    }
}
$admin = historicalPdo();
$password = bin2hex(random_bytes(24));
$username = 'saico_f52_local';
foreach (['localhost', '127.0.0.1'] as $host) {
    $admin->exec("CREATE USER '$username'@'$host' IDENTIFIED BY ".$admin->quote($password));
    $admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `".ACADEMIC_DB."`.* TO '$username'@'$host'");
}
historicalJson($directory.'/server_config.private.json', ['DB_DATABASE' => ACADEMIC_DB, 'DB_USERNAME' => $username,
    'DB_PASSWORD' => $password, 'DB_HOST' => '127.0.0.1', 'DB_PORT' => $connection['port'],
    'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '', 'APP_ENV' => 'local',
    'APP_URL' => 'http://100.124.207.117:8000', 'CACHE_STORE' => 'database', 'FILESYSTEM_DISK' => 'public',
    'ACADEMIC_PUBLIC_ROOT' => storage_path('app/public/academic_f52'),
    'ACADEMIC_PUBLIC_URL' => 'http://100.124.207.117:8000/storage/academic_f52',
    'APP_CONFIG_CACHE' => $directory.'/config.cache.php']);
// Copy only files referenced by the imported vehicle module; never fabricate files.
$paths = $target->query('SELECT foto AS path FROM checklist_evidencias UNION SELECT foto_principal FROM vehiculos UNION SELECT poliza_seguro_pdf FROM vehiculos UNION SELECT tarjeta_circulacion_pdf FROM vehiculos')->fetchAll(PDO::FETCH_COLUMN);
$files = ['copied' => 0, 'missing' => 0];
foreach (array_unique(array_filter($paths)) as $path) {
    if (str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, ':')) continue;
    $source = storage_path('app/public/'.$path);
    if (! is_file($source)) { $files['missing']++; continue; }
    $destination = storage_path('app/public/academic_f52/'.$path);
    if (! is_dir(dirname($destination))) mkdir(dirname($destination), 0700, true);
    if (! file_exists($destination)) copy($source, $destination);
    $files['copied']++;
}
historicalJson($directory.'/media_inventory.json', $files);
historicalJson($directory.'/fuel_import.json', ['staged' => count($prepared['records']), 'fuel_history' => $count,
    'pending_alias' => count($prepared['records']) - $count, 'relations' => count($prepared['links']),
    'generated_movements' => 0, 'files' => $files]);
echo json_encode(['fuel_history' => $count, 'staged' => count($prepared['records']), 'links' => count($prepared['links']), 'files' => $files], JSON_PRETTY_PRINT).PHP_EOL;
