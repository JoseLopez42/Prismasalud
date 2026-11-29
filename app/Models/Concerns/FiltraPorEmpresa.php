<?php

namespace App\Models\Concerns;

use App\Services\Empresa\ContextoEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * REC-01: aislamiento por IPS en los modelos clínicos.
 *
 * Lectura: ámbito global 'empresa' (se puede quitar con withoutGlobalScope).
 * Escritura: en creating la empresa la impone la sesión, nunca el formulario;
 *            en updating se prohíbe mover un registro de una IPS a otra.
 */
trait FiltraPorEmpresa
{
    /**
     * Laravel llama a este método al bootear cada modelo que usa el trait.
     */
    protected static function bootFiltraPorEmpresa(): void
    {
        // Filtro de lectura: solo se ven los registros de la IPS de la sesión.
        static::addGlobalScope('empresa', function (Builder $consulta): void {
            $empresaId = ContextoEmpresa::empresaIdFiltro();

            if ($empresaId !== null) {
                $consulta->where($consulta->getModel()->qualifyColumn('empresa_id'), $empresaId);

                return;
            }

            if (ContextoEmpresa::debeForzarVacio()) {
                $consulta->whereRaw('1 = 0');
            }
        });

        // Filtro de escritura al crear: la sesión gana siempre.
        static::creating(function (Model $modelo): void {
            if (! ContextoEmpresa::hayRolEnSesion()) {
                return; // Superadmin o consola: no se fuerza ningún valor.
            }

            $empresaId = ContextoEmpresa::empresaIdSesion();

            if ($empresaId === null) {
                throw new RuntimeException('No se puede crear un registro clínico sin empresa en la sesión.');
            }

            // empresa_id NO está en $fillable: se asigna directo, nunca por POST.
            $modelo->empresa_id = $empresaId;
        });

        // Filtro de escritura al actualizar: un registro no cambia de IPS.
        static::updating(function (Model $modelo): void {
            if (! ContextoEmpresa::hayRolEnSesion()) {
                return;
            }

            if ($modelo->isDirty('empresa_id')) {
                throw new RuntimeException('No se puede cambiar la empresa de un registro clínico.');
            }
        });
    }
}
