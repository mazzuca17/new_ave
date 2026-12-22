<?php

namespace App\Models\Relaciones;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CiclosDocente extends BelongsToMany
{
    protected function aliasedPivotColumns()
    {
        return ['subject_teacher.teacher_id as pivot_teacher_id'];
    }

    protected function performJoin($query = null)
    {
        $query = $query ?: $this->query;
        $query->join('academic_year_courses', 'academic_year_courses.academic_year_id', '=', 'academic_years.id')
            ->join('subject_academic_courses', 'subject_academic_courses.academic_year_course_id', '=', 'academic_year_courses.id')
            ->join('subject_teacher', 'subject_teacher.subject_courses_id', '=', 'subject_academic_courses.materia_id')
            ->join('materias', 'materias.id', '=', 'subject_teacher.subject_courses_id')
            ->join('profesors', 'profesors.id', '=', 'subject_teacher.teacher_id')
            ->whereColumn('materias.curso_id', 'academic_year_courses.course_id')
            ->whereColumn('materias.school_id', 'profesors.school_id')
            ->whereColumn('academic_years.school_id', 'profesors.school_id');
        return $this;
    }
}
