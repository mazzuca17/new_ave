<?php

namespace Database\Seeders;

use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\User;
use App\Services\InstitutionRoleService;
use Carbon\Carbon;
use Faker\Provider\Lorem;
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
        $school = Schools::create([
            'estado' => 'activa',
            'name'        => 'Colegio Demo',
            'description' => 'Lorem ipsum dolor sit amet consectetur adipisicing elit. Animi vel, velit enim ipsam saepe eius labore, ex dolores quod aut amet ut! Accusamus exercitationem praesentium laboriosam dicta at architecto molestiae!',
            'user_id'     => $usuario->id,
            'created_at'  => Carbon::now(),
            'updated_at'  => Carbon::now(),
        ]);

        $usuario->update(['school_id' => $school->id]);

        $membership = SchoolUser::create([
            'user_id' => $usuario->id,
            'school_id' => $school->id,
            'status' => SchoolUser::ESTADO_ACTIVA,
        ]);
        SchoolUserPeriod::crearVigencia($membership, [
            'status' => SchoolUserPeriod::ESTADO_ACTIVA,
            'reason' => 'Seeder institucional',
        ]);
        app(InstitutionRoleService::class)->asignar($usuario, $membership, 'Colegio');
        });
    }
}
