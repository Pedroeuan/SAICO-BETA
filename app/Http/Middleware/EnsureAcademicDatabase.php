<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;

class EnsureAcademicDatabase
{
    public function handle($request, Closure $next)
    {
        if (config('academic_environment.enabled')) {
            $connection = config('database.connections.'.config('database.default'));
            abort_unless(app()->environment('local') && $connection['driver'] === 'mysql'
                && $connection['host'] === '127.0.0.1' && (int) $connection['port'] === 3307
                && $connection['database'] === 'saico_beta_academic_f52' && $connection['username'] === 'saico_f52_app', 503);
            $actual = DB::selectOne('SELECT DATABASE() AS db,@@port AS port');
            abort_unless($actual->db === 'saico_beta_academic_f52' && (int) $actual->port === 3307, 503);
        }
        return $next($request);
    }
}
