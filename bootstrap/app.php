<?php

use App\Http\Middleware\AsignarIdSolicitud;
use App\Http\Middleware\EsAdministrador;
use App\Http\Middleware\EsFarmaceuta;
use App\Http\Middleware\EsMedico;
use App\Http\Middleware\EsSuperAdmin;
use App\Http\Middleware\EsUsuario;
use App\Http\Middleware\RegistrarUsuarioAuditoria;
use App\Http\Middleware\VerificarLicencia;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'esadministrador' => EsAdministrador::class,
            'esusuario' => EsUsuario::class,
            'esmedico' => EsMedico::class,
            'esfarmaceuta' => EsFarmaceuta::class,
            'essuperadmin' => EsSuperAdmin::class,
            'verificarlicencia' => VerificarLicencia::class,
        ]);

        // REC-09: primero contextualizamos los logs y luego registramos al
        // usuario de la sesión para la auditoría de MariaDB (@usuario_app).
        $middleware->web(append: [
            AsignarIdSolicitud::class,
            RegistrarUsuarioAuditoria::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // REC-05: si alguien envía datos de tarjeta a mano, no deben quedar en la sesión.
        // Así old() nunca los devuelve al formulario. También se excluyen las contraseñas.
        $exceptions->dontFlash([
            'numero_tarjeta',
            'vencimiento_tarjeta',
            'nombre_tarjeta',
            'cvv',
            'codigo',
            'contrasena',
            'contrasena_confirmation',
            'password',
            'password_confirmation',
            'password_actual',
        ]);
    })
    ->booted(function (): void {
        // REC-09: el monitoreo externo usa /up; si la base no responde,
        // la excepción hace que Laravel devuelva 500.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');
        });
    })
    ->create();
