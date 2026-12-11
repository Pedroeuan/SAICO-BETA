<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Define tus políticas de acceso aquí
        /*Gate::define('Superadmin-access', function ($user) { 
            return $user->rol === 'Super Administrador';
        });*/

        Gate::define('administrador-access', function ($user) { 
            return $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });

        Gate::define('cliente-access', function ($user) {
            return $user->rol === 'Cliente' || $user->rol === 'Super Administrador';
        });

        Gate::define('ventas-access', function ($user) {
            return $user->rol === 'Ventas' || $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });
        Gate::define('ventas-equipos-access', function ($user) {
            return $user->rol === 'Ventas' || $user->rol === 'Equipos' || $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });
        Gate::define('equipos-tecnicos-tics-laboratorio-access', function ($user) {
            return  $user->rol === 'Equipos' || $user->rol === 'Técnicos' || $user->rol === 'Tics' || $user->rol === 'Laboratorio' || $user->rol === 'Administrador' || $user->rol === 'Super Administrador'; /*$user->rol === 'Ventas' ||*/
        });
        Gate::define('ventas-equipos-tecnicos-access', function ($user) {
            return $user->rol === 'Ventas' || $user->rol === 'Equipos' || $user->rol === 'Técnicos' || $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });
        Gate::define('tecnicos-access', function ($user) {
            return $user->rol === 'Técnicos' || $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });

        Gate::define('planeacion-access', function ($user) {
            return $user->rol === 'Planeación' || $user->rol === 'Super Administrador';
        });

        Gate::define('equipos-access', function ($user) {
            return $user->rol === 'Equipos' || $user->rol === 'Super Administrador' || $user->rol === 'Administrador';
        });

        Gate::define('equipos-lab-access', function ($user) {
            return $user->rol === 'Equipos' || $user->rol === 'Super Administrador' || $user->rol === 'Administrador' || $user->rol === 'Laboratorio' || $user->rol === 'Tics';
        });

        Gate::define('tecnicos-equipos-lab-access', function ($user) {
            return $user->rol === 'Técnicos' || $user->rol === 'Equipos' || $user->rol === 'Super Administrador' || $user->rol === 'Administrador' || $user->rol === 'Laboratorio';
        });

        Gate::define('tecnicos-equipos-lab-ventas-access', function ($user) {
            return $user->rol === 'Técnicos' || $user->rol === 'Equipos' || $user->rol === 'Super Administrador' || $user->rol === 'Administrador' || $user->rol === 'Laboratorio' || $user->rol === 'Tics' || $user->rol === 'Ventas';
        });

        Gate::define('tecnicos-equipos-access', function ($user) {
            return $user->rol === 'Técnicos' || $user->rol === 'Equipos' || $user->rol === 'Super Administrador' || $user->rol === 'Administrador';
        });
        Gate::define('vehiculos-admin-access', function($user) { // define los roles de vehiculos
            return $user->rol === 'Administrador' || $user->rol === 'Super Administrador';
        });
        Gate::define('tics-access', function($user) { // define los roles de tics
            return $user->rol === 'Administrador' || $user->rol === 'Super Administrador' || $user->rol === 'Tics';
        });
    }
}
