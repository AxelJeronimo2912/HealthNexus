<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'rol.prefijo' => \App\Http\Middleware\RolPrefijo::class,

        ]);
        $middleware->web(append: [
        \Illuminate\Routing\Middleware\ThrottleRequests::class.':web',
        \App\Http\Middleware\RechazarArreglosEnFiltros::class,
        \App\Http\Middleware\RegistrarAccesoMiddleware::class,
        \App\Http\Middleware\CabecerasSeguridad::class,
    ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();