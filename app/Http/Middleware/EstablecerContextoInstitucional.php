<?php

namespace App\Http\Middleware;

use App\Services\InstitutionContextService;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

class EstablecerContextoInstitucional
{
    public function handle(Request $request, Closure $next, ?string $alcance = null)
    {
        $usuario = $request->user();
        $servicio = app(InstitutionContextService::class);
        $registrar = app(PermissionRegistrar::class);
        $anterior = $registrar->getPermissionsTeamId();

        if ($servicio->esSuperadmin($usuario)) {
            $registrar->setPermissionsTeamId(InstitutionContextService::TEAM_GLOBAL);
            $usuario->unsetRelation('roles');
            $usuario->unsetRelation('permissions');

            try {
                return $next($request);
            } finally {
                $registrar->setPermissionsTeamId($anterior);
                $usuario->unsetRelation('roles');
                $usuario->unsetRelation('permissions');
            }
        }

        if (!$usuario->getKey()) {
            return $next($request);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $next, $alcance, $servicio, $registrar, $anterior) {
            $institucion = session(InstitutionContextService::SESSION_SCHOOL);
            if ($institucion) { \App\Models\Schools::whereKey($institucion)->lockForUpdate()->first(); }
            return $this->continuar($request, $next, $alcance, $servicio, $registrar, $anterior);
        }, 3);
    }

    private function continuar(Request $request, Closure $next, ?string $alcance, InstitutionContextService $servicio, $registrar, $anterior)
    {
        $usuario = $request->user();
        $servicio->validarSolicitud(
            $usuario,
            $request->input('context_school_id', $request->header('X-Context-School')),
            $request->input('context_role_id', $request->header('X-Context-Role')),
            $request->input('context_token') ?: $request->header('X-Context-Token'),
            !in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)
        );
        $contexto = $servicio->obtenerContexto($usuario);

        if (!$contexto) {
            if (!$request->isMethodSafe()) {
                abort(409, 'El contexto institucional de la solicitud ya no esta vigente.');
            }
            $contextos = $servicio->contextosValidos($usuario);
            if ($contextos->count() === 1) {
                $contexto = $contextos->first();
                $servicio->establecer($contexto);
            } elseif ($contextos->isNotEmpty()) {
                return redirect()->route('institution.context.index');
            } else {
                abort(403, 'El usuario no tiene un contexto institucional vigente.');
            }
        }

        $escuela = \App\Models\Schools::whereKey($contexto['school_id'])->lockForUpdate()->firstOrFail();
        abort_unless($escuela->estaOperativa(), 403, 'La institución no está operativa.');
        $gestionFamiliar = $alcance === 'responsabilidades' && $request->routeIs('padres.alumnos.autorizacion');
        $moduloAislado = $request->routeIs('school.alumnos.*', 'school.docentes.*', 'school.courses.*',
            'school.cierres.*', 'school.grading_schemes.*', 'school.academic_periods.*',
            'school.ciclos.*', 'school.materias.*', 'school.events.*', 'school.dashboard',
            'school.invitaciones.*', 'school.responsabilidades.*', 'school.perfiles.*',
            'forums.*', 'mensajes.*', 'comunicados.*', 'chat.*', 'notifications.*', 'docente.*', 'adjuntos.*', 'consultas.*')
            || $request->is('school/api/cursos', 'school/api/materias', 'school/api/eventos/*');
        if (!$gestionFamiliar && !$moduloAislado && (int) $usuario->school_id !== (int) $contexto['school_id']) {
            abort(403, 'El modulo actual todavia no admite una institucion distinta de la pertenencia legacy.');
        }

        $registrar->setPermissionsTeamId($contexto['school_id']);
        $usuario->unsetRelation('roles');
        $usuario->unsetRelation('permissions');
        $request->attributes->set('institution_context', $contexto);

        try {
            return $next($request);
        } finally {
            $registrar->setPermissionsTeamId($anterior);
            $usuario->unsetRelation('roles');
            $usuario->unsetRelation('permissions');
        }
    }
}
