<?php

namespace Tests\Feature;

use App\Models\Admin\Beneficiario;
use App\Models\Licencia;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

/**
 * REC-01 (paso 3): cada inicio de sesión deja la IPS correcta en $_SESSION
 * y el middleware de licencia la refresca en cada petición.
 */
class Rec01SesionEmpresaTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];

        parent::tearDown();
    }

    public function test_login_de_medico_guarda_la_empresa_de_medico(): void
    {
        $medico = $this->comoMedico();
        $_SESSION = [];

        $this->post(route('login.post'), $this->datosLogin($medico->cedula))
            ->assertRedirect(route('medico.inicio'));

        $this->assertSame($medico->empresa_id, (int) $_SESSION['empresa_id']);
    }

    public function test_login_de_administrador_guarda_la_empresa_de_su_licencia(): void
    {
        $administrador = $this->comoAdministrador();
        $_SESSION = [];

        $this->post(route('login.post'), $this->datosLogin($administrador->cedula))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertSame($this->empresaSesion->id, (int) $_SESSION['empresa_id']);
    }

    public function test_login_de_paciente_guarda_la_empresa_de_usuarios(): void
    {
        $paciente = $this->comoPaciente();
        $_SESSION = [];

        $this->post(route('login.post'), $this->datosLogin($paciente->cedula))
            ->assertRedirect(route('usuario.inicio'));

        $this->assertSame($paciente->fresh()->empresa_id, (int) $_SESSION['empresa_id']);
    }

    public function test_login_de_farmaceuta_guarda_la_empresa_de_usuarios(): void
    {
        $farmaceuta = $this->comoFarmaceuta();
        $_SESSION = [];

        $this->post(route('login.post'), $this->datosLogin($farmaceuta->cedula))
            ->assertRedirect(route('farmacia.inicio'));

        $this->assertSame($farmaceuta->fresh()->empresa_id, (int) $_SESSION['empresa_id']);
    }

    public function test_primer_ingreso_guarda_la_empresa_del_paciente(): void
    {
        $paciente = $this->comoPaciente();
        $empresaId = (int) $paciente->empresa_id;

        $paciente->debe_crear_contrasena = true;
        $paciente->save();

        Beneficiario::forceCreate([
            'cc_afiliado' => $paciente->cedula,
            'tipo_persona' => 'cotizante',
            'nombres' => 'Paciente',
            'apellidos' => 'Prueba',
            'telefono' => '3001112233',
            'direccion' => 'Calle Ficticia 1',
            'correo' => $paciente->correo,
            'fecha_nacimiento' => '1990-01-01',
        ]);

        $this->session([
            'primer_ingreso_cedula' => $paciente->cedula,
            'primer_ingreso_paso' => 4,
            'primer_ingreso_correo' => $paciente->correo,
        ]);

        $this->post(route('primer_ingreso.contrasena'), [
            'contrasena' => 'Clave123!',
            'contrasena_confirmation' => 'Clave123!',
        ])->assertRedirect(route('usuario.inicio'));

        $this->assertSame($empresaId, (int) $_SESSION['empresa_id']);
    }

    public function test_compra_guarda_la_empresa_de_la_licencia_nueva(): void
    {
        $this->seed(PlanSeeder::class);
        $datos = $this->datosCompra();

        $this->post(route('comprar.procesar', ['plan' => 'gratis']), $datos)
            ->assertRedirect(route('admin.pago_aceptado'));

        $licencia = Licencia::where('usuario_cedula', $datos['cedula'])->firstOrFail();

        $this->assertSame($licencia->empresa_id, (int) $_SESSION['empresa_id']);
    }

    public function test_login_superadmin_limpia_las_claves_de_rol_y_la_empresa(): void
    {
        $superadmin = User::forceCreate([
            'id' => 970001,
            'name' => 'Super Admin REC-01',
            'email' => 'superadmin.rec01@test.test',
            'password' => bcrypt('clave-prueba'),
            'rol' => 'superadmin',
        ]);

        $_SESSION = [
            'usuario_cedula' => 123456,
            'medico_cedula' => 765432,
            'tipo_usuario_id' => 1,
            'empresa_id' => 999999,
            'sa_login' => [
                'id' => $superadmin->id,
                'nombre' => $superadmin->name,
                'email' => $superadmin->email,
                'hash' => Hash::make('123456'),
                'expira' => time() + 600,
                'intentos' => 0,
            ],
        ];

        $this->post(route('superadmin.login.codigo.verificar'), ['codigo' => '123456'])
            ->assertRedirect(route('superadmin.dashboard'));

        $this->assertSame($superadmin->id, $_SESSION['superadmin_id']);

        foreach (['usuario_cedula', 'medico_cedula', 'tipo_usuario_id', 'empresa_id'] as $clave) {
            $this->assertArrayNotHasKey($clave, $_SESSION);
        }
    }

    public function test_verificar_licencia_refresca_la_empresa_en_cada_peticion(): void
    {
        // El administrador crea la IPS con licencia activa que usará el paciente.
        $this->comoAdministrador();
        $paciente = $this->comoPaciente();
        $empresaId = (int) $paciente->empresa_id;

        // Valor manipulado a mano: el middleware debe corregirlo desde la BD.
        $_SESSION['empresa_id'] = 987654;

        $this->get(route('usuario.inicio'));

        $this->assertSame($empresaId, (int) $_SESSION['empresa_id']);
    }

    /**
     * Credenciales del formulario de login (la sesión nativa la abre el controlador).
     */
    private function datosLogin(int $cedula): array
    {
        return [
            'cedula' => $cedula,
            'contrasena' => 'clave-prueba',
            'terminos' => 'on',
        ];
    }

    /**
     * Datos ficticios para una compra nueva sin sesión previa.
     */
    private function datosCompra(array $cambios = []): array
    {
        return array_merge([
            'nombre_ips' => 'IPS Prueba REC-01',
            'nit' => fake()->unique()->numerify('901######').'-7',
            'tipo_entidad' => 'IPS',
            'representante_legal' => 'Representante Ficticio',
            'correo_ips' => fake()->unique()->safeEmail(),
            'telefono_ips' => '6081234567',
            'departamento' => 'Tolima',
            'ciudad' => 'Ibagué',
            'direccion' => 'Calle Ficticia 42',
            'cedula' => (int) fake()->unique()->numerify('8########'),
            'telefono' => '3001234567',
            'nombres' => 'Comprador',
            'apellidos' => 'Prueba',
            'correo' => fake()->unique()->safeEmail(),
            'contrasena' => 'Clave@123',
            'contrasena_confirmation' => 'Clave@123',
            'metodo_pago' => 'tarjeta_credito',
        ], $cambios);
    }
}
