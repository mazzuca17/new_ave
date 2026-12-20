<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourses;
use App\Models\Students;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\InstitutionTestCase;

class AltaAlumnosTest extends InstitutionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->asignarRol('Alumno', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
    }

    private function datosAlta(AcademicYearCourses $cursoCiclo): array
    {
        return [
            'name' => 'Prueba', 'last_name' => 'Alumno', 'email' => uniqid('alumno-').'@example.test',
            'dni' => uniqid('dni-'), 'academic_year_course_id' => $cursoCiclo->id,
            'tipo_documento' => 'otro', 'pais_documento' => 'AR',
            'context_token' => str_repeat('a', 64),
        ];
    }

    private function cantidades(): array
    {
        $cantidades = [];
        foreach (['users', 'students', 'school_user', 'school_user_periods', 'school_user_role_periods', 'model_has_roles', 'student_enrollments'] as $tabla) {
            $cantidades[$tabla] = DB::table($tabla)->count();
        }
        return $cantidades;
    }

    public function test_alta_real_guarda_perfil_membresia_e_inscripcion_en_la_misma_institucion(): void
    {
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $datos = array_merge($this->datosAlta($cursoCiclo), [
            'anio_ingreso' => 2026, 'direccion' => 'Direccion de prueba', 'nombre_tutor' => 'Tutor de prueba',
            'contacto_emergencia' => '1112345678', 'school_id' => 999999999, 'school_user_id' => 999999999,
        ]);
        $anteriores = $this->cantidades();
        $this->post(route('school.alumnos.create'), $datos)->assertRedirect(route('school.alumnos.index'));
        $usuario = User::where('email', $datos['email'])->sole();
        $alumno = Students::where('user_id', $usuario->id)->sole();
        $this->assertSame($this->escuela->id, $usuario->school_id);
        $this->assertSame($this->escuela->id, $alumno->school_id);
        $this->assertSame($usuario->id, $alumno->membership->user_id);
        $this->assertSame($this->escuela->id, $alumno->membership->school_id);
        $this->assertSame('activa', $alumno->membership->status);
        $this->assertSame('activa', $alumno->membership->periods()->sole()->status);
        $this->assertSame('Alumno', $alumno->membership->rolePeriods()->sole()->role->name);
        $inscripcion = $alumno->inscripciones()->sole();
        $this->assertSame('cursando', $inscripcion->status);
        $this->assertSame($cursoCiclo->id, $inscripcion->academic_year_course_id);
        $this->assertSame($alumno->id, $inscripcion->student_id);
        $this->assertSame($cursoCiclo->course_id, $inscripcion->academicYearCourse->Cursos->id);
        $this->assertSame($cursoCiclo->academic_year_id, $inscripcion->academicYearCourse->AcademicYear->id);
        $this->assertEquals(2026, $alumno->anio_ingreso);
        $this->assertSame('Direccion de prueba', $alumno->direccion);
        $this->assertSame('Tutor de prueba', $alumno->nombre_tutor);
        $this->assertSame('1112345678', $alumno->contacto_emergencia);
        foreach ($this->cantidades() as $tabla => $cantidad) { $this->assertSame($anteriores[$tabla] + 1, $cantidad, $tabla); }
    }

    public function test_eleccion_de_ciclo_es_explicita_aunque_el_curso_tenga_otro_ciclo(): void
    {
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $otroCursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $elegido = AcademicYearCourses::create(['course_id' => $cursoCiclo->course_id, 'academic_year_id' => $otroCursoCiclo->academic_year_id]);
        $datos = $this->datosAlta($elegido);
        $this->postJson(route('school.alumnos.create'), $datos)->assertRedirect(route('school.alumnos.index'));
        $alumno = Students::whereHas('user', function ($query) use ($datos) { $query->where('email', $datos['email']); })->sole();
        $this->assertSame($elegido->id, $alumno->inscripciones()->sole()->academic_year_course_id);
        $this->assertNull($alumno->fecha_nacimiento);
        $this->assertNull($alumno->anio_ingreso);
        $this->assertSame(0, $alumno->inscripciones()->where('academic_year_course_id', $cursoCiclo->id)->count());
    }

    public function test_formulario_solo_ofrece_parejas_institucionales_y_no_campos_legacy(): void
    {
        $valido = $this->crearCursoCiclo($this->escuela->id);
        $otra = $this->segundaInstitucion();
        $ajeno = $this->crearCursoCiclo($otra->school_id);
        $cicloAjeno = $this->crearCursoCiclo($this->escuela->id, $otra->school_id);
        $cursoAjeno = $this->crearCursoCiclo($otra->school_id, $this->escuela->id);
        $respuesta = $this->get(route('school.alumnos.new'))->assertOk()
            ->assertSee('name="academic_year_course_id"', false)
            ->assertSee($valido->Cursos->name)->assertSee($valido->AcademicYear->name)
            ->assertDontSee('name="condition"', false)->assertDontSee('name="estado_matricula"', false)
            ->assertDontSee('name="curso_id"', false);
        foreach ([$ajeno, $cicloAjeno, $cursoAjeno] as $invalido) {
            $respuesta->assertDontSee('<option value="'.$invalido->id.'"', false);
        }
    }

    public function test_rechaza_curso_ciclo_ajenos_y_parejas_cruzadas_sin_registros_parciales(): void
    {
        $otra = $this->segundaInstitucion();
        $invalidos = [
            $this->crearCursoCiclo($otra->school_id),
            $this->crearCursoCiclo($this->escuela->id, $otra->school_id),
            $this->crearCursoCiclo($otra->school_id, $this->escuela->id),
        ];
        $anteriores = $this->cantidades();
        foreach ($invalidos as $invalido) {
            $this->postJson(route('school.alumnos.create'), $this->datosAlta($invalido))
                ->assertStatus(422)->assertJsonValidationErrors('academic_year_course_id');
            $this->assertSame($anteriores, $this->cantidades());
        }
    }

    public function test_rechaza_referencia_ausente_inexistente_o_malformada(): void
    {
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $anteriores = $this->cantidades();
        foreach ([null, 999999999, 'invalido', [$cursoCiclo->id]] as $referencia) {
            $datos = $this->datosAlta($cursoCiclo);
            $datos['academic_year_course_id'] = $referencia;
            $this->postJson(route('school.alumnos.create'), $datos)->assertStatus(422)->assertJsonValidationErrors('academic_year_course_id');
            $this->assertSame($anteriores, $this->cantidades());
        }
    }

    public function test_no_convierte_valores_legacy_ni_acepta_estado_inicial_del_cliente(): void
    {
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $anteriores = $this->cantidades();
        foreach (['condition' => 'finales', 'estado_matricula' => 'preinscrito', 'curso_id' => $cursoCiclo->course_id] as $campo => $valor) {
            $this->postJson(route('school.alumnos.create'), array_merge($this->datosAlta($cursoCiclo), [$campo => $valor]))
                ->assertStatus(422)->assertJsonValidationErrors($campo);
            $this->assertSame($anteriores, $this->cantidades());
        }
        $datos = array_merge($this->datosAlta($cursoCiclo), ['status' => 'aprobado']);
        $this->postJson(route('school.alumnos.create'), $datos)->assertRedirect();
        $alumno = Students::whereHas('user', function ($query) use ($datos) { $query->where('email', $datos['email']); })->sole();
        $this->assertSame('cursando', $alumno->inscripciones()->sole()->status);
    }

    public function test_contexto_invalido_no_crea_alumno_ni_inscripcion(): void
    {
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $anteriores = $this->cantidades();
        foreach ([null, 'obsoleto'] as $token) {
            $datos = $this->datosAlta($cursoCiclo);
            $datos['context_token'] = $token;
            $this->postJson(route('school.alumnos.create'), $datos)->assertStatus(409);
            $this->assertSame($anteriores, $this->cantidades());
        }
    }
}
