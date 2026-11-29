<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | REC-01 (PASO 6): empresa_id obligatoria en las tablas clínicas.
 |
 | Antes de tocar el esquema se revisan las 6 tablas. Si queda algún NULL se
 | lanza una excepción con el detalle y no se altera ninguna tabla: esta
 | migración nunca rellena datos por su cuenta.
 |
 | El MODIFY raw conserva la llave foránea hacia empresas (RESTRICT al borrar,
 | CASCADE al actualizar) y el comentario original de la columna.
 | medico y usuarios NO se tocan: siguen con empresa_id nullable.
 */
return new class extends Migration
{
    /** Tablas clínicas que pasan a empresa_id NOT NULL. */
    private array $tablas = [
        'cita',
        'historia_clinica',
        'diagnostico',
        'enfermedad',
        'procedimiento',
        'prescripcion',
    ];

    /** Se conserva el comentario que ya tenía la columna (DBA-11). */
    private string $comentario = 'IPS/EPS dueña del registro (DBA-11)';

    public function up(): void
    {
        $this->validarSinNulos();

        foreach ($this->tablas as $tabla) {
            DB::statement(
                "ALTER TABLE `{$tabla}` MODIFY `empresa_id` BIGINT UNSIGNED NOT NULL COMMENT '{$this->comentario}'"
            );
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla) {
            DB::statement(
                "ALTER TABLE `{$tabla}` MODIFY `empresa_id` BIGINT UNSIGNED NULL COMMENT '{$this->comentario}'"
            );
        }
    }

    /**
     * Fail-closed: si alguna tabla conserva NULL, se aborta antes de alterar.
     */
    private function validarSinNulos(): void
    {
        $conNulos = [];

        foreach ($this->tablas as $tabla) {
            $cantidad = DB::table($tabla)->whereNull('empresa_id')->count();

            if ($cantidad > 0) {
                $conNulos[] = sprintf('%s (%d fila(s))', $tabla, $cantidad);
            }
        }

        if ($conNulos !== []) {
            throw new RuntimeException(
                'REC-01: no se puede aplicar NOT NULL a empresa_id; quedan registros sin empresa en: '
                .implode(', ', $conNulos)
                .'. Corrija esos datos antes de migrar; esta migración no rellena valores automáticamente.'
            );
        }
    }
};
