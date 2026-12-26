<?php

namespace App\Services;

use App\Models\ChatConversacion;
use App\Models\SchoolUserRolePeriod;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChatInstitucionalService
{
    private $acceso;
    private $contextos;

    public function __construct(AccesoInstitucionalService $acceso, InstitutionContextService $contextos)
    {
        $this->acceso = $acceso;
        $this->contextos = $contextos;
    }

    public function contexto(): array
    {
        $institucion = $this->acceso->institucion();
        if (request()->hasHeader('X-Context-Token')) {
            $this->contextos->validarSolicitud(auth()->user(), request()->header('X-Context-School'),
                request()->header('X-Context-Role'), request()->header('X-Context-Token'), true);
        }
        $contexto = request()->attributes->get('institution_context') ?? $this->contextos->obtenerContexto(auth()->user());
        abort_unless($this->acceso->puedeUsarMensajeria(auth()->user(), $contexto['role']->name, $institucion->id), 403);
        return $contexto;
    }

    public function autorizado(User $usuario, array $contexto, SchoolUserRolePeriod $periodo): bool
    {
        $otro = $periodo->membership->user;
        $institucion = $contexto['school_id'];
        $rol = $contexto['role']->name;
        $otroRol = $periodo->role->name;
        if ($usuario->id === $otro->id || $this->contextos->esSuperadmin($otro)
            || !$this->acceso->puedeUsarMensajeria($usuario, $rol, $institucion)
            || !$this->acceso->puedeUsarMensajeria($otro, $otroRol, $institucion)
            || !$this->contextos->contextosValidos($otro)->contains(function ($valido) use ($periodo, $institucion) {
                return $valido['school_id'] === $institucion && $valido['role_period_id'] === $periodo->id;
            })) {
            return false;
        }
        if ($rol === 'Colegio' || $otroRol === 'Colegio') {
            return true;
        }
        if ($rol !== 'Docente' && $otroRol !== 'Docente') {
            return false;
        }
        $materias = $this->acceso->materias($usuario, $rol)->intersect($this->acceso->materias($otro, $otroRol));
        $consulta = DB::table('subject_academic_courses as materia')
            ->join('materias as asignatura', 'asignatura.id', '=', 'materia.materia_id')
            ->join('academic_year_courses as curso', 'curso.id', '=', 'materia.academic_year_course_id')
            ->join('academic_years as ciclo', 'ciclo.id', '=', 'curso.academic_year_id')
            ->where('ciclo.school_id', $institucion)->where('ciclo.status', 1)
            ->whereColumn('curso.course_id', 'asignatura.curso_id')
            ->whereIn('materia.materia_id', $materias);
        if ($rol === 'Alumno' || $otroRol === 'Alumno') {
            $alumno = $rol === 'Alumno' ? $usuario : $otro;
            $consulta->whereExists(function ($inscripcion) use ($alumno, $institucion) {
                $inscripcion->selectRaw('1')->from('student_enrollments')
                    ->join('students', 'students.id', '=', 'student_enrollments.student_id')
                    ->whereColumn('student_enrollments.academic_year_course_id', 'curso.id')
                    ->where('students.user_id', $alumno->id)->where('students.school_id', $institucion)
                    ->where('student_enrollments.status', 'cursando');
            });
        }
        return $consulta->exists();
    }

    public function destinatarios(array $contexto)
    {
        $usuarios = $this->acceso->destinatarios()->keyBy('id');
        return SchoolUserRolePeriod::with(['membership.user', 'role'])
            ->whereHas('membership', function ($consulta) use ($contexto, $usuarios) {
                $consulta->where('school_id', $contexto['school_id'])->whereIn('user_id', $usuarios->keys());
            })->where('status', 'activa')->get()->filter(function ($periodo) use ($contexto, $usuarios) {
                return $usuarios[$periodo->membership->user_id]->roles->contains('id', $periodo->role_id)
                    && $this->autorizado(auth()->user(), $contexto, $periodo);
            })->values();
    }

    public function conversaciones(array $contexto)
    {
        return ChatConversacion::where('school_id', $contexto['school_id'])->where(function ($consulta) use ($contexto) {
            $consulta->where('participante_a', $contexto['role_period_id'])->orWhere('participante_b', $contexto['role_period_id']);
        });
    }

    public function contraparte(ChatConversacion $conversacion, array $contexto): SchoolUserRolePeriod
    {
        return $conversacion->participante_a === $contexto['role_period_id']
            ? $conversacion->participanteB : $conversacion->participanteA;
    }

    public function visible(ChatConversacion $conversacion, User $usuario, array $contexto): bool
    {
        return $this->autorizado($usuario, $contexto, $this->contraparte($conversacion, $contexto));
    }

    public function obtener(int $id, array $contexto): ChatConversacion
    {
        $conversacion = $this->conversaciones($contexto)->findOrFail($id);
        abort_unless($this->visible($conversacion, auth()->user(), $contexto), 404);
        return $conversacion;
    }

    public function crear(int $destino): ChatConversacion
    {
        $contexto = $this->contexto();
        $periodo = $this->destinatarios($contexto)->firstWhere('id', $destino);
        abort_unless($periodo, 403);
        $participantes = [$contexto['role_period_id'], $periodo->id];
        sort($participantes, SORT_NUMERIC);
        // El middleware bloquea la institución durante la transacción.
        return ChatConversacion::firstOrCreate([
            'school_id' => $contexto['school_id'], 'participante_a' => $participantes[0], 'participante_b' => $participantes[1],
        ]);
    }

    public function persona(SchoolUserRolePeriod $periodo): array
    {
        $usuario = $periodo->membership->user;
        return ['id' => $periodo->id, 'nombre' => trim($usuario->name.' '.$usuario->last_name), 'rol' => $periodo->role->name];
    }
}
