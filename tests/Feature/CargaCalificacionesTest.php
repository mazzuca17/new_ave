<?php

namespace Tests\Feature;

use App\Models\GradingSchemes;
use Illuminate\Support\Facades\DB;
use Tests\InstitutionTestCase;

class CargaCalificacionesTest extends InstitutionTestCase
{
    private $datos;
    private $alumno;
    private $esquema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $institucion = $this->escuela->id;
        $curso = $this->crearCursoCiclo($institucion);
        $materia = DB::table('materias')->insertGetId([
            'school_id' => $institucion, 'curso_id' => $curso->course_id, 'nombre' => 'Matemática', 'code_materia' => 'MAT',
        ]);
        $docente = \App\Models\Profesors::create([
            'user_id' => $this->usuario->id, 'school_id' => $institucion, 'school_user_id' => $this->membresia->id,
        ]);
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia]);
        $alumno = \App\Models\User::create([
            'name' => 'Estudiante de prueba', 'email' => uniqid('alumno-').'@example.test', 'password' => bcrypt('clave-de-prueba'),
        ]);
        $membresia = \App\Models\SchoolUser::create([
            'user_id' => $alumno->id, 'school_id' => $institucion, 'status' => \App\Models\SchoolUser::ESTADO_ACTIVA,
        ]);
        $this->alumno = DB::table('students')->insertGetId([
            'user_id' => $alumno->id, 'school_id' => $institucion, 'school_user_id' => $membresia->id,
        ]);
        DB::table('student_enrollments')->insert([
            'academic_year_course_id' => $curso->id, 'student_id' => $this->alumno, 'status' => 'cursando',
        ]);
        $this->datos = $this->camposContexto() + [
            'materia_ciclo' => DB::table('subject_academic_courses')->insertGetId([
                'academic_year_course_id' => $curso->id, 'materia_id' => $materia,
            ]),
            'periodo' => DB::table('academic_periods')->insertGetId([
                'academic_years_id' => $curso->academic_year_id, 'name' => 'Primero', 'type' => 'personalizado',
                'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'orden' => 1,
            ]),
        ];
        $this->esquema = new GradingSchemes([
            'name' => 'Numérico', 'activo' => true, 'use_letter_range' => false, 'min_grade' => 0, 'max_grade' => 10,
            'modalidad' => 'ponderado', 'ponderaciones' => [['nombre' => 'Trabajo', 'porcentaje' => 100]],
        ]);
        $this->esquema->school_id = $institucion;
        $this->esquema->save();
    }

    private function evaluacion($nombre)
    {
        return $this->postJson('/docente/calificaciones/evaluaciones', $this->datos + [
            'esquema' => $this->esquema->id, 'nombre' => $nombre, 'criterio' => 'Trabajo',
        ])->assertCreated()->json('id');
    }

    private function guardar(array $notas)
    {
        return $this->postJson('/docente/calificaciones', $this->datos + ['notas' => $notas]);
    }

    private function nota($evaluacion, $valor, $version = 0)
    {
        return ['alumno' => $this->alumno, 'evaluacion' => $evaluacion, 'valor' => $valor, 'version' => $version];
    }

    public function test_planilla_atomica_y_edicion_con_control_de_version(): void
    {
        $primera = $this->evaluacion('Uno');
        $segunda = $this->evaluacion('Dos');
        $uno = $this->nota($primera, '0') + ['observaciones' => 'Revisar'];
        $dos = $this->nota($segunda, '8,25');
        foreach (['', '11', '1.123'] as $valor) {
            $this->guardar([$uno, $this->nota($segunda, $valor)])->assertStatus(422)->assertJsonValidationErrors('notas.1.valor');
        }
        $this->guardar([$uno, $uno])->assertStatus(422);
        $this->assertDatabaseMissing('grades', ['evaluacion_id' => $primera]);
        $this->guardar([$uno, $dos])->assertOk()->assertJsonPath("versiones.{$this->alumno}-$primera", 1);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $segunda, 'grade_value' => 8.25]);
        $this->guardar([$this->nota($primera, '4', 1), $dos])->assertStatus(409);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $primera, 'grade_value' => 0, 'version' => 1]);
        $this->guardar([$this->nota($primera, '9', 1)])->assertOk();
        $this->guardar([$this->nota($primera, '3', 1)])->assertStatus(409);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $primera, 'grade_value' => 9, 'observations' => 'Revisar', 'version' => 2]);
        $this->assertSame(1, DB::table('grades')->where('evaluacion_id', $primera)->count());
        $this->get('/docente/calificaciones?'.http_build_query($this->datos))->assertOk()->assertSee('Matemática');
    }

    public function test_concepto_individual_sin_equivalencia(): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        $this->esquema->detalles()->create(['valor' => 'B', 'label' => 'Bien', 'status' => 'activo']);
        $id = $this->evaluacion('Conceptual');
        $this->guardar([$this->nota($id, '8')])->assertStatus(422);
        $this->guardar([$this->nota($id, 'B')])->assertOk();
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $id, 'concepto' => 'B', 'grade_value' => null]);
    }

    public function test_aislamiento_y_conservacion_de_notas_historicas(): void
    {
        DB::table('grades')->insert([
            'student_id' => $this->alumno, 'academic_period_id' => $this->datos['periodo'],
            'academic_year_course_materia_id' => $this->datos['materia_ciclo'], 'grade_value' => 5, 'observations' => 'Histórica',
        ]);
        $this->guardar([$this->nota($this->evaluacion('Uno'), '8')])->assertOk();
        $this->assertDatabaseHas('grades', ['student_id' => $this->alumno, 'evaluacion_id' => null, 'grade_value' => 5]);
        $otra = $this->segundaInstitucion();
        $rol = $this->asignarRol('Docente', $otra);
        $this->datos['context_school_id'] = $otra->school_id;
        $this->datos['context_role_id'] = $rol->id;
        $this->withSession($this->contexto($rol, $otra))
            ->get('/docente/calificaciones?'.http_build_query($this->datos))->assertNotFound();
    }

    public function test_restricciones_de_matricula_asignacion_y_rol(): void
    {
        $nota = $this->nota($this->evaluacion('Uno'), '7');
        $this->guardar([array_replace($nota, ['alumno' => $this->alumno + 1])])->assertForbidden();
        DB::table('subject_teacher')->where('subject_courses_id', DB::table('subject_academic_courses')
            ->where('id', $this->datos['materia_ciclo'])->value('materia_id'))->update(['finalizada_at' => now()]);
        $this->guardar([$nota])->assertNotFound();
        $rol = $this->asignarRol('Padre', $this->membresia);
        $this->withSession($this->contexto($rol))->get('/docente/calificaciones')->assertForbidden();
    }
}
