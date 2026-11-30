<?php

namespace Tests\Feature;

use App\Services\InvimaMedicamentoService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvimaMedicamentoServiceTest extends TestCase
{
    private const MENSAJE_ERROR = 'No se pudo consultar el catálogo de medicamentos. Intente nuevamente más tarde.';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_busqueda_exitosa_devuelve_medicamentos_normalizados(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'principioactivo' => 'ACETAMINOFEN',
                    'formafarmaceutica' => 'TABLETA',
                    'cantidad' => '500',
                    'unidadmedida' => 'MG',
                    'descripcionatc' => 'ANALGESICO',
                    'codigo' => '123-1',
                    'registros' => 2,
                ],
            ]),
        ]);

        $resultado = (new InvimaMedicamentoService)->buscar('acetaminofen');

        $this->assertSame(null, $resultado['error']);
        $this->assertSame([
            [
                'codigo' => '123-1',
                'nombre' => 'ACETAMINOFEN',
                'presentacion' => 'TABLETA 500 MG',
                'descripcion' => 'ANALGESICO',
            ],
        ], $resultado['medicamentos']);
    }

    public function test_segunda_busqueda_igual_no_vuelve_a_llamar_la_api(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'principioactivo' => 'DOLEX',
                    'formafarmaceutica' => 'TABLETA',
                    'cantidad' => '500',
                    'unidadmedida' => 'MG',
                    'descripcionatc' => 'ANALGESICO',
                    'codigo' => '456-1',
                    'registros' => 1,
                ],
            ]),
        ]);

        $servicio = new InvimaMedicamentoService;

        $servicio->buscar('dolex');
        $servicio->buscar('dolex');

        Http::assertSentCount(1);
    }

    public function test_error_500_devuelve_mensaje_amigable_y_no_se_cachea(): void
    {
        Http::fake([
            '*' => Http::response([], 500),
        ]);

        $resultado = (new InvimaMedicamentoService)->buscar('losartan');

        $this->assertSame([], $resultado['medicamentos']);
        $this->assertSame(self::MENSAJE_ERROR, $resultado['error']);
        $this->assertFalse(Cache::has('invima:'.md5('LOSARTAN')));
    }

    public function test_timeout_devuelve_mensaje_amigable_y_no_se_cachea(): void
    {
        Http::fake([
            '*' => Http::failedConnection(),
        ]);

        $resultado = (new InvimaMedicamentoService)->buscar('dolex');

        $this->assertSame([], $resultado['medicamentos']);
        $this->assertSame(self::MENSAJE_ERROR, $resultado['error']);
        $this->assertFalse(Cache::has('invima:'.md5('DOLEX')));
    }

    public function test_termino_con_tilde_y_sin_tilde_comparten_consulta_y_clave_de_cache(): void
    {
        Http::fake([
            '*' => Http::response([
                [
                    'principioactivo' => 'ACETAMINOFEN',
                    'formafarmaceutica' => 'TABLETA',
                    'cantidad' => '500',
                    'unidadmedida' => 'MG',
                    'descripcionatc' => 'ANALGESICO',
                    'codigo' => '123-1',
                    'registros' => 2,
                ],
            ]),
        ]);

        $servicio = new InvimaMedicamentoService;
        $clave = 'invima:'.md5('ACETAMINOFEN');

        $primero = $servicio->buscar('ACETAMINOFÉN');

        $this->assertTrue(Cache::has($clave));
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'ACETAMINOFEN'));

        $segundo = $servicio->buscar('acetaminofen');

        $this->assertSame($primero, $segundo);
        Http::assertSentCount(1);

        Cache::forget($clave);

        $tercero = $servicio->buscar('acetaminofen');

        $this->assertSame($primero, $tercero);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'ACETAMINOFEN'));
    }

    public function test_busqueda_exitosa_sin_resultados_se_puede_cachear(): void
    {
        Http::fake([
            '*' => Http::response([]),
        ]);

        $servicio = new InvimaMedicamentoService;
        $clave = 'invima:'.md5('LOSARTAN');

        $primero = $servicio->buscar('LOSARTÁN');

        $this->assertSame(['medicamentos' => [], 'error' => null], $primero);
        $this->assertTrue(Cache::has($clave));
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'LOSARTAN'));

        $segundo = $servicio->buscar('LOSARTÁN');

        $this->assertSame($primero, $segundo);
        Http::assertSentCount(1);
    }
}
