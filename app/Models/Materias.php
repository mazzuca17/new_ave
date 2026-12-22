<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Materias extends Model
{
    use HasFactory;

    protected $table    = 'materias';
    protected $fillable = [
        'school_id',
        'curso_id',
        'code_materia',
        'nombre',
        'created_at',
        'updated_at'
    ];

    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    public function scopeConsistentes($consulta)
    {
        return $consulta->whereHas('cursos', function ($curso) {
            $curso->consistentes()->whereColumn('cursos.school_id', 'materias.school_id');
        });
    }

    public function cursos()
    {
        return $this->belongsTo(Cursos::class, 'curso_id', 'id');
    }

    public function materiasprofesores()
    {
        return $this->hasMany(MateriasProf::class, 'subject_courses_id')->whereNull('finalizada_at')
            ->whereExists(function ($consulta) {
                $consulta->selectRaw('1')->from('materias as asignada')
                    ->join('profesors as docente', 'docente.school_id', '=', 'asignada.school_id')
                    ->whereColumn('asignada.id', 'subject_teacher.subject_courses_id')
                    ->whereColumn('docente.id', 'subject_teacher.teacher_id');
            });
    }


    public function horarios()
    {
        return $this->hasMany(MateriasHorarios::class, 'subject_course_id', 'id');
    }

    public function forums()
    {
        return $this->hasMany(Forum::class, 'materia_id')->orderByDesc('updated_at');
    }

    public static function calculateHours($start_time, $end_time)
    {
        $start = Carbon::parse($start_time);
        $end = Carbon::parse($end_time);
        return $end->diffInMinutes($start) / 60;
    }
}
