<?php

namespace Database\Seeders;

use App\Models\Profesors;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\User;
use App\Services\InstitutionRoleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class TeacherSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $school = Schools::where('name', 'Colegio Demo')->whereHas('user', function ($query) {
            $query->where('email', 'colegio_admin@gmail.com');
        })->firstOrFail();

        // Lista de estudiantes
        $students = [
            [
                'name'      => 'Docente',
                'last_name' => 'Doe',
                'email'     => 'docente@gmail.com',
                'password'  => '123456',
                'school_id' => $school->id,
            ],
            [
                'name'      => 'Docente2',
                'last_name' => 'Doe',
                'email'     => 'docente2@gmail.com',
                'password'  => '123456',
                'school_id' => $school->id,
            ],

            [
                'name'      => 'Docente3',
                'last_name' => 'Doe',
                'email'     => 'docente3@gmail.com',
                'password'  => '123456',
                'school_id' => $school->id,
            ],
        ];

        foreach ($students as $studentData) {
            DB::transaction(function () use ($studentData, $school) {
                // Crear usuario
                $user = User::firstOrCreate(['email' => $studentData['email']], [
                    'name'      => $studentData['name'],
                    'last_name' => $studentData['last_name'],
                    'email'     => $studentData['email'],
                    'password'  => Hash::make($studentData['password']),
                    'school_id' => $school->id
                ]);

                $membership = SchoolUser::firstOrCreate([
                    'user_id' => $user->id,
                    'school_id' => $school->id,
                ], ['status' => SchoolUser::ESTADO_ACTIVA]);
                if (!$membership->periods()->exists()) {
                    SchoolUserPeriod::crearVigencia($membership, [
                        'status' => SchoolUserPeriod::ESTADO_ACTIVA,
                        'reason' => 'Seeder institucional',
                    ]);
                }
                if (!$membership->rolePeriods()->whereHas('role', function ($query) {
                    $query->where('name', 'Docente');
                })->exists()) {
                    app(InstitutionRoleService::class)->asignar($user, $membership, 'Docente');
                }
                if (Profesors::where('school_user_id', $membership->id)->exists()) {
                    return;
                }

                // Crear estudiante con los nuevos campos
                $datosPerfil = [
                    'school_user_id'    => $membership->id,
                    'user_id'           => $user->id,
                    'school_id'         => $school->id,
                    'dni'               => mt_rand(10000000, 99999999), // Genera un DNI aleatorio de 8 dígitos
                    'fecha_nacimiento'  => Carbon::createFromFormat('Y-m-d', '2000-' . mt_rand(1, 12) . '-' . mt_rand(1, 28)),
                    'genero'            => ['masculino', 'femenino', 'otro'][array_rand(['masculino', 'femenino', 'otro'])],
                    'direccion'         => 'Calle ' . mt_rand(1, 100) . ' - Ciudad X',
                    'telefono'          => '+54 9 11 ' . mt_rand(1000, 9999) . '-' . mt_rand(1000, 9999),
                    'nacionalidad'      => 'Argentina',
                    'image_profile'     => null,
                    'created_at'        => Carbon::now(),
                    'updated_at'        => Carbon::now(),
                ];
                if (!$user->numero_documento) {
                    $user->fill(array_merge(
                        app(\App\Services\IdentidadPersonalService::class)->datosGlobales($datosPerfil),
                        ['numero_documento' => (string) $datosPerfil['dni'], 'tipo_documento' => 'dni', 'pais_documento' => 'AR']
                    ))->save();
                }
                foreach (array_merge(['dni'], \App\Services\IdentidadPersonalService::CAMPOS) as $campo) {
                    unset($datosPerfil[$campo]);
                }
                Profesors::create($datosPerfil);
            });
        }
    }
}
