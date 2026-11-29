<?php

namespace Tests\Feature;

use App\Models\Admin\Beneficiario;
use App\Models\Admin\CitaMedica;
use App\Models\Admin\Consultorio;
use App\Models\Admin\Eps;
use App\Models\Admin\Especialidad;
use App\Models\Admin\EstadoCita;
use App\Models\Admin\HistoriaClinica;
use App\Models\Admin\Medico;
use App\Models\Admin\Procedimiento;
use App\Models\Admin\TipoAfiliacion;
use App\Models\Admin\TipoCita;
use App\Models\Admin\TipoProcedimiento;
use App\Models\Empresa;
use App\Models\Licencia;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

/**
 * REC-01 (paso 4): aislamiento de IPS en listados, búsquedas, validaciones
 * "exists" y creación de usuarios desde el panel de afiliaciones.
 *
 * Se siembran dos IPS (A y B). La sesión de A se restaura al final de setUp
 * para que cada prueba empiece con un administrador de A autenticado.
 */
class AislamientoEmpresaTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    private Usuario $adminA;

    private Usuario $adminB;

    private Usuario $pacienteA;

    private Usuario $pacienteB;

    private Medico $medicoA;

    private Medico $medicoB;

    private Empresa $empresaA;

    private Empresa $empresaB;

    private CitaMedica $citaA;

    private CitaMedica $citaB;

    private HistoriaClinica $historiaA;

    private HistoriaClinica $historiaB;

    private Procedimiento $procedimientoA;

    private Procedimiento $procedimientoB;

    private int $consultorioId;

    private int $tipoCitaId;

    private int $estadoCitaId;

    private int $tipoProcedimientoId;

    protected function setUp(): void
    {
        parent::setUp();

        // A: el helper de sesión crea la IPS, la licencia activa y al admin.
        $this->adminA = $this->comoAdministrador();
        $this->empresaA = $this->empresaSesion;
        $this->medicoA = $this->comoMedico();

        // Sin rol en sesión los modelos clínicos no aplican filtros al crear
        // los fixtures de la otra IPS (modo consola de ContextoEmpresa).
        $_SESSION = [];

        $this->empresaB = $this->crearEmpresa('B');
        $this->adminB = $this->crearUsuarioDePrueba('Admin', 'B', 1, null);
        $this->crearLicencia($this->empresaB, $this->adminB);

        $this->pacienteA = $this->crearUsuarioDePrueba('Paciente', 'A', 2, $this->empresaA->id);
        $this->pacienteB = $this->crearUsuarioDePrueba('Paciente', 'B', 2, $this->empresaB->id);

        $especialidad = Especialidad::create([
            'nombre' => 'Especialidad Aislamiento '.fake()->unique()->numberBetween(1, 999999),
            'descripcion' => 'Especialidad ficticia para las pruebas REC-01.',
            'activo' => true,
        ]);

        $this->medicoB = $this->crearMedico($this->empresaB->id, $especialidad->id);

        // Un cotizante real de A para poder registrar afiliaciones nuevas.
        Beneficiario::forceCreate([
            'cc_afiliado' => $this->pacienteA->cedula,
            'tipo_persona' => 'cotizante',
            'cc_cotizante' => null,
            'id_parentesco' => null,
            'nit_eps' => null,
            'nombres' => $this->pacienteA->nombres,
            'apellidos' => $this->pacienteA->apellidos,
            'telefono' => '3001112233',
            'direccion' => 'Calle Ficticia 1',
            'correo' => $this->pacienteA->correo,
            'fecha_nacimiento' => '1990-01-01',
        ]);

        // Catálogos compartidos, necesarios para las FK de la tabla cita.
        $this->consultorioId = Consultorio::create([
            'nombre' => 'Consultorio Aislamiento '.fake()->unique()->numberBetween(1, 999999),
            'activo' => true,
        ])->id;
        $this->tipoCitaId = TipoCita::create([
            'nombre' => 'Tipo Cita Aislamiento '.fake()->unique()->numberBetween(1, 999999),
            'activo' => true,
        ])->id;
        // "Pendiente" ya viene sembrado en la migración de catálogos base.
        $this->estadoCitaId = (int) EstadoCita::where('nombre', 'Pendiente')->value('id');
        $this->tipoProcedimientoId = TipoProcedimiento::create([
            'nombre' => 'Tipo Procedimiento Aislamiento '.fake()->unique()->numberBetween(1, 999999),
            'activo' => true,
        ])->id;

        $this->citaA = $this->crearCita($this->pacienteA, $this->medicoA);
        $this->citaB = $this->crearCita($this->pacienteB, $this->medicoB);
        $this->historiaA = $this->crearHistoria($this->pacienteA, $this->medicoA, $this->citaA->id);
        $this->historiaB = $this->crearHistoria($this->pacienteB, $this->medicoB, $this->citaB->id);
        $this->procedimientoA = $this->crearProcedimiento($this->pacienteA, $this->medicoA, $this->citaA->id);
        $this->procedimientoB = $this->crearProcedimiento($this->pacienteB, $this->medicoB, $this->citaB->id);

        $this->iniciarSesionAdminA();
    }

    public function test_admin_de_a_no_ve_usuarios_ni_medicos_de_b(): void
    {
        $this->get(route('usuarios.index'))
            ->assertOk()
            ->assertViewHas('usuarios', function ($usuarios): bool {
                $cedulas = $usuarios->pluck('cedula')->map(fn ($cedula) => (int) $cedula)->all();

                return in_array($this->pacienteA->cedula, $cedulas, true)
                    && ! in_array($this->pacienteB->cedula, $cedulas, true)
                    && in_array($this->adminA->cedula, $cedulas, true)   // administrador por licencia A
                    && ! in_array($this->adminB->cedula, $cedulas, true); // administrador por licencia B
            });

        $this->get(route('medico.index'))
            ->assertOk()
            ->assertViewHas('medicos', function ($medicos): bool {
                $cedulas = $medicos->pluck('cedula')->map(fn ($cedula) => (int) $cedula)->all();

                return in_array($this->medicoA->cedula, $cedulas, true)
                    && ! in_array($this->medicoB->cedula, $cedulas, true);
            });
    }

    public function test_medico_de_a_no_ve_pacientes_de_b_en_las_busquedas(): void
    {
        $this->iniciarSesionMedicoA();

        // La cédula de B no resuelve paciente, aunque el registro exista en BD.
        $this->get(route('medico.historia.index', ['cedula' => $this->pacienteB->cedula]))
            ->assertOk()
            ->assertViewHas('paciente', fn ($paciente) => $paciente === null)
            ->assertViewHas('historias', fn ($historias) => $historias->isEmpty());

        $this->get(route('medico.procedimiento.index', ['cedula' => $this->pacienteB->cedula]))
            ->assertOk()
            ->assertViewHas('paciente', fn ($paciente) => $paciente === null)
            ->assertViewHas('procedimientos', fn ($procedimientos) => $procedimientos->isEmpty());

        // Con un paciente de A sí aparece solo su historia de A.
        $this->get(route('medico.historia.index', ['cedula' => $this->pacienteA->cedula]))
            ->assertOk()
            ->assertViewHas('paciente', fn ($paciente) => (int) $paciente->cedula === $this->pacienteA->cedula)
            ->assertViewHas('historias', function ($historias): bool {
                return $historias->count() === 1
                    && $historias->first()->id === $this->historiaA->id;
            });
    }

    public function test_acceder_por_id_a_registros_de_b_devuelve_404(): void
    {
        $this->get(route('cita.edit', $this->citaB->id))->assertNotFound();
        $this->get(route('procedimiento.edit', $this->procedimientoB->id))->assertNotFound();
        $this->get(route('usuarios.edit', $this->pacienteB->cedula))->assertNotFound();
        $this->get(route('medico.edit', $this->medicoB->cedula))->assertNotFound();

        $this->iniciarSesionMedicoA();

        // El global scope de HistoriaClinica también aplica a las rutas del médico.
        $this->put(route('medico.historia.update', $this->historiaB->id), [
            'fecha' => now()->toDateString(),
        ])->assertNotFound();
    }

    public function test_reglas_exists_rechazan_ids_y_cedulas_de_b(): void
    {
        $this->iniciarSesionMedicoA();

        $this->post(route('medico.historia.store'), [
            'cedula_paciente' => $this->pacienteA->cedula,
            'id_cita' => $this->citaB->id,
            'fecha' => now()->toDateString(),
        ])->assertSessionHasErrors('id_cita');

        $this->post(route('medico.diagnostico.store'), [
            'cedula_paciente' => $this->pacienteA->cedula,
            'id_historia_clinica' => $this->historiaB->id,
            'descripcion' => 'Diagnóstico de prueba',
            'fecha' => now()->toDateString(),
        ])->assertSessionHasErrors('id_historia_clinica');

        $this->post(route('medico.historia.store'), [
            'cedula_paciente' => $this->pacienteB->cedula,
            'fecha' => now()->toDateString(),
        ])->assertSessionHasErrors('cedula_paciente');
    }

    public function test_afiliacion_asigna_al_paciente_la_empresa_de_la_sesion(): void
    {
        $nit = '900999999-1';
        $this->crearEps($nit);
        $regimen = TipoAfiliacion::create(['nombre_regimen' => 'Contributivo']);
        $parentescoId = DB::table('parentescos')->where('nombre', 'Hijo(a)')->value('id_parentesco');

        $cedulaNueva = (int) fake()->unique()->numerify('8########');

        // Se envía un empresa_id falso de B: debe ignorarse.
        $this->post(route('afiliaciones.store'), [
            'empresa_id' => $this->empresaB->id,
            'fecha_afiliacion' => now()->toDateString(),
            'id_tipo_afiliacion' => $regimen->id_regimen,
            'cc_usuario' => $this->pacienteA->cedula,
            'origen_beneficiario' => 'nuevo',
            'nuevo_cc_cotizante' => $this->pacienteA->cedula,
            'nuevo_id_parentesco' => $parentescoId,
            'nuevo_cc_afiliado' => $cedulaNueva,
            'nuevo_nombres' => 'Nuevo',
            'nuevo_apellidos' => 'Paciente',
            'nuevo_telefono' => '3001234567',
            'nuevo_direccion' => 'Calle Ficticia 9',
            'nuevo_correo' => fake()->unique()->safeEmail(),
            'nuevo_fecha_nacimiento' => '1995-05-05',
        ])->assertRedirect(route('beneficiarios.creado'));

        $this->assertSame(
            $this->empresaA->id,
            (int) Usuario::findOrFail($cedulaNueva)->empresa_id
        );

        // El módulo de beneficiarios (cotizantes) hace lo mismo.
        $cedulaCotizante = (int) fake()->unique()->numerify('8########');

        $this->post(route('beneficiarios.store'), [
            'empresa_id' => $this->empresaB->id,
            'nit_eps' => $nit,
            'cc_afiliado' => $cedulaCotizante,
            'nombres' => 'Otro',
            'apellidos' => 'Cotizante',
            'telefono' => '3007654321',
            'direccion' => 'Calle Ficticia 10',
            'correo' => fake()->unique()->safeEmail(),
            'fecha_nacimiento' => '1992-02-02',
        ])->assertRedirect(route('beneficiarios.creado'));

        $this->assertSame(
            $this->empresaA->id,
            (int) Usuario::findOrFail($cedulaCotizante)->empresa_id
        );
    }

    // ---------- Ayudas ----------

    private function iniciarSesionAdminA(): void
    {
        $_SESSION = [
            'usuario_cedula' => $this->adminA->cedula,
            'usuario_nombres' => $this->adminA->nombres,
            'tipo_usuario_id' => 1,
            'empresa_id' => $this->empresaA->id,
        ];
    }

    private function iniciarSesionMedicoA(): void
    {
        $_SESSION = [
            'medico_cedula' => $this->medicoA->cedula,
            'medico_nombres' => $this->medicoA->nombres,
            'medico_apellidos' => $this->medicoA->apellidos,
            'medico_foto' => $this->medicoA->foto,
            'tipo_usuario_id' => 3,
            'empresa_id' => $this->empresaA->id,
        ];
    }

    private function crearEmpresa(string $sufijo): Empresa
    {
        return Empresa::forceCreate([
            'nit' => fake()->unique()->numerify('901######').'-7',
            'nombre' => 'IPS Aislamiento '.$sufijo,
            'tipo_entidad' => 'IPS',
            'representante_legal' => 'Representante Ficticio',
            'correo' => 'aislamiento-'.strtolower($sufijo).'@example.test',
            'telefono' => '6000000000',
            'departamento' => 'Antioquia',
            'ciudad' => 'Medellín',
            'direccion' => 'Calle Ficticia 123',
            'plan' => 'gratis',
            'estado' => 'activa',
        ]);
    }

    private function crearLicencia(Empresa $empresa, Usuario $administrador): Licencia
    {
        $inicio = now()->toDateString();
        $fin = now()->addDays(30)->toDateString();

        $licencia = Licencia::forceCreate([
            'empresa_id' => $empresa->id,
            'usuario_cedula' => $administrador->cedula,
            'nombre_ips' => $empresa->nombre,
            'nit' => $empresa->nit,
            'tipo_entidad' => 'IPS',
            'representante_legal' => 'Representante Ficticio',
            'correo_ips' => $empresa->correo,
            'telefono_ips' => '6000000000',
            'departamento' => 'Antioquia',
            'ciudad' => 'Medellín',
            'direccion' => 'Calle Ficticia 123',
            'plan' => 'gratis',
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'estado' => 'activa',
        ]);

        $administrador->licencia_id = $licencia->id;
        $administrador->save();
        $empresa->licencia_id = $licencia->id;
        $empresa->save();

        return $licencia;
    }

    private function crearUsuarioDePrueba(string $nombres, string $apellidos, int $rol, ?int $empresaId): Usuario
    {
        return Usuario::forceCreate([
            'cedula' => (int) fake()->unique()->numerify('8########'),
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'correo' => fake()->unique()->safeEmail(),
            'contrasena' => Hash::make('clave-prueba'),
            'tipo_usuario_id' => $rol,
            'empresa_id' => $empresaId,
            'debe_crear_contrasena' => false,
        ]);
    }

    private function crearMedico(int $empresaId, int $especialidadId): Medico
    {
        return Medico::forceCreate([
            'cedula' => (int) fake()->unique()->numerify('7########'),
            'nombres' => 'Medico',
            'apellidos' => 'Aislamiento',
            'correo' => fake()->unique()->safeEmail(),
            'contrasena' => Hash::make('clave-prueba'),
            'estado' => 'activo',
            'id_especialidad' => $especialidadId,
            'empresa_id' => $empresaId,
        ]);
    }

    private function crearCita(Usuario $paciente, Medico $medico): CitaMedica
    {
        $cita = new CitaMedica();
        $cita->cedula_usuario = $paciente->cedula;
        $cita->cedula_medico = $medico->cedula;
        $cita->id_consultorio = $this->consultorioId;
        $cita->id_tipo_cita = $this->tipoCitaId;
        $cita->id_estado_cita = $this->estadoCitaId;
        $cita->fecha = now()->toDateString();
        $cita->hora_inicio = '08:00';
        $cita->hora_fin = '09:00';
        $cita->motivo = 'Cita de prueba REC-01';
        $cita->activo = true;
        // Los fixtures se crean con la sesión vacía: el hook no fija empresa_id.
        $cita->empresa_id = $paciente->empresa_id;
        $cita->save();

        return $cita;
    }

    private function crearHistoria(Usuario $paciente, Medico $medico, int $idCita): HistoriaClinica
    {
        $historia = new HistoriaClinica();
        $historia->cedula_paciente = $paciente->cedula;
        $historia->cedula_medico = $medico->cedula;
        $historia->id_cita = $idCita;
        $historia->fecha = now()->toDateString();
        $historia->motivo_consulta = 'Motivo de prueba REC-01';
        $historia->activo = true;
        $historia->empresa_id = $paciente->empresa_id;
        $historia->save();

        return $historia;
    }

    private function crearProcedimiento(Usuario $paciente, Medico $medico, int $idCita): Procedimiento
    {
        $procedimiento = new Procedimiento();
        $procedimiento->cedula_paciente = $paciente->cedula;
        $procedimiento->cedula_medico = $medico->cedula;
        $procedimiento->id_cita = $idCita;
        $procedimiento->id_tipo_procedimiento = $this->tipoProcedimientoId;
        $procedimiento->fecha = now()->toDateString();
        $procedimiento->descripcion = 'Procedimiento de prueba REC-01';
        $procedimiento->activo = true;
        $procedimiento->empresa_id = $paciente->empresa_id;
        $procedimiento->save();

        return $procedimiento;
    }

    private function crearEps(string $nit): void
    {
        Eps::forceCreate([
            'nit_eps' => $nit,
            'nombre_eps' => 'EPS Prueba Aislamiento',
            'telefono_contacto' => '6000000001',
            'activo' => true,
        ]);
    }
}
