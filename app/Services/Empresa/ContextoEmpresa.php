<?php

namespace App\Services\Empresa;

/**
 * REC-01: decide qué empresa (IPS/EPS) debe verse y escribirse en la sesión actual.
 *
 * Orden de decisión:
 *   a. Rol 1-4 en $_SESSION -> filtrar por $_SESSION['empresa_id']; sin empresa = 1 = 0.
 *   b. superadmin_id        -> sin filtro.
 *   c. Sin rol y en consola -> sin filtro (migraciones, comandos, seeders).
 *   d. Sin rol y en web     -> 1 = 0 (fail-closed).
 *
 * El orden importa: runningInConsole() es TRUE dentro de PHPUnit. Si la consola
 * se evaluara antes que el rol, el filtro nunca se aplicaría en las pruebas.
 */
final class ContextoEmpresa
{
    public const MODO_EMPRESA = 'empresa';

    public const MODO_SIN_EMPRESA = 'sin_empresa';

    public const MODO_SUPERADMIN = 'superadmin';

    public const MODO_CONSOLA = 'consola';

    public const MODO_ANONIMO = 'anonimo';

    /** Roles de la sesión nativa que siempre pertenecen a una IPS. */
    private const ROLES = [1, 2, 3, 4];

    /**
     * Devuelve el modo de aislamiento aplicable en este momento.
     */
    public static function modo(): string
    {
        // (a) El rol manda aunque estemos en PHPUnit (que corre en consola).
        if (self::hayRolEnSesion()) {
            return self::empresaIdSesion() !== null
                ? self::MODO_EMPRESA
                : self::MODO_SIN_EMPRESA;
        }

        // (b) El superadmin administra varias IPS: no lleva filtro.
        if (! empty(self::sesion()['superadmin_id'] ?? null)) {
            return self::MODO_SUPERADMIN;
        }

        // (c) Migraciones y comandos no tienen sesión de usuario.
        if (app()->runningInConsole()) {
            return self::MODO_CONSOLA;
        }

        // (d) Petición web sin sesión reconocida: no se muestra nada.
        return self::MODO_ANONIMO;
    }

    /**
     * Id de la IPS de la sesión. Solo existe para un rol 1-4 con empresa válida.
     */
    public static function empresaIdSesion(): ?int
    {
        if (! self::hayRolEnSesion()) {
            return null;
        }

        $valor = self::sesion()['empresa_id'] ?? null;

        if ($valor === null || $valor === '') {
            return null;
        }

        // La sesión puede traer el id como texto (viene de la petición HTTP).
        $id = filter_var($valor, FILTER_VALIDATE_INT);

        return ($id !== false && $id > 0) ? $id : null;
    }

    /**
     * Id por el que se filtran las consultas, o null cuando no hay filtro.
     */
    public static function empresaIdFiltro(): ?int
    {
        return self::modo() === self::MODO_EMPRESA ? self::empresaIdSesion() : null;
    }

    /**
     * true cuando la consulta debe devolver cero filas (1 = 0).
     */
    public static function debeForzarVacio(): bool
    {
        return in_array(self::modo(), [self::MODO_SIN_EMPRESA, self::MODO_ANONIMO], true);
    }

    /**
     * true cuando hay un rol 1-4 en la sesión nativa de PHP.
     */
    public static function hayRolEnSesion(): bool
    {
        $rol = self::sesion()['tipo_usuario_id'] ?? null;

        return in_array((int) $rol, self::ROLES, true);
    }

    /**
     * Lee $_SESSION sin asumir que session_start() ya se llamó.
     */
    private static function sesion(): array
    {
        return isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [];
    }
}
