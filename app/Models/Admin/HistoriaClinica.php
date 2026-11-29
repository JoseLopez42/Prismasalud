<?php

namespace App\Models\Admin;

use App\Models\Concerns\FiltraPorEmpresa;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

class HistoriaClinica extends Model
{
    use FiltraPorEmpresa;

    protected $table = 'historia_clinica';

    protected $fillable = [
        'cedula_paciente', 'cedula_medico', 'id_cita', 'fecha',
        'motivo_consulta', 'antecedentes', 'examen_fisico', 'observaciones',
        'activo',
    ];

    protected $casts = [
        'fecha' => 'date',
        'activo' => 'boolean',
        // REC-10: el texto clínico se guarda cifrado (mismo formato que Crypt::encryptString)
        // y el modelo lo devuelve en texto plano al leerlo.
        'motivo_consulta' => 'encrypted',
        'antecedentes' => 'encrypted',
        'examen_fisico' => 'encrypted',
        'observaciones' => 'encrypted',
    ];

    // Paciente (usuario) al que pertenece la historia
    public function paciente()
    {
        return $this->belongsTo(Usuario::class, 'cedula_paciente', 'cedula');
    }

    // Médico que elaboró la historia
    public function medico()
    {
        return $this->belongsTo(Medico::class, 'cedula_medico', 'cedula');
    }

    // Cita que originó la atención
    public function cita()
    {
        return $this->belongsTo(CitaMedica::class, 'id_cita');
    }

    // Diagnósticos asociados a esta historia
    public function diagnosticos()
    {
        return $this->hasMany(Diagnostico::class, 'id_historia_clinica');
    }

    // Enfermedades asociadas a esta historia
    public function enfermedades()
    {
        return $this->hasMany(Enfermedad::class, 'id_historia_clinica');
    }
}
