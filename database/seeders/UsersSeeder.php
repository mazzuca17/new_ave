<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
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
            $user = User::firstOrCreate(['email' => $userData['email']], [
                'name'      => $userData['name'],
                'email'     => $userData['email'],
                'password'  => Hash::make($userData['password']),
                'school_id' => $userData['school_id']
            ]);

            // Asignar roles al usuario
            if (!empty($userData['roles'])) {
                $registrar = app(PermissionRegistrar::class);
                $anterior = $registrar->getPermissionsTeamId();
                try {
                    $registrar->setPermissionsTeamId(\App\Services\InstitutionContextService::TEAM_GLOBAL);
                    $user->assignRole($userData['roles']);
                } finally {
                    $registrar->setPermissionsTeamId($anterior);
                }
            }
        }
    }
}
