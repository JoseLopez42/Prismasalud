<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 | REC-01 (PASO 5): backfill de empresa_id en historia_clinica.
 |
 | No se fijan ids: para cada historia sin empresa se recogen todas las empresas
 | que aparecen como evidencia (la cita propia, las citas y prescripciones del
 | mismo paciente y la empresa del médico). Solo se asigna cuando todas las
 | empresas encontradas son la misma y no es nula. Si no hay evidencia o hay
 | más de una empresa, la fila se deja NULL y el PASO 6 fallará con su mensaje.
 |
 | Los ids actualizados se guardan en rec01_backfill_historia para que down()
 | revierta exactamente esas filas y luego borre la tabla auxiliar.
 */
return new class extends Migration
{
    /** Tabla pequeña que guarda los ids de historia_clinica actualizados. */
    private string $tablaAuxiliar = 'rec01_backfill_historia';

    public function up(): void
    {
        // La tabla auxiliar se crea fuera de la transacción (DDL en MariaDB).
        if (! Schema::hasTable($this->tablaAuxiliar)) {
            Schema::create($this->tablaAuxiliar, function (Blueprint $table): void {
                $table->unsignedBigInteger('id')->primary();
            });
        }

        DB::transaction(function (): void {
            // Si el paso se reejecutó tras un fallo, se parte de cero.
            DB::table($this->tablaAuxiliar)->delete();

            $actualizadas = [];

            DB::table('historia_clinica')
                ->whereNull('empresa_id')
                ->chunkById(500, function ($historias) use (&$actualizadas): void {
                    foreach ($historias as $historia) {
                        $empresas = [];

                        // 1. Empresa de la cita que originó la historia, si la tiene.
                        if ($historia->id_cita !== null) {
                            $empresaCita = DB::table('cita')
                                ->where('id', $historia->id_cita)
                                ->value('empresa_id');

                            if ($empresaCita !== null) {
                                $empresas[] = (int) $empresaCita;
                            }
                        }

                        // 2. Empresas de las citas del mismo paciente.
                        $empresasCitas = DB::table('cita')
                            ->where('cedula_usuario', $historia->cedula_paciente)
                            ->whereNotNull('empresa_id')
                            ->distinct()
                            ->pluck('empresa_id')
                            ->all();

                        foreach ($empresasCitas as $empresaId) {
                            $empresas[] = (int) $empresaId;
                        }

                        // 2b. Empresas de las prescripciones del mismo paciente.
                        $empresasPrescripciones = DB::table('prescripcion')
                            ->where('cedula_paciente', $historia->cedula_paciente)
                            ->whereNotNull('empresa_id')
                            ->distinct()
                            ->pluck('empresa_id')
                            ->all();

                        foreach ($empresasPrescripciones as $empresaId) {
                            $empresas[] = (int) $empresaId;
                        }

                        // 3. Empresa del médico que elaboró la historia.
                        $empresaMedico = DB::table('medico')
                            ->where('cedula', $historia->cedula_medico)
                            ->value('empresa_id');

                        if ($empresaMedico !== null) {
                            $empresas[] = (int) $empresaMedico;
                        }

                        // Un NULL no cuenta como evidencia: no apunta a ninguna IPS.
                        $empresas = array_values(array_unique($empresas));

                        // Solo se escribe si hay exactamente una empresa no nula.
                        if (count($empresas) !== 1) {
                            continue;
                        }

                        DB::table('historia_clinica')
                            ->where('id', $historia->id)
                            ->whereNull('empresa_id')
                            ->update(['empresa_id' => $empresas[0]]);

                        $actualizadas[] = ['id' => $historia->id];
                    }
                });

            foreach (array_chunk($actualizadas, 500) as $grupo) {
                DB::table($this->tablaAuxiliar)->insert($grupo);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable($this->tablaAuxiliar)) {
            return;
        }

        $ids = DB::table($this->tablaAuxiliar)->pluck('id')->all();

        foreach (array_chunk($ids, 500) as $grupo) {
            DB::table('historia_clinica')
                ->whereIn('id', $grupo)
                ->update(['empresa_id' => null]);
        }

        Schema::drop($this->tablaAuxiliar);
    }
};
