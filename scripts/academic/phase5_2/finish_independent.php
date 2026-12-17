<?php
// Resume only configuration after the verified copy; never reimports or drops data.
require __DIR__.'/environment.php';
$admin = json_decode(file_get_contents($directory.'/independent_admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
try {
    $db = new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4', 'root', $admin['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $db = new PDO('mysql:host=127.0.0.1;port=3307;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
$identity = $db->query('SELECT @@port AS port,@@datadir AS data')->fetch(PDO::FETCH_ASSOC);
if ((int) $identity['port'] !== 3307 || ! str_contains(str_replace('\\', '/', $identity['data']), '/academic_historical/fase5_2/mariadb/data/')) throw new RuntimeException('Wrong independent instance');
$password = bin2hex(random_bytes(24));
$db->exec("ALTER USER 'saico_f52_app'@'127.0.0.1' IDENTIFIED BY ".$db->quote($password));
historicalJson($directory.'/server_config.private.json', [
    'ACADEMIC_F52' => 'true', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307', 'DB_DATABASE' => ACADEMIC_DB,
    'DB_USERNAME' => 'saico_f52_app', 'DB_PASSWORD' => $password, 'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '',
    'APP_ENV' => 'local', 'APP_URL' => 'http://100.124.207.117:8001', 'CACHE_STORE' => 'database',
    'FILESYSTEM_DISK' => 'public', 'ACADEMIC_PUBLIC_ROOT' => storage_path('app/public/academic_f52'),
    'ACADEMIC_PUBLIC_URL' => 'http://100.124.207.117:8001/storage/academic_f52',
    'APP_CONFIG_CACHE' => $directory.'/config.cache.php']);
foreach (['localhost', '127.0.0.1', '::1'] as $host) {
    try {
        $db->exec("ALTER USER IF EXISTS 'root'@".$db->quote($host).' IDENTIFIED BY '.$db->quote($admin['password']));
    } catch (PDOException $e) { throw new RuntimeException('Could not secure independent root account; no source instance was touched'); }
}
$original = historicalPdo($connection['database']);
$original->exec('SET TRANSACTION READ ONLY'); $original->beginTransaction();
historicalJson($directory.'/operational_independent_before.json', ['database' => $connection['database'], 'tables' => databaseFingerprint($original)]);
$original->rollBack();
echo "Independent account configuration completed; no schema reimport.\n";
