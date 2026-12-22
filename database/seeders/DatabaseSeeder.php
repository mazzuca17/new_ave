<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call(RoleSeeder::class);
        $this->call(UsersSeeder::class);
        $this->call(SchoolSeeder::class);
        $this->call(StudentsSeeder::class);
        $this->call(TeacherSeeder::class);
        $this->call(YearAcademicSeeder::class);
        $this->call(OrientacionSeeder::class);
        $this->call(EducationalLevelsSeeder::class);
    }
}
