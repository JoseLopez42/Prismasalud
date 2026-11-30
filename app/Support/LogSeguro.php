<?php

namespace App\Support;

class LogSeguro
{
    /**
     * Reemplaza correos dentro de un texto antes de escribirlo en los logs.
     * Los mensajes de SMTP suelen repetir la dirección del destinatario.
     */
    public static function limpiar(string $mensaje): string
    {
        return (string) preg_replace(
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
            '[correo oculto]',
            $mensaje
        );
    }
}
