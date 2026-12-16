<?php

namespace Tests;

use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\Schools;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

abstract class InstitutionTestCase extends TestCase
{
    protected $usuario;
    protected $escuela;
    protected $membresia;
    protected $rol;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionRegistrar::class)->setPermissionsTeamId(0);
        $this->usuario = User::create([
            'name' => 'Prueba institucional', 'email' => uniqid('ave-regresion-', true).'@example.test',
            'password' => bcrypt('clave-de-prueba'),
        ]);
        $this->escuela = Schools::create([
            'name' => 'Institucion de prueba', 'description' => 'Prueba transaccional', 'user_id' => $this->usuario->id,
        ]);
        $this->usuario->update(['school_id' => $this->escuela->id]);
        $this->membresia = $this->crearMembresia($this->escuela);
        $this->rol = $this->asignarRol('Docente', $this->membresia);

        Route::middleware(['web', 'auth', 'institution', 'context'])->group(function () {
            Route::match(['GET', 'POST'], '/_pruebas/contexto', function () {
                if (request()->isMethod('POST')) {
                    DB::table('schools')->where('id', $this->escuela->id)->update(['description' => 'Escritura autorizada']);
                }
                return response()->json([
                    'rol' => request()->attributes->get('institution_context')['role']->name ?? 'Superadmin',
                    'team' => getPermissionsTeamId(),
                ]);
            });
            Route::get('/_pruebas/docente', function () { return 'ok'; })->middleware('role:Docente');
            Route::get('/_pruebas/padre', function () { return 'ok'; })->middleware('role:Padre');
            Route::get('/_pruebas/superadmin', function () { return 'ok'; })->middleware('role:Superadmin');
        });
    }

    protected function crearMembresia(Schools $escuela): SchoolUser
    {
        $membresia = SchoolUser::create([
            'user_id' => $this->usuario->id, 'school_id' => $escuela->id, 'status' => SchoolUser::ESTADO_ACTIVA,
        ]);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        return $membresia;
    }

    protected function asignarRol(string $nombre, SchoolUser $membresia): Role
    {
        $rol = Role::firstOrCreate(['name' => $nombre, 'team_id' => $membresia->school_id, 'guard_name' => 'web']);
        app(InstitutionRoleService::class)->asignar($this->usuario, $membresia, $nombre);
        return $rol;
    }

    protected function contexto(?Role $rol = null, ?SchoolUser $membresia = null): array
    {
        $rol = $rol ?: $this->rol;
        $membresia = $membresia ?: $this->membresia;
        return ['institution_context' => [
            'school_id' => $membresia->school_id, 'role_id' => $rol->id, 'token' => str_repeat('a', 64),
        ]];
    }

    protected function camposContexto(): array
    {
        return ['context_school_id' => $this->escuela->id, 'context_role_id' => $this->rol->id, 'context_token' => str_repeat('a', 64)];
    }

    protected function segundaInstitucion(): SchoolUser
    {
        return $this->crearMembresia(Schools::create([
            'name' => 'Segunda institucion', 'description' => 'Prueba', 'user_id' => $this->usuario->id,
        ]));
    }
}
