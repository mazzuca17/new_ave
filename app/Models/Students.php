<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Students extends Model
{
    use HasFactory;
    use \App\Models\Concerns\VigenciaPerfil;
    use \App\Models\Concerns\DatosPersonales;
    protected $table =  'students';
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
        'anio_ingreso',
        'promedio',
        'beca',
        'nombre_tutor',
        'telefono_tutor',
        'alergias',
        'seguro_medico',
        'contacto_emergencia',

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

    public function inscripciones()
    {
        return $this->hasMany(AcademicYearCourseStudent::class, 'student_id')
            ->whereExists(function ($consulta) {
                $consulta->selectRaw('1')->from('students as perfil')
                    ->join('academic_year_courses as pareja', 'pareja.id', '=', 'student_enrollments.academic_year_course_id')
                    ->join('cursos as curso', 'curso.id', '=', 'pareja.course_id')
                    ->join('academic_years as ciclo', 'ciclo.id', '=', 'pareja.academic_year_id')
                    ->whereColumn('perfil.id', 'student_enrollments.student_id')
                    ->whereColumn('perfil.school_id', 'curso.school_id')->whereColumn('perfil.school_id', 'ciclo.school_id');
            });
    }

    public function curso()
    {
        return $this->belongsTo(Cursos::class, 'curso_id');
    }

    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }
}
