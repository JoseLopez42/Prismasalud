<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

class AsignarIdSolicitudTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    public function test_toda_respuesta_web_trae_id_de_solicitud_valido(): void
    {
        $respuesta = $this->get('/nosotros');

        $respuesta->assertOk();
        $respuesta->assertHeader('X-Request-Id');
        $this->assertTrue(Str::isUuid($respuesta->headers->get('X-Request-Id')));
    }

    public function test_respeta_un_id_de_solicitud_valido(): void
    {
        $uuid = Str::uuid()->toString();

        $respuesta = $this->withHeader('X-Request-Id', $uuid)->get('/nosotros');

        $respuesta->assertOk();
        $respuesta->assertHeader('X-Request-Id', $uuid);
    }

    public function test_reemplaza_un_id_de_solicitud_invalido(): void
    {
        $respuesta = $this->withHeader('X-Request-Id', 'no-es-uuid')->get('/nosotros');

        $respuesta->assertOk();
        $respuesta->assertHeader('X-Request-Id');
        $this->assertNotSame('no-es-uuid', $respuesta->headers->get('X-Request-Id'));
        $this->assertTrue(Str::isUuid($respuesta->headers->get('X-Request-Id')));
    }

    public function test_contexto_de_paciente_solo_incluye_rol_y_nunca_datos_personales(): void
    {
        $usuario = $this->comoPaciente();

        Log::spy();

        $this->get('/nosotros')->assertOk();

        Log::shouldHaveReceived('withContext')->once()->with(Mockery::on(function (array $contexto) use ($usuario): bool {
            $texto = json_encode($contexto);

            return array_keys($contexto) === ['id_solicitud', 'tipo_usuario_id', 'es_superadmin']
                && Str::isUuid($contexto['id_solicitud'])
                && $contexto['tipo_usuario_id'] === 2
                && $contexto['es_superadmin'] === false
                && ! str_contains($texto, (string) $usuario->cedula)
                && ! str_contains($texto, $usuario->nombres)
                && ! str_contains($texto, $usuario->correo);
        }));
    }
}
