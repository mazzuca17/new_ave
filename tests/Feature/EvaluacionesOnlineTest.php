<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\InstitutionTestCase;

class EvaluacionesOnlineTest extends InstitutionTestCase
{
    private $datos;
    private $alumno;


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
        $this->alumno = \App\Models\Students::create([
            'user_id' => $alumno->id, 'school_id' => $institucion, 'school_user_id' => $membresia->id,
        ])->id;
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

        $this->datos += [
            'titulo' => 'Fracciones', 'intentos' => 2, 'mezclar_preguntas' => 1, 'mezclar_opciones' => 0,
            'resultados' => 1, 'correctas' => 0, 'apertura' => '2026-03-01T08:00', 'cierre' => '2099-03-02T08:00',
            'cuestionario' => json_encode([['enunciado' => 'Mitad de cuatro', 'puntaje' => 1.5, 'opciones' => ['Uno', 'Dos'], 'correcta' => 1]]),
        ];
    }

    public function test_publicacion_versiones_y_cierre()
    {
        $ruta = '/docente/evaluaciones-online';
        $this->get($ruta)->assertOk();
        $this->post($ruta, ['id' => '', 'version' => '', 'cuestionario' => '[]'] + $this->datos)->assertSessionHasNoErrors();
        $id = DB::table('evaluaciones_online')->where('usuario_id', $this->usuario->id)->value('id');
        $estado = $this->datos + ['version' => 1, 'estado' => 'Publicada'];
        $this->post("$ruta/$id/estado", $estado)->assertSessionHasErrors('preguntas');
        $this->post($ruta, $this->datos + compact('id') + ['version' => 1])->assertSessionHasNoErrors();
        $this->post("$ruta/$id/estado", $estado)->assertStatus(409);
        $estado['version'] = 2;
        $this->post("$ruta/$id/estado", $estado)->assertSessionHasNoErrors();
        $this->get($ruta)->assertOk()->assertSee('Fracciones')->assertSee('Publicada');
        $this->post($ruta, $this->datos + compact('id') + ['version' => 2])->assertStatus(409);
        foreach (['Cerrada', 'Archivada'] as $nuevoEstado) {
            $estado['estado'] = $nuevoEstado;
            $this->post("$ruta/$id/estado", $estado)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('evaluaciones_online', compact('id') + ['estado' => 'Archivada', 'version' => 2]);
        $this->assertSame(2, DB::table('versiones_evaluaciones_online')->where('evaluacion_id', $id)->count());
    }

    public function test_validaciones_y_asignacion()
    {
        $ruta = '/docente/evaluaciones-online';
        $this->post($ruta, ['cuestionario' => '[{"opciones":["A","B"],"correcta":2}]'] + $this->datos)->assertSessionHasErrors('correcta');
        $this->post($ruta, ['cierre' => '2025-01-01T08:00'] + $this->datos)->assertSessionHasErrors('cierre');
        $this->post($ruta, $this->datos)->assertSessionHasNoErrors();
        $id = DB::table('evaluaciones_online')->where('usuario_id', $this->usuario->id)->value('id');
        DB::table('student_enrollments')->where('student_id', $this->alumno)->delete();
        $this->post("$ruta/$id/estado", $this->datos + ['version' => 1, 'estado' => 'Publicada'])->assertSessionHasErrors('matricula');
        DB::table('subject_teacher')->where('teacher_id', DB::table('profesors')->where('user_id', $this->usuario->id)->value('id'))->delete();
        $this->get($ruta)->assertOk()->assertDontSee('Fracciones');
        $this->post($ruta, $this->datos)->assertNotFound();
    }
}
