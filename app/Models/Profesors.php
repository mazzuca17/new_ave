<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Profesors extends Model
{
    use HasFactory;
    use \App\Models\Concerns\VigenciaPerfil;
    use \App\Models\Concerns\DatosPersonales;
    protected $table = 'profesors';
    protected $fillable = [
        'school_user_id',
        'user_id',
        'dni',
        'school_id',
        'fecha_nacimiento',
        'genero',
        'direccion',
        'telefono',
        'nacionalidad',
        'image_profile',
        'created_at',
        'updated_at'
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function membership()
    {
        return $this->belongsTo(SchoolUser::class, 'school_user_id');
    }

    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    // Relación con las materias que imparte (many-to-many)
    public function subjects()
    {
        return $this->belongsToMany(Materias::class, 'subject_teacher', 'teacher_id', 'subject_courses_id')
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('profesors')
                    ->whereColumn('profesors.id', 'subject_teacher.teacher_id')
                    ->whereColumn('profesors.school_id', 'materias.school_id');
            })
            ->wherePivotNull('finalizada_at')
            ->withTimestamps();
    }

    // Relación con los horarios asignados
    public function horarios()
    {
        return $this->hasManyThrough(MateriasHorarios::class, MateriasProf::class,
            'teacher_id', 'subject_course_id', 'id', 'subject_courses_id')
            ->whereNull('subject_teacher.finalizada_at')
            ->whereExists(function ($consulta) {
                $consulta->selectRaw('1')->from('materias')->join('profesors', 'profesors.school_id', '=', 'materias.school_id')
                    ->whereColumn('profesors.id', 'subject_teacher.teacher_id')
                    ->whereColumn('materias.id', 'subject_schedules.subject_course_id');
            });
    }

    // Relación con ciclos lectivos donde participó
    public function ciclosLectivos()
    {
        return (new \App\Models\Relaciones\CiclosDocente(AcademicYears::query(), $this,
            'subject_teacher', 'teacher_id', 'subject_courses_id', 'id', 'id'))
            ->wherePivotNull('finalizada_at')->distinct();
    }
}
