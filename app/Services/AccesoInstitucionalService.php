<?php

namespace App\Services;

use App\Models\Materias;
use App\Models\Schools;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccesoInstitucionalService
{
    public function institucion(): Schools
    {
        $contexto = request()->attributes->get('institution_context');
        if (!$contexto && auth()->check()) { $contexto = app(InstitutionContextService::class)->obtenerContexto(auth()->user()); }
        abort_unless(auth()->check() && $contexto && !app(InstitutionContextService::class)->esSuperadmin(auth()->user()), 403);
        $institucion = Schools::findOrFail($contexto['school_id']);
        abort_unless($institucion->estaOperativa(), 403);
        return $institucion;
    }

    public function materias(?User $usuario = null, ?string $rol = null)
    {
        $institucion = $this->institucion()->id;
        $usuario = $usuario ?: auth()->user();
        $rol = $rol ?: (app(InstitutionContextService::class)->rolActivo($usuario)
            ?? optional(app(InstitutionContextService::class)->obtenerContexto($usuario)['role'] ?? null)->name);
        $consulta = Materias::consistentes()->where('materias.school_id', $institucion)
            ->whereHas('cursos', function ($consulta) use ($institucion) { $consulta->where('school_id', $institucion); });
        if ($rol === 'Colegio') { return $consulta->pluck('materias.id'); }
        if ($rol === 'Docente') {
            return $consulta->whereIn('materias.id', DB::table('subject_teacher as asignacion')
                ->join('profesors as docente', 'docente.id', '=', 'asignacion.teacher_id')
                ->where('docente.school_id', $institucion)->where('docente.user_id', $usuario->id)
                ->whereNull('asignacion.finalizada_at')->select('asignacion.subject_courses_id'))->pluck('materias.id');
        }
        if (in_array($rol, ['Alumno', 'Estudiante'], true)) {
            return $consulta->whereIn('materias.id', DB::table('student_enrollments as inscripcion')
                ->join('students as alumno', 'alumno.id', '=', 'inscripcion.student_id')
                ->join('academic_year_courses as pareja', 'pareja.id', '=', 'inscripcion.academic_year_course_id')
                ->join('academic_years as ciclo', 'ciclo.id', '=', 'pareja.academic_year_id')
                ->join('subject_academic_courses as materia_ciclo', 'materia_ciclo.academic_year_course_id', '=', 'pareja.id')
                ->where('alumno.school_id', $institucion)->where('ciclo.school_id', $institucion)
                ->where('alumno.user_id', $usuario->id)->where('inscripcion.status', 'cursando')
                ->whereColumn('pareja.course_id', 'materias.curso_id')->select('materia_ciclo.materia_id'))->pluck('materias.id');
        }
        return collect();
    }

    public function usuarios()
    {
        $institucion = $this->institucion()->id;
        $servicio = app(InstitutionContextService::class);
        return User::whereHas('memberships', function ($consulta) use ($institucion) {
            $consulta->where('school_id', $institucion)->where('status', 'activa');
        })->get()->filter(function ($usuario) use ($servicio, $institucion) {
            $contextos = $servicio->contextosValidos($usuario)->where('school_id', $institucion);
            $usuario->setRelation('roles', $contextos->pluck('role')->unique('id')->values());
            return $contextos->isNotEmpty();
        })->values();
    }

    public function destinatarios()
    {
        $rol = app(InstitutionContextService::class)->rolActivo(auth()->user());
        $materias = $this->materias();
        return $this->usuarios()->filter(function ($usuario) use ($rol, $materias) {
            if ($usuario->id === auth()->id()) { return false; }
            if ($rol === 'Colegio' || $usuario->roles->contains('name', 'Colegio')) { return true; }
            return $usuario->roles->contains(function ($perfil) use ($usuario, $rol, $materias) {
                if ($rol !== 'Docente' && $perfil->name !== 'Docente') { return false; }
                return $materias->intersect($this->materias($usuario, $perfil->name))->isNotEmpty();
            });
        })->values();
    }
}
