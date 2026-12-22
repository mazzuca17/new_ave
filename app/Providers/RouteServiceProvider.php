<?php

namespace App\Providers;

use App\Models\User;
use App\Services\InstitutionContextService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/';

    public static function redireccionarSegunRol(User $usuario, bool $mostrarInvitaciones = true)
    {
        if (!$usuario->getKey()) {
            $destinos = [
                'Superadmin' => 'admin.dashboard',
                'Colegio' => 'school.dashboard',
                'Docente' => 'docente.dashboard',
            ];
            foreach ($destinos as $rol => $destino) {
                if ($usuario->hasRole($rol)) {
                    return redirect()->route($destino);
                }
            }
            abort(403, 'El usuario no tiene un destino disponible para su rol.');
        }

        $contextService = app(InstitutionContextService::class);

        if ($contextService->esSuperadmin($usuario)) {
            app(\Spatie\Permission\PermissionRegistrar::class)
                ->setPermissionsTeamId(InstitutionContextService::TEAM_GLOBAL);

            return redirect()->route('admin.dashboard');
        }

        if ($mostrarInvitaciones && \App\Models\DesignacionAdministrativa::where('destinatario_id', $usuario->id)->where('estado', 'pendiente')->where('expires_at', '>', now())->exists()) {
            return redirect()->route('designaciones.index');
        }
        if ($mostrarInvitaciones && \App\Models\InvitacionInstitucional::where('destinatario_id', $usuario->id)->where('estado', 'pendiente')->where('expires_at', '>', now())->exists()) {
            return redirect()->route('invitaciones.index');
        }
        $activo = $contextService->obtenerContexto($usuario);
        $contextos = $activo ? collect([$activo]) : $contextService->contextosValidos($usuario);

        if (!$activo && $contextos->count() === 1) {
            $contextService->establecer($contextos->first());
        }

        if ($contextos->count() <= 1 && optional($contextos->first()['role'] ?? null)->name !== 'Alumno'
            && $mostrarInvitaciones && \App\Models\ResponsabilidadAlumno::whereNotNull('aprobada_at')
            ->whereIn('estado', ['aprobada', 'aceptada'])->where(function ($q) use ($usuario) {
                $q->where('destinatario_id', $usuario->id)->orWhereHas('alumno', function ($q) use ($usuario) { $q->where('user_id', $usuario->id); });
            })->exists()) {
            return redirect()->route('responsabilidades.index');
        }

        if ($contextos->count() === 1) {
            $contexto = $contextos->first();
            return match ($contexto['role']->name) {
                'Colegio' => redirect()->route('school.dashboard'),
                'Docente' => redirect()->route('docente.dashboard'),
                'Padre' => redirect()->route('responsabilidades.index'),
                'Alumno' => redirect()->route('forums.index'),
                default => abort(403, 'El rol activo no tiene un destino disponible.'),
            };
        }

        if ($contextos->isNotEmpty()) {
            if (!$mostrarInvitaciones) { session(['url.intended' => route('home', ['continuar' => 1])]); }
            return redirect()->route('institution.context.index');
        }

        return redirect()->route('responsabilidades.index');
    }

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });
    }
}
