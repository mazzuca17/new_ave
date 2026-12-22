<?php

namespace App\Services;

use App\Models\Comunicado;
use App\Models\Cursos;
use App\Models\Materias;
use App\Models\ResponsabilidadAlumno;
use App\Models\User;

class ComunicadosInstitucionalesService
{
    public function rol(): string
    {
        $institucion = app(AccesoInstitucionalService::class)->institucion();
        $contextos = app(InstitutionContextService::class);
        $rol = $contextos->rolActivo(auth()->user()) ?? optional($contextos->obtenerContexto(auth()->user())['role'] ?? null)->name;
        abort_unless(app(AccesoInstitucionalService::class)->puedeUsarMensajeria(auth()->user(), $rol, $institucion->id), 403);
        return $rol;
    }

    public function cursos()
    {
        return Cursos::consistentes()->where('school_id', app(AccesoInstitucionalService::class)->institucion()->id)
            ->whereHas('academicYearCourses.AcademicYear', function ($consulta) {
                $consulta->where('status', 1)->whereColumn('academic_years.school_id', 'cursos.school_id');
            })->orderBy('name')->get();
    }

    private function cursosUsuario(User $usuario, string $rol, $cursos)
    {
        $acceso = app(AccesoInstitucionalService::class);
        if ($rol === 'Colegio') { return collect(); }
        if ($rol === 'Docente') {
            return Materias::whereIn('id', $acceso->materias($usuario, $rol))->whereIn('curso_id', $cursos->pluck('id'))->pluck('curso_id')->unique();
        }
        $alumnos = $rol === 'Alumno' ? null : ResponsabilidadAlumno::where('school_id', $acceso->institucion()->id)
            ->where('destinatario_id', $usuario->id)->get()->filter(function ($responsabilidad) {
                return app(ResponsabilidadAlumnoService::class)->efectiva($responsabilidad);
            })->pluck('student_id');
        return $cursos->filter(function ($curso) use ($usuario, $rol, $alumnos) {
            return $curso->studentsInCurrentYear()->where(function ($consulta) use ($usuario, $rol, $alumnos) {
                if ($rol === 'Alumno') { $consulta->where('students.user_id', $usuario->id); }
                else { $consulta->whereIn('students.id', $alumnos); }
            })->exists();
        })->pluck('id');
    }

    public function claves(User $usuario, string $rol, $cursos = null): array
    {
        $claves = ['0', (string) $usuario->id, 'role:'.$rol];
        foreach ($this->cursosUsuario($usuario, $rol, $cursos ?? $this->cursos()) as $curso) {
            $claves[] = 'course:'.$curso;
            $claves[] = 'course:'.$curso.':'.$rol;
        }
        return $claves;
    }

    public function visibles()
    {
        $rol = $this->rol();
        $consulta = Comunicado::where('school_id', app(AccesoInstitucionalService::class)->institucion()->id);
        if ($rol === 'Colegio') { return $consulta; }
        return $consulta->whereNotNull('publicado_at')->whereNull('archivado_at')->where(function ($consulta) use ($rol) {
            foreach ($this->claves(auth()->user(), $rol) as $clave) {
                $consulta->orWhereJsonContains('destinatarios', $clave);
            }
        });
    }

    public function selector(): array
    {
        abort_unless($this->rol() === 'Colegio', 403);
        $acceso = app(AccesoInstitucionalService::class);
        $users = $acceso->destinatarios()->sortBy('last_name');
        $cursos = $this->cursos();
        $grupos = ['0' => 'Todos los usuarios autorizados', 'role:Docente' => 'Todos los docentes', 'role:Alumno' => 'Todos los alumnos', 'role:Padre' => 'Todos los padres', 'role:Colegio' => 'Colegio'];
        foreach ($cursos as $curso) {
            $grupos['course:'.$curso->id] = $curso->name.' - Todos';
            foreach (['Docente', 'Alumno', 'Padre'] as $rol) {
                $grupos['course:'.$curso->id.':'.$rol] = $curso->name.' - '.$rol;
            }
        }
        $integrantes = [];
        foreach ($users as $usuario) {
            foreach ($usuario->roles as $rol) {
                foreach ($this->claves($usuario, $rol->name, $cursos) as $clave) {
                    $integrantes[$clave][] = (string) $usuario->id;
                }
            }
        }
        $gruposPersonalizados = collect($grupos)->map(function ($nombre, $valor) use ($integrantes) {
            return ['valor' => (string) $valor, 'nombre' => $nombre, 'integrantes' => array_values(array_unique($integrantes[$valor] ?? []))];
        })->values();
        return compact('users', 'gruposPersonalizados', 'integrantes');
    }
}
