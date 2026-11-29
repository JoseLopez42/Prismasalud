<?php

namespace Tests\Feature;

use App\Models\Admin\HistoriaClinica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IniciaSesionNativa;
use Tests\TestCase;

/**
 * REC-10: el texto clínico se guarda cifrado y se lee en texto plano.
 *
 * Las pruebas corren contra prisma_test (phpunit.xml) con RefreshDatabase.
 * Los fixtures se crean con DB::table a propósito: así la tabla arranca
 * con texto plano, como antes de ejecutar la migración de datos.
 */
class Rec10CifradoHistoriaClinicaTest extends TestCase
{
    use IniciaSesionNativa, RefreshDatabase;

    /** Un texto distinto por cada columna que se cifra. */
    private array $textos = [
        'motivo_consulta' => 'Cefalea intensa de dos días de evolución.',
        'antecedentes' => 'Alergia a penicilina declarada por el paciente.',
        'examen_fisico' => 'TA 120/80 mmHg, FC 78 lpm, T° 36.7 °C.',
        'observaciones' => 'Manejo sintomático y control en cinco días.',
    ];

    private int $historiaId;

    protected function setUp(): void
    {
        parent::setUp();

        // El helper de sesión crea empresa, licencia, médico y paciente:
        // con eso se cumplen las llaves foráneas de historia_clinica.
        $this->comoAdministrador();
        $medico = $this->comoMedico();
        $paciente = $this->comoPaciente();

        // Sin rol en sesión la app queda en modo consola: sin global scope,
        // igual que cuando corre la migración desde artisan.
        $_SESSION = [];

        $ahora = now();

        // Inserción directa: ni el cast ni el filtro por empresa se aplican.
        $this->historiaId = (int) DB::table('historia_clinica')->insertGetId([
            'empresa_id' => $this->empresaSesion->id,
            'cedula_paciente' => $paciente->cedula,
            'cedula_medico' => $medico->cedula,
            'id_cita' => null,
            'fecha' => $ahora->toDateString(),
            'motivo_consulta' => $this->textos['motivo_consulta'],
            'antecedentes' => $this->textos['antecedentes'],
            'examen_fisico' => $this->textos['examen_fisico'],
            'observaciones' => $this->textos['observaciones'],
            'activo' => 1,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    public function test_la_migracion_guarda_los_cuatro_campos_cifrados_en_la_base(): void
    {
        // Antes de migrar, la BD tiene el texto plano.
        $this->assertSame($this->textos, $this->valoresEnBase());

        $this->migracion()->up();

        foreach ($this->valoresEnBase() as $columna => $guardado) {
            $this->assertNotSame($this->textos[$columna], $guardado);
            $this->assertStringStartsWith('eyJpdiI6', $guardado);
            $this->assertSame($this->textos[$columna], Crypt::decryptString($guardado));
        }
    }

    public function test_el_modelo_devuelve_el_texto_plano_y_al_guardar_vuelve_a_cifrar(): void
    {
        $this->migracion()->up();

        $historia = HistoriaClinica::findOrFail($this->historiaId);

        foreach ($this->textos as $columna => $texto) {
            $this->assertSame($texto, $historia->$columna);
        }

        // El cast también cifra en la escritura: la BD nunca ve el texto nuevo.
        $historia->observaciones = 'Plan actualizado tras la prueba.';
        $historia->save();

        $this->assertSame(
            'Plan actualizado tras la prueba.',
            HistoriaClinica::findOrFail($this->historiaId)->observaciones
        );
        $this->assertNotSame('Plan actualizado tras la prueba.', $this->valoresEnBase()['observaciones']);
        $this->assertSame(
            'Plan actualizado tras la prueba.',
            Crypt::decryptString($this->valoresEnBase()['observaciones'])
        );
    }

    public function test_la_migracion_no_cifra_dos_veces_al_ejecutarla_otra_vez(): void
    {
        $migracion = $this->migracion();
        $migracion->up();

        $primeraLectura = $this->valoresEnBase();
        $auditoriasTrasPrimera = DB::table('auditoria_clinica')->count();

        // Segunda ejecución: no debe tocar ningún valor ni generar auditoría.
        $migracion->up();

        $this->assertSame($primeraLectura, $this->valoresEnBase());
        $this->assertSame($auditoriasTrasPrimera, DB::table('auditoria_clinica')->count());

        foreach ($this->textos as $columna => $texto) {
            $this->assertSame($texto, Crypt::decryptString($primeraLectura[$columna]));
        }
    }

    public function test_el_down_devuelve_los_valores_a_texto_plano(): void
    {
        $migracion = $this->migracion();
        $migracion->up();
        $migracion->down();

        $this->assertSame($this->textos, $this->valoresEnBase());
    }

    /** Instancia la migración anónima tal como la devuelve el archivo. */
    private function migracion(): object
    {
        return require database_path('migrations/2026_11_28_000003_rec10_cifrar_historia_clinica.php');
    }

    /** Los cuatro valores tal como están en la tabla (sin casts). */
    private function valoresEnBase(): array
    {
        $fila = DB::table('historia_clinica')->where('id', $this->historiaId)->firstOrFail();

        return [
            'motivo_consulta' => $fila->motivo_consulta,
            'antecedentes' => $fila->antecedentes,
            'examen_fisico' => $fila->examen_fisico,
            'observaciones' => $fila->observaciones,
        ];
    }
}
