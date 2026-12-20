<?php

namespace Database\Seeders;

use App\Models\Students;
use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UsersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Crear roles
        $rolesData = [
            [
                'name'         => 'Superadmin',
                'display_name' => 'superadmin'
            ],
            [
                'name'         => 'Colegio',
                'display_name' => 'colegio'
            ],
            [
                'name'         => 'Docente',
                'display_name' => 'docente'
            ],
            [
                'name'         => 'Alumno',
                'display_name' => 'alumno'
            ],
            [
                'name'         => 'Padre',
                'display_name' => 'padre'
            ],
        ];

        foreach ($rolesData as $roleData) {
            app(PermissionRegistrar::class)->setPermissionsTeamId(0);
            Role::create($roleData);
        }

        // Crear usuarios
        $users = [
            [
                'name'     => 'Superadmin',
                'email'    => 'superadmin@gmail.com',
                'password' => '123456',
                'school_id' => null,
                'roles'    => ['Superadmin'], // Asignar el rol 'Superadmin'
            ],
            [
                'name'     => 'Colegio',
                'email'    => 'colegio_admin@gmail.com',
                'password' => '123456',
                'school_id' => null,
                'roles'    => [], // Se asigna al crear el colegio
            ],


        ];

        foreach ($users as $userData) {
            $user = User::create([
                'name'      => $userData['name'],
                'email'     => $userData['email'],
                'password'  => Hash::make($userData['password']),
                'school_id' => $userData['school_id']
            ]);

            // Asignar roles al usuario
            if (!empty($userData['roles'])) {
                app(PermissionRegistrar::class)->setPermissionsTeamId(0);
                $user->assignRole($userData['roles']);
            }
        }
    }
}
