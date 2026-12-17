<?php
require __DIR__.'/environment.php';
$credentials = json_decode(file_get_contents($directory.'/server_config.private.json'), true, 512, JSON_THROW_ON_ERROR);
if ((int) $credentials['DB_PORT'] !== 3307) throw new RuntimeException('Independent instance required');
$db = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.ACADEMIC_DB.';charset=utf8mb4', $credentials['DB_USERNAME'], $credentials['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$paths = $db->query('SELECT foto AS path FROM checklist_evidencias UNION SELECT foto_principal FROM vehiculos UNION SELECT poliza_seguro_pdf FROM vehiculos UNION SELECT tarjeta_circulacion_pdf FROM vehiculos')->fetchAll(PDO::FETCH_COLUMN);
$inventory = ['copied' => [], 'missing' => []];
foreach (array_unique(array_filter($paths)) as $path) {
    if (str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, ':')) continue;
    $source = storage_path('app/public/'.$path);
    if (! is_file($source)) { $inventory['missing'][] = $path; continue; }
    $destination = storage_path('app/public/academic_f52/'.$path);
    if (! is_dir(dirname($destination))) mkdir(dirname($destination), 0700, true);
    if (! is_file($destination)) copy($source, $destination);
    if (hash_file('sha256', $source) !== hash_file('sha256', $destination)) throw new RuntimeException('Media copy hash mismatch');
    $inventory['copied'][] = ['path' => $path, 'sha256' => hash_file('sha256', $source)];
}
historicalJson($directory.'/media_inventory.json', $inventory);
echo 'Referenced files copied unchanged: '.count($inventory['copied']).'; missing originals: '.count($inventory['missing']).PHP_EOL;
