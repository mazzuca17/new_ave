<?php

namespace Tests\Historical;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

class TransformacionesHistoricasTest extends TestCase
{
    use CreatesApplication;

    private function prepararEsquema(string $base, string $hasta): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame($base, DB::connection()->getDatabaseName());
        $this->assertNotSame(3306, (int) DB::selectOne('SELECT @@port AS puerto')->puerto);
        $this->assertSame(0, (int) DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $base)->count(), 'Se requiere una base histórica vacía y aislada.');

        $rutas = [];
        foreach (glob(database_path('migrations/*.php')) as $archivo) {
            if (basename($archivo) <= $hasta) {
                $rutas[] = 'database/migrations/'.basename($archivo);
            }
        }
        $this->migrar($rutas);
    }

    private function migrar(array $rutas): void
    {
        $resultado = Artisan::call('migrate', ['--path' => $rutas, '--force' => true]);
        $this->assertSame(0, $resultado, Artisan::output());
    }

    private function persona(string $nombre, string $correo): int
    {
        return DB::table('users')->insertGetId([
            'name' => $nombre, 'email' => $correo, 'password' => bcrypt('prueba-historica'),
        ]);
    }

    private function institucion(int $usuario, string $nombre): int
    {
        return DB::table('schools')->insertGetId([
            'name' => $nombre, 'description' => 'Prueba histórica', 'user_id' => $usuario,
        ]);
    }

    private function membresia(int $usuario, int $institucion): int
    {
        return DB::table('school_user')->insertGetId([
            'user_id' => $usuario, 'school_id' => $institucion, 'status' => 'activa',
        ]);
    }

    public function test_transformacion_historica_de_perfiles_requiere_esquema_anterior(): void
    {
        $this->prepararEsquema('ave012_historica_perfiles', '2026_12_16_000004_create_school_user_role_periods.php');
        $this->assertFalse(Schema::hasColumn('students', 'school_user_id'));
        $this->assertFalse(Schema::hasColumn('profesors', 'school_user_id'));
        $this->assertFalse(Schema::hasColumn('users', 'numero_documento'));

        $usuario = $this->persona('Persona multiinstitucional', 'historica-a@example.test');
        $otroUsuario = $this->persona('Alumno de B', 'historica-b@example.test');
        $institucionA = $this->institucion($usuario, 'Institución A');
        $institucionB = $this->institucion($usuario, 'Institución B');
        $membresiaA = $this->membresia($usuario, $institucionA);
        $membresiaB = $this->membresia($usuario, $institucionB);
        $membresiaOtro = $this->membresia($otroUsuario, $institucionB);
        $alumnoA = DB::table('students')->insertGetId([
            'user_id' => $usuario, 'school_id' => $institucionA, 'dni' => 'LEGACY-01',
            'nombre_tutor' => 'Tutor histórico', 'alergias' => 'Dato histórico',
        ]);
        $alumnoB = DB::table('students')->insertGetId([
            'user_id' => $otroUsuario, 'school_id' => $institucionB, 'dni' => 'LEGACY-02',
        ]);
        $docente = DB::table('profesors')->insertGetId([
            'user_id' => $usuario, 'school_id' => $institucionB, 'dni' => 'LEGACY-01',
        ]);

        $orientacion = DB::table('orientacion_cursos')->insertGetId(['name' => 'Prueba', 'school_id' => $institucionB]);
        $curso = DB::table('cursos')->insertGetId([
            'name' => 'Curso histórico', 'level' => 'Prueba', 'school_id' => $institucionB, 'orientation' => $orientacion,
        ]);
        $ciclo = DB::table('academic_years')->insertGetId([
            'school_id' => $institucionB, 'name' => '2025', 'start_date' => '2025-03-01', 'end_date' => '2025-12-31', 'status' => 1,
        ]);
        $cursoCiclo = DB::table('academic_year_courses')->insertGetId(['academic_year_id' => $ciclo, 'course_id' => $curso]);
        $inscripcion = DB::table('student_enrollments')->insertGetId([
            'student_id' => $alumnoB, 'academic_year_course_id' => $cursoCiclo, 'status' => 'cursando',
        ]);
        $materia = DB::table('materias')->insertGetId([
            'school_id' => $institucionB, 'curso_id' => $curso, 'code_materia' => 'HIST', 'nombre' => 'Histórica',
        ]);
        $materiaCiclo = DB::table('subject_academic_courses')->insertGetId(['academic_year_course_id' => $cursoCiclo, 'materia_id' => $materia]);
        $periodo = DB::table('academic_periods')->insertGetId([
            'academic_years_id' => $ciclo, 'name' => 'Primer período', 'type' => 'trimestre',
            'start_date' => '2025-03-01', 'end_date' => '2025-06-01',
        ]);
        DB::table('notas_materias')->insert(['student_enrollment_id' => $inscripcion, 'subject_course_id' => $materia, 'grade' => 8, 'term' => '1']);
        DB::table('grades')->insert(['student_id' => $alumnoB, 'academic_year_course_materia_id' => $materiaCiclo, 'academic_period_id' => $periodo, 'grade_value' => 8, 'observations' => 'Histórico']);
        DB::table('attendance_records')->insert(['student_enrollment_id' => $inscripcion, 'subject_course_id' => $materia, 'date' => '2025-04-01', 'status' => 'presente']);
        DB::table('attendances')->insert(['student_id' => $otroUsuario, 'date' => '2025-04-01', 'status' => 'Presente']);
        DB::table('subject_teacher')->insert(['teacher_id' => $docente, 'subject_courses_id' => $materia]);
        DB::table('subject_schedules')->insert(['subject_course_id' => $materia, 'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);

        $tablas = ['student_enrollments', 'notas_materias', 'grades', 'attendance_records', 'attendances',
            'subject_teacher', 'subject_schedules', 'materias', 'academic_year_courses', 'academic_years',
            'academic_periods', 'school_user', 'cursos'];
        $anteriores = [];
        foreach ($tablas as $tabla) {
            $anteriores[$tabla] = DB::table($tabla)->orderBy('id')->get()->toJson();
        }
        $perfiles = [
            ['students', $alumnoA, $membresiaA], ['students', $alumnoB, $membresiaOtro],
            ['profesors', $docente, $membresiaB],
        ];
        foreach ($perfiles as $indice => [$tabla, $id, $membresia]) {
            $perfiles[$indice][] = (array) DB::table($tabla)->where('id', $id)->first();
        }

        $this->migrar([
            'database/migrations/2026_12_16_000005_link_profiles_to_institutional_memberships.php',
            'database/migrations/2026_12_16_000006_constrain_institutional_profiles.php',
            'database/migrations/2026_12_16_000007_centralize_personal_identity.php',
        ]);

        foreach ($perfiles as [$tabla, $id, $membresia, $antes]) {
            $actual = (array) DB::table($tabla)->where('id', $id)->first();
            $this->assertSame($membresia, $actual['school_user_id']);
            unset($actual['school_user_id']);
            $this->assertSame($antes, $actual, $tabla);
        }
        foreach ($tablas as $tabla) {
            $this->assertSame($anteriores[$tabla], DB::table($tabla)->orderBy('id')->get()->toJson(), $tabla);
        }
        $this->assertSame('LEGACY-01', DB::table('users')->where('id', $usuario)->value('numero_documento'));
        $this->assertSame('LEGACY-02', DB::table('users')->where('id', $otroUsuario)->value('numero_documento'));
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_migracion_preserva_legacy_sin_inferir_pais_tipo_ni_modificar_ids(): void
    {
        $this->prepararEsquema('ave012_historica_identidad', '2026_12_16_000006_constrain_institutional_profiles.php');
        $this->assertFalse(Schema::hasColumn('users', 'numero_documento'));
        $this->assertTrue(Schema::hasColumn('students', 'school_user_id'));

        $usuario = $this->persona('Persona histórica', 'identidad-historica@example.test');
        $institucion = $this->institucion($usuario, 'Institución histórica');
        $membresia = $this->membresia($usuario, $institucion);
        $perfil = DB::table('students')->insertGetId([
            'user_id' => $usuario, 'school_id' => $institucion, 'school_user_id' => $membresia,
            'dni' => ' ab-0001 ', 'fecha_nacimiento' => '2000-01-01', 'direccion' => 'Direccion legacy',
        ]);
        $antes = DB::table('students')->where('id', $perfil)->first();
        $usuarioAntes = (array) DB::table('users')->where('id', $usuario)->first();
        $membresiaAntes = DB::table('school_user')->where('id', $membresia)->first();

        $this->migrar(['database/migrations/2026_12_16_000007_centralize_personal_identity.php']);

        $persona = DB::table('users')->where('id', $usuario)->first();
        $this->assertSame('AB-0001', $persona->numero_documento);
        $this->assertNull($persona->tipo_documento);
        $this->assertNull($persona->pais_documento);
        $this->assertSame('2000-01-01', $persona->fecha_nacimiento);
        $this->assertSame('Direccion legacy', $persona->direccion);
        $this->assertEquals($antes, DB::table('students')->where('id', $perfil)->first());
        $this->assertEquals($membresiaAntes, DB::table('school_user')->where('id', $membresia)->first());
        $this->assertSame($usuarioAntes, array_intersect_key((array) $persona, $usuarioAntes));
        $this->assertSame(1, DB::table('users')->count());
    }
}
