<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InvimaMedicamentoService
{
    public const LIMITE = 300;

    private const API_URL = 'https://www.datos.gov.co/resource/i7cb-raxc.json';

    private const FILAS_API = 2000;

    private const HORAS_CACHE = 12;

    private const MENSAJE_ERROR = 'No se pudo consultar el catálogo de medicamentos. Intente nuevamente más tarde.';

    public function buscar(string $buscar = ''): array
    {
        // Una sola normalización para la consulta y la clave: mayúsculas y sin tildes, como espera la API.
        $termino = Str::upper(Str::ascii(trim($buscar)));
        $clave = 'invima:'.md5($termino);

        try {
            return Cache::remember($clave, now()->addHours(self::HORAS_CACHE), function () use ($termino): array {
                $url = self::API_URL.'?'.http_build_query([
                    '$select' => 'principioactivo, formafarmaceutica, cantidad, unidadmedida, '
                               .'max(descripcionatc) as descripcionatc, '
                               ."min(expedientecum || '-' || consecutivocum) as codigo, "
                               .'count(*) as registros',
                    '$where' => $this->condicion($termino),
                    '$group' => 'principioactivo, formafarmaceutica, cantidad, unidadmedida',
                    '$order' => 'count(*) DESC',
                    '$limit' => self::FILAS_API,
                ], '', '&', PHP_QUERY_RFC3986);

                $respuesta = Http::timeout(8)
                    ->connectTimeout(3)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'PrismaSalud-PHP-Client/1.0',
                    ])
                    ->withOptions(['max_redirects' => 3])
                    ->retry(2, 200, fn (\Throwable $e) => $e instanceof ConnectionException)
                    ->throw()
                    ->get($url);

                return $this->procesarRespuesta($respuesta->json() ?? []);
            });
        } catch (RequestException $e) {
            $codigo = $e->response->status();
        } catch (ConnectionException $e) {
            $codigo = 0;
        }

        Log::warning('Fallo al consultar el catálogo INVIMA', [
            'codigo' => $codigo,
            'termino' => $termino,
        ]);

        return ['medicamentos' => [], 'error' => self::MENSAJE_ERROR];
    }

    private function procesarRespuesta(array $datos): array
    {
        $grupos = [];

        foreach ($datos as $med) {
            if (! is_array($med)) {
                continue;
            }

            $nombre = $med['principioactivo'] ?? 'N/A';

            $grupos[$nombre][] = [
                'codigo' => $med['codigo'] ?? '',
                'nombre' => $nombre,
                'presentacion' => trim(($med['formafarmaceutica'] ?? '').' '.($med['cantidad'] ?? '').' '.($med['unidadmedida'] ?? '')),
                'descripcion' => $med['descripcionatc'] ?? '',
            ];
        }

        $grupos = array_slice($grupos, 0, self::LIMITE);

        $medicamentos = [];
        $codigosVistos = [];

        foreach ($grupos as $presentaciones) {
            foreach ($presentaciones as $fila) {
                $fila = $this->normalizar($fila);

                if (isset($codigosVistos[$fila['codigo']])) {
                    continue;
                }

                $codigosVistos[$fila['codigo']] = true;
                $medicamentos[] = $fila;
            }
        }

        return ['medicamentos' => $medicamentos, 'error' => null];
    }

    private function normalizar(array $fila): array
    {
        return [
            'codigo' => mb_substr(trim((string) $fila['codigo']), 0, 50),
            'nombre' => mb_substr(trim((string) $fila['nombre']), 0, 150),
            'presentacion' => mb_substr(trim((string) $fila['presentacion']), 0, 100),
            'descripcion' => trim((string) $fila['descripcion']),
        ];
    }

    private function condicion(string $buscar): string
    {
        $where = "estadocum = 'Activo'";

        if ($buscar !== '') {
            // El término ya llegó normalizado desde buscar().
            $texto = str_replace("'", "''", $buscar);
            $where .= " AND (upper(principioactivo) like '%{$texto}%' OR upper(producto) like '%{$texto}%')";
        }

        return $where;
    }
}
