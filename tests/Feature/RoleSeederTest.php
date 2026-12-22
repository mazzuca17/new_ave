<?php

namespace Tests\Feature;

use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class RoleSeederTest extends InstitutionTestCase
{
    public function test_inicializa_catalogo_global_y_conserva_contextos_al_repetirse(): void
    {
        setPermissionsTeamId($this->escuela->id);
        $this->seed(RoleSeeder::class);
        $this->assertSame($this->escuela->id, getPermissionsTeamId());

        $catalogo = Role::where('team_id', InstitutionContextService::TEAM_GLOBAL)->where('guard_name', 'web');
        $this->assertSame(['Alumno', 'Colegio', 'Docente', 'Padre', 'Superadmin'], $catalogo->orderBy('name')->pluck('name')->all());
        $this->assertDatabaseMissing('roles', ['team_id' => null, 'guard_name' => 'web']);
        $ids = $catalogo->pluck('id')->all();
        $colegio = Role::findOrFail($ids[1]);
        foreach (['invitar perfiles institucionales', 'gestionar vigencia de perfiles', 'gestionar responsabilidades de alumnos', 'administrar institución'] as $permiso) {
            $this->assertTrue($colegio->hasPermissionTo($permiso));
        }
        $extra = Permission::firstOrCreate(['name' => 'prueba.catalogo', 'guard_name' => 'web']);
        $colegio->givePermissionTo($extra);
        $this->rol->givePermissionTo($extra);
        $this->rol->update(['display_name' => 'Docente institucional']);

        $otra = $this->segundaInstitucion();
        app(InstitutionRoleService::class)->asignar($this->usuario, $otra, 'Docente');
        $contexto = app(InstitutionContextService::class);
        $this->assertCount(2, $contexto->contextosValidos($this->usuario));
        $this->assertFalse($contexto->esSuperadmin($this->usuario));
        setPermissionsTeamId(InstitutionContextService::TEAM_GLOBAL);
        $this->usuario->assignRole(Role::findOrFail($ids[4]));
        $this->assertTrue($contexto->esSuperadmin($this->usuario));

        $asignaciones = DB::table('model_has_roles')->get()->toArray();
        $permisos = DB::table('role_has_permissions')->get()->toArray();
        $legacy = DB::table('role_user')->get()->toArray();
        $this->seed(RoleSeeder::class);
        $this->assertSame($ids, $catalogo->pluck('id')->all());
        $this->assertEquals($asignaciones, DB::table('model_has_roles')->get()->toArray());
        $this->assertEquals($permisos, DB::table('role_has_permissions')->get()->toArray());
        $this->assertEquals($legacy, DB::table('role_user')->get()->toArray());
        $this->assertSame('Docente institucional', $this->rol->fresh()->display_name);
        $this->assertCount(2, $contexto->contextosValidos($this->usuario));
        $this->assertTrue($contexto->esSuperadmin($this->usuario));
    }
}
