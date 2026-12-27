<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourses;
use App\Models\Materias;
use App\Models\Profesors;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class CorreccionesAve01307Test extends InstitutionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'Alumno', 'team_id' => 0, 'guard_name' => 'web']);
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
    }

    public static function altas(): array
    {
        return [['alumnos'], ['docentes']];
    }

    /** @dataProvider altas */
    public function test_cuenta_nueva_establece_clave_personal_mediante_restablecimiento(string $tipo): void
    {
        Notification::fake();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $datos = ['name' => 'QA', 'last_name' => 'Cuenta', 'email' => uniqid('qa-').'@example.test',
            'numero_documento' => uniqid('QA-'), 'tipo_documento' => 'otro', 'pais_documento' => 'AR',
            'academic_year_course_id' => $curso->id, 'context_token' => str_repeat('a', 64)];
        $anteriores = User::pluck('password', 'id')->all();
        $this->post(route('school.'.$tipo.'.create'), $datos)->assertRedirect(route('school.'.$tipo.'.index'));
        $cuenta = User::where('email', $datos['email'])->sole();
        $this->assertFalse(Hash::check('Soporte2011', $cuenta->password));
        $this->assertFalse(Auth::validate(['email' => $cuenta->email, 'password' => 'Soporte2011']));
        Notification::assertNothingSent();
        Auth::logout();
        $this->post(route('login'), ['email' => $cuenta->email, 'password' => 'Soporte2011'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('password.email'), ['email' => $cuenta->email])->assertSessionHas('status');
        $token = null;
        Notification::assertSentTo($cuenta, ResetPassword::class, function ($aviso) use (&$token) {
            $token = $aviso->token;
            return true;
        });
        $this->assertNotNull($token);
        $this->post(route('password.update'), ['email' => $cuenta->email, 'token' => $token,
            'password' => 'Personal-QA-2026!', 'password_confirmation' => 'Personal-QA-2026!'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Personal-QA-2026!', $cuenta->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($cuenta, $token));
        foreach ($anteriores as $id => $hash) { $this->assertSame($hash, User::findOrFail($id)->password); }
    }

    private function docente(): Profesors
    {
        return Profesors::create(['school_user_id' => $this->membresia->id,
            'user_id' => $this->usuario->id, 'school_id' => $this->escuela->id]);
    }

    private function materia(AcademicYearCourses $curso): Materias
    {
        return Materias::create(['school_id' => $curso->Cursos->school_id, 'curso_id' => $curso->course_id,
            'code_materia' => 'QA', 'nombre' => uniqid('Materia-')]);
    }

    public function test_relacion_docente_usa_clave_real_y_filtra_cruces_en_carga_individual_y_anticipada(): void
    {
        $docente = $this->docente();
        $otra = $this->segundaInstitucion();
        $otro = Profesors::create(['school_user_id' => $otra->id, 'user_id' => $otra->user_id, 'school_id' => $otra->school_id]);
        $local = $this->materia($this->crearCursoCiclo($this->escuela->id));
        $ajena = $this->materia($this->crearCursoCiclo($otra->school_id));
        $finalizada = $this->materia($this->crearCursoCiclo($this->escuela->id));
        $pivote = max($local->id, $ajena->id, $docente->id, $otro->id) + 1000;
        foreach ([[$docente, $local, null], [$docente, $ajena, null], [$otro, $ajena, null], [$otro, $local, null], [$docente, $finalizada, now()]] as $i => [$prof, $materia, $fin]) {
            DB::table('subject_teacher')->insert(['id' => $pivote + $i, 'teacher_id' => $prof->id,
                'subject_courses_id' => $materia->id, 'finalizada_at' => $fin]);
        }
        $this->assertNotEquals($pivote, $local->id);
        $this->assertSame([$local->id], $docente->subjects->modelKeys());
        $cargados = Profesors::with('subjects')->whereIn('id', [$docente->id, $otro->id])->get()->keyBy('id');
        $this->assertSame([$local->id], $cargados[$docente->id]->subjects->modelKeys());
        $this->assertSame([$ajena->id], $cargados[$otro->id]->subjects->modelKeys());
        $this->getJson(route('school.docentes.data'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('data.0.count_materias', 1)->assertDontSee($ajena->nombre);
    }

    private function cantidades(): array
    {
        return collect(['materias', 'subject_academic_courses', 'subject_schedules', 'subject_teacher'])
            ->mapWithKeys(function ($tabla) { return [$tabla => DB::table($tabla)->count()]; })->all();
    }

    public function test_alta_materia_rechaza_curso_ciclo_orientacion_y_docente_ajenos_sin_cambios_parciales(): void
    {
        $docente = $this->docente();
        $local = $this->crearCursoCiclo($this->escuela->id);
        $otra = $this->segundaInstitucion();
        $ajeno = $this->crearCursoCiclo($otra->school_id);
        $docenteAjeno = Profesors::create(['school_user_id' => $otra->id, 'user_id' => $otra->user_id, 'school_id' => $otra->school_id]);
        $mixto = $this->crearCursoCiclo($this->escuela->id, $otra->school_id);
        $datos = ['name' => 'QA materia', 'curso_id' => $local->course_id, 'academic_year_course_id' => $local->id,
            'teachers' => [$docente->id], 'schedules' => [['day' => 'Lunes', 'from' => '08:00', 'to' => '09:00']],
            'context_token' => str_repeat('a', 64)];
        foreach ([['curso_id' => $ajeno->course_id], ['academic_year_course_id' => $ajeno->id],
            ['curso_id' => $mixto->course_id, 'academic_year_course_id' => $mixto->id],
            ['teachers' => [$docenteAjeno->id]], ['teachers' => [999999999]]] as $cambio) {
            $antes = $this->cantidades();
            $this->post(route('school.materias.store'), array_merge($datos, $cambio))->assertSessionHasErrors();
            $this->assertSame($antes, $this->cantidades());
        }
        DB::table('cursos')->where('id', $local->course_id)->update(['orientation' => $ajeno->Cursos->orientation]);
        $antes = $this->cantidades();
        $this->post(route('school.materias.store'), $datos)->assertSessionHasErrors('curso_id');
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_alta_materia_exige_ciclo_explicito_si_hay_varios_y_guarda_el_elegido(): void
    {
        $docente = $this->docente();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $otro = $this->crearCursoCiclo($this->escuela->id);
        $elegido = AcademicYearCourses::create(['course_id' => $curso->course_id, 'academic_year_id' => $otro->academic_year_id]);
        $datos = ['name' => 'QA materia válida', 'curso_id' => $curso->course_id, 'teachers' => [$docente->id],
            'schedules' => [['day' => 'Lunes', 'from' => '08:00', 'to' => '09:00']], 'context_token' => str_repeat('a', 64)];
        $antes = $this->cantidades();
        $this->post(route('school.materias.store'), $datos)->assertSessionHasErrors('academic_year_course_id');
        $this->assertSame($antes, $this->cantidades());
        $this->flushSession();
        $colegio = $this->membresia->rolePeriods()->with('role')->get()->firstWhere('role.name', 'Colegio')->role;
        $this->withSession($this->contexto($colegio));
        $this->post(route('school.materias.store'), $datos + ['academic_year_course_id' => $elegido->id])->assertSessionHas('success');
        $materia = Materias::where('nombre', $datos['name'])->sole();
        $this->assertDatabaseHas('subject_academic_courses', ['materia_id' => $materia->id, 'academic_year_course_id' => $elegido->id]);
        $this->assertDatabaseHas('subject_teacher', ['subject_courses_id' => $materia->id, 'teacher_id' => $docente->id]);
    }
}
