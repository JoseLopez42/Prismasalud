<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AsignarIdSolicitud
{
    public function handle(Request $request, Closure $next): Response
    {
        $cabecera = $request->header('X-Request-Id');
        $idSolicitud = is_string($cabecera) && Str::isUuid($cabecera)
            ? $cabecera
            : Str::uuid()->toString();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $rol = $_SESSION['tipo_usuario_id'] ?? null;

        // Ley 1581 de 2012: en los logs solo van el id de la solicitud, el rol
        // y si hay superadmin. Nunca se registran cédulas, nombres, correos ni
        // datos clínicos, porque son datos personales o sensibles.
        Log::withContext([
            'id_solicitud' => $idSolicitud,
            'tipo_usuario_id' => $rol === null ? null : (int) $rol,
            'es_superadmin' => ! empty($_SESSION['superadmin_id']),
        ]);

        $respuesta = $next($request);
        $respuesta->headers->set('X-Request-Id', $idSolicitud);

        return $respuesta;
    }
}
