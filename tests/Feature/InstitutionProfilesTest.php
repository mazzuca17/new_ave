<?php

namespace Tests\Feature;

use App\Models\Profesors;
use App\Models\AcademicYearCourseStudent;
use App\Models\SchoolUser;
use App\Models\Students;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\InstitutionTestCase;

class InstitutionProfilesTest extends InstitutionTestCase
{
    private function perfil(string $clase, ?SchoolUser $membresia = null, array $datos = [])
    {
        $membresia = $membresia ?: $this->membresia;
        return $clase::create(array_merge([
            'school_user_id' => $membresia->id, 'user_id' => $membresia->user_id,
            'school_id' => $membresia->school_id, 'dni' => $membresia->user->numero_documento,
        ], $datos));
    }

    public static function tiposDePerfil(): array
    {
        return ['academico' => [Students::class, 'students'], 'laboral' => [Profesors::class, 'profesors']];
    }

    public function test_esquema_actual_preserva_ids_y_registros_historicos_al_consultar_vinculos(): void
    {
        $this->comprobarVinculacion(false);
    }

    private function comprobarVinculacion(bool $historica): void
    {
        $otra = $this->segundaInstitucion();
        $nullable = DB::selectOne('SHOW COLUMNS FROM students WHERE Field = ?', ['school_user_id'])->Null === 'YES';
        $alumno = $this->perfil(Students::class, null, ['school_user_id' => $nullable ? null : $this->membresia->id]);
        $otroAlumno = $this->perfil(Students::class, $otra, ['school_user_id' => $nullable ? null : $otra->id]);
        $docente = $this->perfil(Profesors::class, null, ['school_user_id' => $nullable ? null : $this->membresia->id]);
        if ($nullable) {
            $this->assertNull($alumno->school_user_id);
            $this->assertNull($docente->school_user_id);
        }
        $orientacion = DB::table('orientacion_cursos')->insertGetId(['name' => 'Prueba', 'school_id' => $this->escuela->id]);
        $curso = DB::table('cursos')->insertGetId([
            'name' => uniqid('curso-'), 'level' => 'Prueba', 'school_id' => $this->escuela->id, 'orientation' => $orientacion,
        ]);
        $ciclo = DB::table('academic_years')->insertGetId([
            'school_id' => $this->escuela->id, 'name' => '2026', 'start_date' => '2026-03-01', 'end_date' => '2026-12-31', 'status' => 1,
        ]);
        $cursoCiclo = DB::table('academic_year_courses')->insertGetId(['academic_year_id' => $ciclo, 'course_id' => $curso]);
        $inscripcion = DB::table('student_enrollments')->insertGetId(['student_id' => $alumno->id, 'academic_year_course_id' => $cursoCiclo, 'status' => 'cursando']);
        $materia = DB::table('materias')->insertGetId(['school_id' => $this->escuela->id, 'curso_id' => $curso, 'code_materia' => 'PRUEBA', 'nombre' => 'Prueba']);
        $materiaCiclo = DB::table('subject_academic_courses')->insertGetId(['academic_year_course_id' => $cursoCiclo, 'materia_id' => $materia]);
        DB::table('notas_materias')->insert(['student_enrollment_id' => $inscripcion, 'subject_course_id' => $materia, 'grade' => 8, 'term' => '1']);
        DB::table('grades')->insert(['student_id' => $alumno->id, 'academic_year_course_materia_id' => $materiaCiclo, 'academic_period_id' => 1, 'grade_value' => 8, 'observations' => 'Prueba']);
        DB::table('attendance_records')->insert(['student_enrollment_id' => $inscripcion, 'subject_course_id' => $materia, 'date' => '2026-12-16', 'status' => 'presente']);
        DB::table('attendances')->insert(['student_id' => $this->usuario->id, 'date' => '2026-12-16', 'status' => 'Presente']);
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia]);
        DB::table('subject_schedules')->insert(['subject_course_id' => $materia, 'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);
        $tablas = ['student_enrollments', 'notas_materias', 'grades', 'attendance_records', 'attendances', 'subject_teacher', 'subject_schedules', 'materias', 'academic_year_courses', 'academic_years'];
        $anteriores = [];
        foreach ($tablas as $tabla) {
            $anteriores[$tabla] = DB::table($tabla)->orderBy('id')->get()->toJson();
        }
        $datosAlumno = $alumno->getAttributes();
        $datosDocente = $docente->getAttributes();
        unset($datosAlumno['school_user_id'], $datosDocente['school_user_id']);
        if ($historica) {
            $migracion = require database_path('migrations/2026_12_16_000005_link_profiles_to_institutional_memberships.php');
            $migracion->up();
            $identidad = require database_path('migrations/2026_12_16_000007_centralize_personal_identity.php');
            $identidad->up();
        }
        $this->assertTrue($alumno->fresh()->membership->is($this->membresia));
        $this->assertTrue($otroAlumno->fresh()->membership->is($otra));
        $this->assertTrue($docente->fresh()->membership->is($this->membresia));
        $this->assertTrue($docente->fresh()->subjects->contains('id', $materia));
        $this->assertSame($this->membresia->id, $alumno->fresh()->school_user_id);
        $this->assertSame($otra->id, $otroAlumno->fresh()->school_user_id);
        $this->assertSame($this->membresia->id, $docente->fresh()->school_user_id);
        foreach ($datosAlumno as $campo => $valor) { $this->assertEquals($valor, $alumno->fresh()->getAttributes()[$campo]); }
        foreach ($datosDocente as $campo => $valor) { $this->assertEquals($valor, $docente->fresh()->getAttributes()[$campo]); }
        foreach ($tablas as $tabla) { $this->assertSame($anteriores[$tabla], DB::table($tabla)->orderBy('id')->get()->toJson(), $tabla); }
    }

    public function test_transformacion_historica_de_perfiles_requiere_esquema_anterior(): void
    {
        $this->markTestSkipped('La transformación de perfiles sin membresía y centralización de identidad requiere el esquema anterior a 000005/000007. No se repiten migraciones aplicadas en ave.');
        $this->comprobarVinculacion(true);
    }

    public function test_membresia_admite_perfil_academico_y_laboral_con_relaciones_correctas(): void
    {
        $alumno = $this->perfil(Students::class);
        $docente = $this->perfil(Profesors::class);
        $this->assertTrue($alumno->membership->is($this->membresia));
        $this->assertTrue($docente->membership->is($this->membresia));
        $this->assertTrue($this->membresia->student->is($alumno));
        $this->assertTrue($this->membresia->docente->is($docente));
        $this->assertTrue($alumno->user->is($this->usuario));
        $this->assertTrue($docente->school->is($this->escuela));
    }

    /** @dataProvider tiposDePerfil */
    public function test_unicidad_por_membresia(string $clase, string $tabla): void
    {
        $perfil = $this->perfil($clase);
        try {
            $this->perfil($clase);
            $this->fail('Se acepto un perfil duplicado.');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1]);
        }
        $this->assertDatabaseHas($tabla, ['id' => $perfil->id, 'school_user_id' => $this->membresia->id]);
        $this->assertSame(1, $clase::where('school_user_id', $this->membresia->id)->count());
    }

    /** @dataProvider tiposDePerfil */
    public function test_sql_rechaza_inconsistencias_institucionales(string $clase, string $tabla): void
    {
        $otra = $this->segundaInstitucion();
        $otroUsuario = User::create(['name' => 'Prueba', 'email' => uniqid('otro-').'@example.test', 'password' => bcrypt('prueba')]);
        foreach ([['school_id' => $otra->school_id], ['user_id' => $otroUsuario->id], ['school_user_id' => 999999999]] as $cambio) {
            try {
                DB::table($tabla)->insert(array_merge([
                    'school_user_id' => $this->membresia->id, 'user_id' => $this->usuario->id,
                    'school_id' => $this->escuela->id, 'dni' => uniqid('invalido-'),
                ], $cambio));
                $this->fail('Se acepto una referencia inconsistente.');
            } catch (QueryException $e) {
                $this->assertSame(1452, $e->errorInfo[1]);
            }
        }
        $this->assertSame(0, $clase::where('school_user_id', $this->membresia->id)->count());
    }

    /** @dataProvider tiposDePerfil */
    public function test_perfil_exige_membresia_y_fk_restrict(string $clase, string $tabla): void
    {
        $restriccion = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('CONSTRAINT_NAME', $tabla.'_membership_consistency_foreign')->first();
        $this->assertSame('RESTRICT', $restriccion->DELETE_RULE);
        $this->assertSame('RESTRICT', $restriccion->UPDATE_RULE);
        $this->expectException(QueryException::class);
        $this->perfil($clase, null, ['school_user_id' => null]);
    }

    public function test_relaciones_de_usuario_no_eligen_otro_perfil_institucional(): void
    {
        $alumno = $this->perfil(Students::class);
        $docente = $this->perfil(Profesors::class);
        $otra = $this->segundaInstitucion();
        $this->perfil(Students::class, $otra);
        $this->perfil(Profesors::class, $otra);
        $this->assertCount(2, $this->usuario->students);
        $this->assertCount(2, $this->usuario->profesors);
        $this->assertNull($this->usuario->student);
        $this->assertNull($this->usuario->docente);
        Route::get('/_pruebas/perfiles', function () {
            return response()->json(['student' => auth()->user()->fresh()->student->id, 'docente' => auth()->user()->fresh()->docente->id]);
        })->middleware(['web', 'auth', 'institution', 'context']);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->getJson('/_pruebas/perfiles')->assertOk()->assertExactJson(['student' => $alumno->id, 'docente' => $docente->id]);
    }

    public function test_alta_docente_transaccional_deriva_membresia_del_contexto_validado(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $email = uniqid('alta-docente-').'@example.test';
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $this->post(route('school.docentes.create'), array_merge($this->datosAlta($email), [
            'school_user_id' => 999999999, 'school_id' => 999999999,
        ]))->assertRedirect(route('school.docentes.index'));
        $usuario = User::where('email', $email)->sole();
        $perfil = Profesors::where('user_id', $usuario->id)->sole();
        $this->assertSame($this->escuela->id, $perfil->school_id);
        $this->assertSame($usuario->id, $perfil->membership->user_id);
        $this->assertSame($this->escuela->id, $perfil->membership->school_id);
        $this->assertSame(1, $perfil->membership->periods()->count());
        $this->assertSame($this->rol->id, $perfil->membership->rolePeriods()->sole()->role_id);
    }

    private function datosAlta(string $email): array
    {
        return [
            'name' => 'Prueba', 'last_name' => 'Alta', 'email' => $email, 'dni' => uniqid('dni-'),
            'tipo_documento' => 'otro', 'pais_documento' => 'AR',
            'fecha_nacimiento' => null, 'genero' => null, 'direccion' => null, 'telefono' => null, 'nacionalidad' => null,
            'context_token' => str_repeat('a', 64),
            'nombre_tutor' => null, 'telefono_tutor' => null, 'alergias' => null, 'seguro_medico' => null, 'contacto_emergencia' => null,
            'curso_id' => 1, 'condition' => 'regular',
        ];
    }

    public function test_falla_de_perfil_revierte_cuenta_membresia_roles_y_periodos(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $tablas = ['users', 'school_user', 'school_user_periods', 'school_user_role_periods', 'model_has_roles', 'profesors'];
        $cantidades = [];
        foreach ($tablas as $tabla) { $cantidades[$tabla] = DB::table($tabla)->count(); }
        Event::listen('eloquent.creating: '.Profesors::class, function () { throw new \RuntimeException('Falla de perfil simulada.'); });
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio))->withoutExceptionHandling();
        try {
            $this->post(route('school.docentes.create'), $this->datosAlta(uniqid('falla-').'@example.test'));
            $this->fail('La falla de perfil no se propago.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Falla de perfil simulada.', $e->getMessage());
        }
        foreach ($cantidades as $tabla => $cantidad) { $this->assertSame($cantidad, DB::table($tabla)->count(), $tabla); }
    }

    public function test_falla_de_inscripcion_del_alumno_no_deja_registros_parciales(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->asignarRol('Alumno', $this->membresia);
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $tablas = ['users', 'students', 'school_user', 'school_user_periods', 'school_user_role_periods', 'model_has_roles', 'student_enrollments'];
        $cantidades = [];
        foreach ($tablas as $tabla) { $cantidades[$tabla] = DB::table($tabla)->count(); }
        $datos = $this->datosAlta(uniqid('alumno-').'@example.test');
        unset($datos['curso_id'], $datos['condition']);
        $datos['academic_year_course_id'] = $cursoCiclo->id;
        Event::listen('eloquent.creating: '.AcademicYearCourseStudent::class, function () {
            throw new \RuntimeException('Falla de inscripcion simulada.');
        });
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio))->withoutExceptionHandling();
        try {
            $this->post(route('school.alumnos.create'), $datos);
            $this->fail('La falla de inscripcion no se propago.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Falla de inscripcion simulada.', $e->getMessage());
        }
        foreach ($cantidades as $tabla => $cantidad) { $this->assertSame($cantidad, DB::table($tabla)->count(), $tabla); }
    }

    public function test_documento_compartido_no_duplica_identidad_y_email_no_vincula_cuentas(): void
    {
        $perfil = $this->perfil(Profesors::class);
        $otra = $this->segundaInstitucion();
        $segundo = $this->perfil(Profesors::class, $otra, ['dni' => $perfil->dni]);
        $this->assertSame($perfil->dni, $segundo->dni);
        $this->assertSame($perfil->user_id, $segundo->user_id);
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $this->postJson(route('school.docentes.create'), $this->datosAlta($this->usuario->email))->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(2, $this->usuario->profesors()->count());
    }
}
