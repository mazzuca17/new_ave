<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AcademicYearCourseMateria extends Model
{
    use HasFactory;
    protected $table = 'subject_academic_courses';

    protected $fillable = [
        'academic_year_course_id',
        'materia_id',
        'created_at',
        'updated_at'
    ];

    public function AcademicCourse()
    {
        return $this->belongsTo(AcademicYearCourses::class, 'academic_year_course_id');
    }

    public function Subject()
    {
        return $this->belongsTo(Materias::class, 'materia_id');
    }
}
