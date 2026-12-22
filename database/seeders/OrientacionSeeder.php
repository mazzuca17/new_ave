<?php

namespace Database\Seeders;

use App\Models\OrientacionCursos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class OrientacionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $school = \App\Models\Schools::where('name', 'Colegio Demo')->whereHas('user', function ($query) {
            $query->where('email', 'colegio_admin@gmail.com');
        })->firstOrFail();

        foreach ([
                [
                    'name'        => 'Básico',
                    'description' => '',
                    'school_id' => $school->id,
                    'created_at'  => Carbon::now(),
                    'updated_at'  => Carbon::now()
                ],
                [
                    'name'        => 'Técnico',
                    'description' => '',
                    'school_id' => $school->id,
                    'created_at'  => Carbon::now(),
                    'updated_at'  => Carbon::now()
                ],
                [
                    'name'        => 'Técnico Informática',
                    'description' => '',
                    'school_id' => $school->id,
                    'created_at'  => Carbon::now(),
                    'updated_at'  => Carbon::now()
                ]
            ] as $datos) {
            OrientacionCursos::firstOrCreate(['school_id' => $datos['school_id'], 'name' => $datos['name']], $datos);
        }
    }
}
