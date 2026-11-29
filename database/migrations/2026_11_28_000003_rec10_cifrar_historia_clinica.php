<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/*
| REC-10: cifrado de los textos clínicos de `historia_clinica`.
|
| Las 4 columnas ya son TEXT, así que la migración solo transforma datos:
|   1. up():   cifra con Crypt::encryptString (mismo formato del cast 'encrypted').
|   2. down(): descifra con Crypt::decryptString.
|
| Se usa DB::table en lugar del modelo para no depender del global scope
| FiltraPorEmpresa ni de que el cast vuelva a cifrar al escribir.
|
| IDEMPOTENTE: solo se toca un valor si todavía no tiene forma de payload
| cifrado. Se puede volver a ejecutar up() sin cifrar dos veces (y sin
| generar más filas en auditoria_clinica).
|
| OJO: trg_auditoria_hc_update copia OLD en auditoria_clinica, que es
| inmutable. Cada fila actualizada por up() deja ahí el texto PLANO previo;
| down() deja el texto CIFRADO previo. No se tocan los triggers ni la tabla.
|
| Ejecutar SOLO esta migración, con la conexión de migraciones:
|   php artisan migrate --database=migraciones --path=database/migrations/2026_11_28_000003_rec10_cifrar_historia_clinica.php
*/
return new class extends Migration
{
    // Columnas que pasan a tener el cast 'encrypted' en HistoriaClinica.
    private array $columnas = [
        'motivo_consulta',
        'antecedentes',
        'examen_fisico',
        'observaciones',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            DB::table('historia_clinica')->chunkById(200, function ($filas) {
                foreach ($filas as $fila) {
                    $cambios = [];

                    foreach ($this->columnas as $columna) {
                        $valor = $fila->$columna;

                        // NULL se conserva; lo que ya parece cifrado no se toca.
                        if ($valor !== null && ! $this->esCifrado((string) $valor)) {
                            $cambios[$columna] = Crypt::encryptString((string) $valor);
                        }
                    }

                    if ($cambios !== []) {
                        DB::table('historia_clinica')->where('id', $fila->id)->update($cambios);
                    }
                }
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('historia_clinica')->chunkById(200, function ($filas) {
                foreach ($filas as $fila) {
                    $cambios = [];

                    foreach ($this->columnas as $columna) {
                        $valor = $fila->$columna;

                        // Solo descifra lo que tenga forma de payload cifrado.
                        // Si la clave no sirve, Crypt lanza la excepción y la
                        // transacción evita dejar datos a medio convertir.
                        if ($valor !== null && $this->esCifrado((string) $valor)) {
                            $cambios[$columna] = Crypt::decryptString((string) $valor);
                        }
                    }

                    if ($cambios !== []) {
                        DB::table('historia_clinica')->where('id', $fila->id)->update($cambios);
                    }
                }
            });
        });
    }

    /**
     * Reconoce el formato que escribe el cast 'encrypted' de Laravel:
     * base64(json con iv, value y mac). No depende de poder descifrarlo,
     * para no cifrar dos veces si la APP_KEY cambió sin APP_PREVIOUS_KEYS.
     */
    private function esCifrado(?string $valor): bool
    {
        if ($valor === null || $valor === '') {
            return false;
        }

        $json = base64_decode($valor, true);

        if ($json === false) {
            return false;
        }

        $payload = json_decode($json, true);

        if (! is_array($payload)) {
            return false;
        }

        foreach (['iv', 'value', 'mac'] as $clave) {
            if (! isset($payload[$clave]) || ! is_string($payload[$clave])) {
                return false;
            }
        }

        // Laravel 12 añade la clave 'tag' (cadena vacía con AES-256-CBC).
        if (isset($payload['tag']) && ! is_string($payload['tag'])) {
            return false;
        }

        $iv = base64_decode($payload['iv'], true);
        $cifrado = base64_decode($payload['value'], true);

        return $iv !== false
            && strlen($iv) === 16                    // IV de 16 bytes (AES-256-CBC)
            && $cifrado !== false
            && strlen($cifrado) > 0
            && strlen($cifrado) % 16 === 0           // bloques completos
            // hash_hmac('sha256', ...) devuelve 64 caracteres hexadecimales.
            && strlen($payload['mac']) === 64
            && ctype_xdigit($payload['mac']);
    }
};
