<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cursos extends Model
{
    use HasFactory;

    protected $table    = 'cursos';
    protected $fillable = [
        'school_id',
        'name',
        'level',
        'orientation',
        'created_at',
        'updated_at'
    ];

    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    public function scopeConsistentes($consulta)
    {
        return $consulta->where(function ($consulta) {
            $consulta->whereNull('orientation')->orWhereHas('OrientationCourses', function ($orientacion) {
                $orientacion->whereColumn('orientacion_cursos.school_id', 'cursos.school_id');
            });
        });
    }

    public function OrientationCourses()
    {
        return $this->belongsTo(OrientacionCursos::class, 'orientation');
    }

    public function materias()
    {
        return $this->hasMany(Materias::class, 'curso_id')->consistentes();
    }

    public function eventos()
    {
        return $this->hasMany(Eventos::class, 'curso_id')->consistentes();
    }


    public function academicYearCourses()
    {
        return $this->hasMany(AcademicYearCourses::class, 'course_id');
    }

    public function students()
    {
        return $this->hasManyThrough(AcademicYearCourseStudent::class, AcademicYearCourses::class,
            'course_id', 'academic_year_course_id')->whereExists(function ($consulta) {
                $consulta->selectRaw('1')->from('students as perfil')
                    ->join('cursos as curso', 'curso.school_id', '=', 'perfil.school_id')
                    ->join('academic_years as ciclo', 'ciclo.school_id', '=', 'perfil.school_id')
                    ->whereColumn('perfil.id', 'student_enrollments.student_id')
                    ->whereColumn('curso.id', 'academic_year_courses.course_id')
                    ->whereColumn('ciclo.id', 'academic_year_courses.academic_year_id');
            });
    }

    public function studentsInCurrentYear()
    {
        return (new \App\Models\Relaciones\AlumnosCurso(Students::query(), $this,
            'academic_year_courses', 'course_id', 'id', 'id', 'id'))->distinct();
    }
}