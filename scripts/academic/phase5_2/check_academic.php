<?php
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config = config('database.connections.'.config('database.default'));
if (! config('academic_environment.enabled') || ! $app->environment('local') || $config['host'] !== '127.0.0.1' || (int) $config['port'] !== 3307 || $config['database'] !== 'saico_beta_academic_f52' || $config['username'] !== 'saico_f52_app') throw new RuntimeException('Refusing non-academic configuration');
$identity = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db,@@port AS port');
if ($identity->db !== 'saico_beta_academic_f52' || (int) $identity->port !== 3307) throw new RuntimeException('Wrong active connection');
foreach (['vehiculos', 'salidas_vehiculos', 'salidas_checklists', 'checklist_condiciones', 'cargas_combustible'] as $table) echo $table.': '.Illuminate\Support\Facades\DB::table($table)->count().PHP_EOL;
try {
    Illuminate\Support\Facades\DB::select('SELECT * FROM mysql.db LIMIT 1');
    throw new RuntimeException('Account has unexpected system table access');
} catch (Illuminate\Database\QueryException $e) {
    if (($e->errorInfo[1] ?? null) !== 1142) throw new RuntimeException('Unexpected isolation check result');
}
echo "Restricted account: system-table access denied.\n";
