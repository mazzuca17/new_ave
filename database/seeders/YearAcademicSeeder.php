<?php

namespace Database\Seeders;

use App\Models\AcademicYears;
use Illuminate\Database\Seeder;

class YearAcademicSeeder extends Seeder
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

        AcademicYears::firstOrCreate([
            'school_id' => $school->id,
            'name'       => '2025',
        ], [
            'start_date' => '2025-01-01',
            'end_date'   => '2205-12-31',
            'status'     => 1

        ]);
    }
}
