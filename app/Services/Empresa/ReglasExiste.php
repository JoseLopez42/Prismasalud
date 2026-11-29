<?php

namespace App\Services\Empresa;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * REC-01 (paso 4): reglas "exists" que solo aceptan registros de la IPS en sesión.
 *
 * Se usa tanto para ids clínicos (cita, historia_clinica, procedimiento) como
 * para cédulas de pacientes y médicos. Si no hay empresa en la sesión se busca
 * empresa_id = 0 (un id inexistente), así que la validación siempre falla.
 */
final class ReglasExiste
{
    public static function enEmpresa(string $tabla, string $columna = 'id'): Exists
    {
        return Rule::exists($tabla, $columna)
            ->where('empresa_id', ContextoEmpresa::empresaIdSesion() ?? 0);
    }
}
