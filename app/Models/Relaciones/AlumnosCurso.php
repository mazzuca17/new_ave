<?php

namespace App\Models\Relaciones;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AlumnosCurso extends BelongsToMany
{
    protected function aliasedPivotColumns()
    {
        return ['academic_year_courses.course_id as pivot_course_id'];
    }

    protected function performJoin($query = null)
    {
        $query = $query ?: $this->query;
        $query->join('student_enrollments', 'student_enrollments.student_id', '=', 'students.id')
            ->join('academic_year_courses', 'academic_year_courses.id', '=', 'student_enrollments.academic_year_course_id')
            ->join('academic_years', 'academic_years.id', '=', 'academic_year_courses.academic_year_id')
            ->join('cursos', 'cursos.id', '=', 'academic_year_courses.course_id')
            ->whereColumn('students.school_id', 'cursos.school_id')
            ->whereColumn('students.school_id', 'academic_years.school_id')
            ->where('academic_years.status', \App\Models\AcademicYears::STATUS_ACTIVE)
            ->where('student_enrollments.status', 'cursando');
        return $this;
    }
}
