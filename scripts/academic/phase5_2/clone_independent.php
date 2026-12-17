<?php
require __DIR__.'/environment.php';
$destination = new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $destination->query('SELECT @@port AS port,@@datadir AS data')->fetch(PDO::FETCH_ASSOC);
if ((int) $identity['port'] !== 3307 || ! str_contains(str_replace('\\', '/', $identity['data']), '/academic_historical/fase5_2/mariadb/data/')) throw new RuntimeException('Wrong destination instance');
$check = $destination->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?');
$check->execute([ACADEMIC_DB]);
if ($check->fetchColumn()) throw new RuntimeException('Destination exists; refusing overwrite');
$source = historicalPdo(ACADEMIC_DB);
$source->exec("SET time_zone='+00:00'");
$source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$source->exec('SET TRANSACTION READ ONLY');
$source->beginTransaction();
$destination->exec('CREATE DATABASE `'.ACADEMIC_DB.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
$destination->exec('USE `'.ACADEMIC_DB.'`');
$destination->exec("SET time_zone='+00:00'");
$destination->exec('SET FOREIGN_KEY_CHECKS=0');
$destination->exec("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'");
$before = databaseFingerprint($source);
foreach ($before as $table => $fingerprint) {
    $definition = $source->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    $destination->exec($definition);
    $rows = $source->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
        $columns = array_keys($rows[0]);
        $statement = $destination->prepare("INSERT INTO `$table` (`".implode('`,`', $columns).'`) VALUES ('.implode(',', array_fill(0, count($columns), '?')).')');
        foreach ($rows as $row) $statement->execute(array_values($row));
    }
}
$triggers = $source->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
foreach ($triggers as $trigger) {
    $create = $source->query('SHOW CREATE TRIGGER `'.$trigger['Trigger'].'`')->fetch(PDO::FETCH_ASSOC);
    $destination->exec($create['SQL Original Statement']);
}
$source->rollBack();
$destination->exec('SET FOREIGN_KEY_CHECKS=1');
$after = databaseFingerprint($destination);
if ($before !== $after) throw new RuntimeException('Logical copy fingerprints differ');
$academicAfter = historicalPdo(ACADEMIC_DB);
$academicAfter->exec("SET time_zone='+00:00'");
if (databaseFingerprint($academicAfter) !== $before) throw new RuntimeException('Source academic copy changed');
historicalJson($directory.'/independent_copy_integrity.json', ['source_port' => (int) $connection['port'], 'target_port' => 3307,
    'source_unchanged' => true, 'all_table_fingerprints_equal' => true, 'tables' => $before,
    'triggers_copied' => count($triggers), 'copied_at' => date(DATE_ATOM)]);
// These permission statements run EXCLUSIVELY on the freshly initialized instance.
$user = 'saico_f52_app';
$password = bin2hex(random_bytes(24));
$destination->exec("CREATE USER '$user'@'127.0.0.1' IDENTIFIED BY ".$destination->quote($password));
$destination->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON `".ACADEMIC_DB."`.* TO '$user'@'127.0.0.1'");
$rootPassword = bin2hex(random_bytes(24));
historicalJson($directory.'/independent_admin.private.json', ['host' => '127.0.0.1', 'port' => 3307, 'username' => 'root', 'password' => $rootPassword]);
$roots = $destination->query("SELECT User,Host FROM mysql.user WHERE User='root' AND Host IN ('localhost','127.0.0.1','::1')")->fetchAll(PDO::FETCH_ASSOC);
foreach ($roots as $root) {
    $destination->exec('ALTER USER '.$destination->quote($root['User']).'@'.$destination->quote($root['Host']).' IDENTIFIED BY '.$destination->quote($rootPassword));
}
historicalJson($directory.'/server_config.private.json', [
    'ACADEMIC_F52' => 'true', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307', 'DB_DATABASE' => ACADEMIC_DB,
    'DB_USERNAME' => $user, 'DB_PASSWORD' => $password, 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '',
    'APP_ENV' => 'local', 'APP_URL' => 'http://100.124.207.117:8001', 'CACHE_STORE' => 'database',
    'FILESYSTEM_DISK' => 'public', 'ACADEMIC_PUBLIC_ROOT' => storage_path('app/public/academic_f52'),
    'ACADEMIC_PUBLIC_URL' => 'http://100.124.207.117:8001/storage/academic_f52',
    'APP_CONFIG_CACHE' => $directory.'/config.cache.php']);
// Snapshot current original DB for a fresh end-of-task comparison, not an old baseline.
$original = historicalPdo($connection['database']);
$original->exec('SET TRANSACTION READ ONLY'); $original->beginTransaction();
historicalJson($directory.'/operational_independent_before.json', ['database' => $connection['database'], 'tables' => databaseFingerprint($original)]);
$original->rollBack();
echo 'Exact copy verified: '.count($before).' tables and '.count($triggers)." triggers. New app account limited to academic DB on 3307.\n";
