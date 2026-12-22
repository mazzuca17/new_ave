<?php

namespace Database\Seeders;

use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\User;
use App\Services\InstitutionRoleService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SchoolSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $usuario = User::where('email', 'colegio_admin@gmail.com')->firstOrFail();

        DB::transaction(function () use ($usuario) {
            $school = Schools::firstOrCreate(['name' => 'Colegio Demo', 'user_id' => $usuario->id], [
                'estado' => 'activa',
                'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Animi vel, velit enim ipsam saepe eius labore, ex dolores quod aut amet ut! Accusamus exercitationem praesentium laboriosam dicta at architecto molestiae!',
                'created_at'  => Carbon::now(),
                'updated_at'  => Carbon::now(),
            ]);

            $usuario->school_id = $school->id;
            if (!$usuario->hasVerifiedEmail()) {
                $usuario->email_verified_at = now();
            }
            if ($usuario->isDirty()) {
                $usuario->save();
            }

            $membership = SchoolUser::firstOrCreate([
                'user_id' => $usuario->id,
                'school_id' => $school->id,
            ], ['status' => SchoolUser::ESTADO_ACTIVA]);
            if (!$membership->periods()->exists()) {
                SchoolUserPeriod::crearVigencia($membership, [
                    'status' => SchoolUserPeriod::ESTADO_ACTIVA,
                    'reason' => 'Seeder institucional',
                ]);
            }
            if (!$membership->rolePeriods()->whereHas('role', function ($query) {
                $query->where('name', 'Colegio');
            })->exists()) {
                app(InstitutionRoleService::class)->asignar($usuario, $membership, 'Colegio');
            }
        });
    }
}
