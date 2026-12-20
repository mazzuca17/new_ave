<?php

namespace App\Http\Middleware;

use App\Services\InstitutionContextService;
use Closure;
use Illuminate\Http\Request;

class EnsureInstitution
{
    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user();

        if ($usuario && !$usuario->getKey()) {
            if ($usuario->hasRole('Superadmin')) {
                return $next($request);
            }
            if ($usuario->hasAnyRole(['Colegio', 'Docente', 'Alumno']) && !$usuario->school) {
                abort(403, 'El usuario no tiene una instituciÃ³n vÃ¡lida asignada.');
            }

            return $next($request);
        }

        if (!$usuario || app(InstitutionContextService::class)->esSuperadmin($usuario)) {
            return $next($request);
        }

        if (!app(InstitutionContextService::class)->contextosValidos($usuario)->isNotEmpty()) {
            abort(403, 'El usuario no tiene una institución válida asignada.');
        }

        return $next($request);
    }
}
