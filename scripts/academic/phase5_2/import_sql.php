<?php
require __DIR__.'/environment.php';
$source = getenv('USERPROFILE').'/Downloads/saico_beta.sql';
if (! hash_equals(SQL_HASH, hash_file('sha256', $source))) throw new RuntimeException('Unexpected SQL source');
if ($connection['database'] === ACADEMIC_DB) throw new RuntimeException('Run importer from original local configuration');
$admin = historicalPdo();
$check = $admin->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?');
$check->execute([ACADEMIC_DB]);
if ($check->fetchColumn()) throw new RuntimeException('Academic database already exists; refusing overwrite');
$operational = historicalPdo($connection['database']);
$operational->exec('SET TRANSACTION READ ONLY');
$operational->beginTransaction();
historicalJson($directory.'/operational_before.json', ['database' => $connection['database'], 'tables' => databaseFingerprint($operational)]);
$operational->rollBack();
$sql = file_get_contents($source);
if (preg_match('/^\s*(USE\s|CREATE\s+DATABASE|DROP\s+DATABASE|GRANT\s|DELIMITER\s)/mi', $sql)) throw new RuntimeException('Unsafe database-level statements');
$admin->exec('CREATE DATABASE `'.ACADEMIC_DB.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
$target = historicalPdo(ACADEMIC_DB);
$target->exec('SET FOREIGN_KEY_CHECKS=0');
// The exact reviewed source is executed only on the new database, with original IDs.
$target->exec($sql);
$target->exec('SET FOREIGN_KEY_CHECKS=1');
$tables = databaseFingerprint($target);
historicalJson($directory.'/imported_sql_tables.json', $tables);
foreach (['personal_access_tokens', 'cache', 'cache_locks', 'cargas_combustible', 'salidas_tiempos_operativos', 'encuestas_satisfaccion_vehicular'] as $table) {
    if (isset($tables[$table])) continue;
    $definition = $operational->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $definition = preg_replace('/ AUTO_INCREMENT=\d+/', ' AUTO_INCREMENT=1', $definition);
    $target->exec($definition);
}
// Original SQL has no fuel table. Missing historical readings must remain NULL.
$target->exec('ALTER TABLE cargas_combustible MODIFY kilometraje INT NULL, MODIFY tanque_lleno TINYINT(1) NULL DEFAULT NULL');
$target->exec('CREATE TABLE academic_row_origins (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, table_name VARCHAR(80) NOT NULL, record_id BIGINT NOT NULL, origin VARCHAR(40) NOT NULL, source_key VARCHAR(180) NOT NULL, source_json LONGTEXT NULL, UNIQUE KEY origin_row(table_name,record_id))');
$target->exec('CREATE TABLE academic_change_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, table_name VARCHAR(80), record_id BIGINT, action_name VARCHAR(12), old_row LONGTEXT NULL, changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$target->exec('CREATE TABLE academic_fuel_links (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, excel_key VARCHAR(180), checklist_id INT, reading_column VARCHAR(40), difference_km INT, difference_days INT, relation_level VARCHAR(60), confirmed TINYINT DEFAULT 0)');
// No edits to imported users/passwords. Separate removable account for local exercises.
$password = bin2hex(random_bytes(8));
$insert = $target->prepare('INSERT INTO users (name,email,password,rol,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())');
$insert->execute(['Acceso local', 'acceso.f52@saico.local', password_hash($password, PASSWORD_BCRYPT), 'Administrador']);
$userId = (int) $target->lastInsertId();
$target->prepare('INSERT INTO academic_row_origins(table_name,record_id,origin,source_key) VALUES(?,?,?,?)')->execute(['users', $userId, 'GENERATED_FUNCTIONAL', 'local_access_f52']);
historicalJson($directory.'/local_access.private.json', ['email' => 'acceso.f52@saico.local', 'password' => $password, 'id' => $userId, 'database' => ACADEMIC_DB]);
$references = ['vehicles' => $target->query('SELECT id,placa,marca,modelo,anio,kilometraje_actual FROM vehiculos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    'readings' => $target->query("SELECT c.id AS checklist_id,c.salida_vehiculo_id AS salida_id,c.tipo,s.vehiculo_id,cc.kilometraje,CASE WHEN c.tipo='salida' THEN s.fecha_salida ELSE s.fecha_regreso END AS recorded_date FROM salidas_checklists c JOIN salidas_vehiculos s ON s.id=c.salida_vehiculo_id LEFT JOIN checklist_condiciones cc ON cc.salida_checklist_id=c.id ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC)];
historicalJson($directory.'/references.json', $references);
historicalJson($directory.'/source_manifest.json', ['database' => ACADEMIC_DB, 'sql_sha256' => SQL_HASH, 'xlsx_sha256' => XLSX_HASH,
    'imported_tables' => $tables, 'generated_users' => [$userId], 'synthetic_movements' => 0,
    'note' => 'Original source preserved. Dump contains external references to absent non-vehicle modules. No placeholder historical rows generated.']);
echo 'Imported exclusively into '.ACADEMIC_DB.PHP_EOL;
foreach ($tables as $table => $info) echo $table.': '.$info['rows'].PHP_EOL;
