<?php

namespace Database\Seeders;

use App\Services\InstitutionContextService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        foreach (['Superadmin', 'Colegio', 'Docente', 'Alumno', 'Padre'] as $nombre) {
            $role = Role::firstOrCreate([
                'name' => $nombre,
                'guard_name' => 'web',
                'team_id' => InstitutionContextService::TEAM_GLOBAL,
            ], ['display_name' => $nombre]);

            if ($nombre === 'Colegio') {
                foreach (['invitar perfiles institucionales', 'gestionar vigencia de perfiles',
                    'gestionar responsabilidades de alumnos', 'administrar institución'] as $permiso) {
                    if (Permission::where('name', $permiso)->where('guard_name', 'web')->exists()) {
                        $role->givePermissionTo($permiso);
                    }
                }
            }
        }
    }
}
