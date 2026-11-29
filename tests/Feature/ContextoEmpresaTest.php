<?php

namespace Tests\Feature;

use App\Models\Admin\Diagnostico;
use App\Models\Admin\Medico;
use App\Models\Empresa;
use App\Models\Usuario;
use App\Services\Empresa\ContextoEmpresa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

/**
 * REC-01 (pasos 1 y 2): reglas de decisión del contexto de empresa,
 * ámbito global 'empresa' y candados al crear/actualizar registros clínicos.
 */
class ContextoEmpresaTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    private Usuario $pacientePrueba;

    private Medico $medicoPrueba;

    private Empresa $empresaA;

    private Empresa $empresaB;

    private Diagnostico $diagnosticoA;

    private Diagnostico $diagnosticoB;

    protected function setUp(): void
    {
        parent::setUp();

        // Las tablas clínicas tienen FK a usuarios y medico: se crean reales.
        $this->pacientePrueba = $this->comoAdministrador(false);
        $this->medicoPrueba = $this->comoMedico();
        $this->empresaA = $this->crearEmpresa('A');
        $this->empresaB = $this->crearEmpresa('B');

        // Sin sesión de rol: la creación de fixtures no dispara el filtro.
        $_SESSION = [];
        $this->diagnosticoA = $this->crearDiagnostico($this->empresaA->id);
        $this->diagnosticoB = $this->crearDiagnostico($this->empresaB->id);
    }

    protected function tearDown(): void
    {
        // PHPUnit corre en consola: se deja ese estado para la siguiente prueba.
        $this->marcarConsola();
        $_SESSION = [];

        parent::tearDown();
    }

    /**
     * (a) Rol 1-4 con empresa: se filtra por esa IPS aunque estemos en consola.
     */
    #[DataProvider('rolesConEmpresa')]
    public function test_regla_a_el_rol_filtra_por_su_empresa_aunque_este_en_consola(int $rol): void
    {
        $_SESSION = ['tipo_usuario_id' => $rol, 'empresa_id' => $this->empresaA->id];

        $this->assertSame(ContextoEmpresa::MODO_EMPRESA, ContextoEmpresa::modo());
        $this->assertSame($this->empresaA->id, ContextoEmpresa::empresaIdFiltro());
        $this->assertFalse(ContextoEmpresa::debeForzarVacio());
        $this->assertSame(1, Diagnostico::count());
        $this->assertSame($this->diagnosticoA->id, Diagnostico::firstOrFail()->id);
    }

    public static function rolesConEmpresa(): array
    {
        return [[1], [2], [3], [4]];
    }

    /**
     * (a) Rol sin empresa: 1 = 0 también en consola (fail-closed).
     */
    public function test_regla_a_rol_sin_empresa_fuerza_vacio_en_consola(): void
    {
        $_SESSION = ['tipo_usuario_id' => 1];

        $this->assertSame(ContextoEmpresa::MODO_SIN_EMPRESA, ContextoEmpresa::modo());
        $this->assertTrue(ContextoEmpresa::debeForzarVacio());
        $this->assertNull(ContextoEmpresa::empresaIdFiltro());
        $this->assertSame(0, Diagnostico::count());
        $this->assertSame(2, Diagnostico::withoutGlobalScope('empresa')->count());
    }

    /**
     * (b) Superadmin en petición web: ve las dos IPS, sin filtro.
     */
    public function test_regla_b_superadmin_en_web_no_filtra(): void
    {
        $this->simularPeticionWeb();
        $_SESSION = ['superadmin_id' => 123];

        $this->assertFalse(app()->runningInConsole());
        $this->assertSame(ContextoEmpresa::MODO_SUPERADMIN, ContextoEmpresa::modo());
        $this->assertNull(ContextoEmpresa::empresaIdFiltro());
        $this->assertFalse(ContextoEmpresa::debeForzarVacio());
        $this->assertSame(2, Diagnostico::count());
    }

    /**
     * (c) Sin sesión de rol en consola: migraciones y comandos sin filtro.
     */
    public function test_regla_c_sin_rol_en_consola_no_filtra(): void
    {
        $_SESSION = [];

        $this->assertTrue(app()->runningInConsole());
        $this->assertSame(ContextoEmpresa::MODO_CONSOLA, ContextoEmpresa::modo());
        $this->assertSame(2, Diagnostico::count());
    }

    /**
     * (d) Sin sesión de rol en petición web: 1 = 0 (fail-closed).
     */
    public function test_regla_d_sin_rol_en_web_fuerza_vacio(): void
    {
        $this->simularPeticionWeb();
        $_SESSION = [];

        $this->assertSame(ContextoEmpresa::MODO_ANONIMO, ContextoEmpresa::modo());
        $this->assertTrue(ContextoEmpresa::debeForzarVacio());
        $this->assertSame(0, Diagnostico::count());
        $this->assertSame(2, Diagnostico::withoutGlobalScope('empresa')->count());
    }

    /**
     * Al crear, un empresa_id distinto al de la sesión se ignora.
     */
    public function test_creating_ignora_empresa_id_distinto_al_de_la_sesion(): void
    {
        $_SESSION = ['tipo_usuario_id' => 3, 'empresa_id' => $this->empresaA->id];

        $this->assertNotContains('empresa_id', (new Diagnostico)->getFillable());

        $diagnostico = $this->nuevoDiagnostico('Intento de escribir en otra IPS');
        $diagnostico->empresa_id = $this->empresaB->id;
        $diagnostico->save();

        $this->assertSame($this->empresaA->id, (int) $diagnostico->empresa_id);
        $this->assertSame(
            $this->empresaA->id,
            (int) Diagnostico::withoutGlobalScope('empresa')->findOrFail($diagnostico->id)->empresa_id
        );
        $this->assertSame(3, Diagnostico::withoutGlobalScope('empresa')->count());
    }

    /**
     * Al crear con rol pero sin empresa en la sesión, se falla cerrado.
     */
    public function test_creating_con_rol_sin_empresa_falla_cerrado(): void
    {
        $_SESSION = ['tipo_usuario_id' => 1];

        $diagnostico = $this->nuevoDiagnostico('No debe grabarse');

        try {
            $diagnostico->save();
            $this->fail('Se esperaba RuntimeException al crear sin empresa en la sesión.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('sin empresa', $error->getMessage());
            $this->assertSame(2, Diagnostico::withoutGlobalScope('empresa')->count());
        }
    }

    /**
     * Al actualizar, se prohíbe mover un registro clínico a otra IPS.
     */
    public function test_updating_no_deja_cambiar_la_empresa_del_registro(): void
    {
        $_SESSION = ['tipo_usuario_id' => 3, 'empresa_id' => $this->empresaA->id];

        $diagnostico = Diagnostico::findOrFail($this->diagnosticoA->id);

        // Sí se permite cambiar otros campos del registro de la propia IPS.
        $diagnostico->descripcion = 'Actualización permitida';
        $diagnostico->save();
        $this->assertSame('Actualización permitida', Diagnostico::findOrFail($diagnostico->id)->descripcion);

        $diagnostico->empresa_id = $this->empresaB->id;

        try {
            $diagnostico->save();
            $this->fail('Se esperaba RuntimeException al cambiar empresa_id.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('cambiar la empresa', $error->getMessage());
            $this->assertSame(
                $this->empresaA->id,
                (int) Diagnostico::withoutGlobalScope('empresa')->findOrFail($diagnostico->id)->empresa_id
            );
        }
    }

    /**
     * Crea una IPS ficticia con los campos que exige la tabla empresas.
     */
    private function crearEmpresa(string $sufijo): Empresa
    {
        return Empresa::forceCreate([
            'nit' => '900111111-' . random_int(100, 999),
            'nombre' => 'IPS Contexto ' . $sufijo,
            'tipo_entidad' => 'IPS',
            'representante_legal' => 'Representante Prueba',
            'correo' => 'contexto-' . strtolower($sufijo) . '@example.test',
            'telefono' => '6000000000',
            'departamento' => 'Antioquia',
            'ciudad' => 'Medellín',
            'direccion' => 'Calle Ficticia 123',
            'plan' => 'gratis',
            'estado' => 'activa',
        ]);
    }

    /**
     * Prepara un diagnóstico con las FK reales creadas en setUp.
     */
    private function crearDiagnostico(int $empresaId): Diagnostico
    {
        $diagnostico = $this->nuevoDiagnostico('Diagnóstico de prueba REC-01');
        $diagnostico->empresa_id = $empresaId;
        $diagnostico->save();

        return $diagnostico;
    }

    private function nuevoDiagnostico(string $descripcion): Diagnostico
    {
        return new Diagnostico([
            'cedula_paciente' => $this->pacientePrueba->cedula,
            'cedula_medico' => $this->medicoPrueba->cedula,
            'descripcion' => $descripcion,
            'fecha' => now()->toDateString(),
        ]);
    }

    /**
     * runningInConsole() se calcula una sola vez en la app: se cambia por
     * reflexión para probar las reglas de petición web dentro de PHPUnit.
     */
    private function simularPeticionWeb(): void
    {
        (new ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), false);
    }

    private function marcarConsola(): void
    {
        (new ReflectionProperty(app(), 'isRunningInConsole'))->setValue(app(), true);
    }
}
