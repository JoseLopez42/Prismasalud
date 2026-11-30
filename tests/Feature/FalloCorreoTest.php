<?php

namespace Tests\Feature;

use App\Mail\CodigoRecuperacionMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

class FalloCorreoTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    public function test_fallo_de_correo_registra_log_y_no_rompe_la_pantalla(): void
    {
        $usuario = $this->comoPaciente();
        $correo = $usuario->correo;

        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Mailbox not found: '.$correo));

        $respuesta = $this->post(route('recuperar.solicitar'), ['correo' => $correo]);

        $respuesta->assertRedirect(route('recuperar.verificar.form'));
        $respuesta->assertSessionHas('exito', 'Si el correo está registrado, te enviamos un código de recuperación.');

        Log::shouldHaveReceived('error')->once()->with('Fallo al enviar correo', Mockery::on(function (array $contexto) use ($correo): bool {
            return $contexto['tipo'] === CodigoRecuperacionMail::class
                && $contexto['excepcion'] === 'RuntimeException'
                && $contexto['error'] === 'Mailbox not found: [correo oculto]'
                && ! str_contains(json_encode($contexto), $correo);
        }));
    }
}
