<?php
require 'vendor/autoload.php';
$c = json_decode(file_get_contents('storage/app/academic_historical/fase5_2/server_config.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname='.$c['DB_DATABASE'].';charset=utf8mb4', $c['DB_USERNAME'], $c['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sql = "SELECT id, vehiculo_id, fecha_carga, kilometraje, litros, costo_total, tanque_lleno FROM cargas_combustible WHERE vehiculo_id IN (1,2,3,4,5,6,7) ORDER BY vehiculo_id, fecha_carga, id";
$stmt = $pdo->query($sql, PDO::FETCH_ASSOC);
$all = [];
foreach ($stmt as $r) $all[] = $r;
echo json_encode($all, JSON_UNESCAPED_UNICODE);