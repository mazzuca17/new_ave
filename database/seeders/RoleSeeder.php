<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use App\Models\RoleUser;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $role               = new Role();
        $role->name         = "Superadmin";
        $role->display_name = ucwords('Superadmin');
        $role->save();

        $role               = new Role();
        $role->name         = "Colegio";
        $role->display_name = ucwords('Colegio');
        $role->save();
        if (Permission::where('name', 'invitar perfiles institucionales')->where('guard_name', 'web')->exists()) {
            $role->givePermissionTo('invitar perfiles institucionales');
        }
        if (Permission::where('name', 'gestionar vigencia de perfiles')->where('guard_name', 'web')->exists()) {
            $role->givePermissionTo('gestionar vigencia de perfiles');
        }
        if (Permission::where('name', 'gestionar responsabilidades de alumnos')->where('guard_name', 'web')->exists()) {
            $role->givePermissionTo('gestionar responsabilidades de alumnos');
        }
        if (Permission::where('name', 'administrar institución')->where('guard_name', 'web')->exists()) {
            $role->givePermissionTo('administrar institución');
        }

        $role               = new Role();
        $role->name         = "Docente";
        $role->display_name = ucwords('Docente');
        $role->save();

        $role               = new Role();
        $role->name         = "Alumno";
        $role->display_name = ucwords('Alumno');
        $role->save();

        $role               = new Role();
        $role->name         = "Padre";
        $role->display_name = ucwords('Padre');
        $role->save();


        $users = User::all();

        foreach ($users as $user) {
            $roleUser = new RoleUser();
            $roleUser->user_id = $user->id;
            $roleUser->role_id = $user->id;
            $roleUser->save();
        }
    }
}
