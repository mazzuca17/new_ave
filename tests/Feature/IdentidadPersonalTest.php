<?php

namespace Tests\Feature;

use App\Models\Profesors;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\InstitutionTestCase;

class IdentidadPersonalTest extends InstitutionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->asignarRol('Alumno', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
    }

    private function persona(array $datos = []): User
    {
        return User::create(array_merge([
            'name' => 'Persona compartida', 'last_name' => 'Prueba', 'email' => uniqid('persona-').'@example.test',
            'password' => bcrypt('clave-personal'), 'numero_documento' => strtoupper(uniqid('DOC-')),
            'tipo_documento' => 'pasaporte', 'pais_documento' => 'UY', 'fecha_nacimiento' => '2001-04-13',
            'direccion' => 'Direccion global', 'telefono' => '1112345678', 'nacionalidad' => 'Uruguaya', 'genero' => 'otro',
        ], $datos))->fresh();
    }

    private function perfil(User $persona, string $clase = Students::class, ?int $schoolId = null)
    {
        $schoolId = $schoolId ?: $this->escuela->id;
        $membresia = SchoolUser::firstOrCreate(['user_id' => $persona->id, 'school_id' => $schoolId], ['status' => 'activa']);
        if (!$membresia->periods()->exists()) { SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]); }
        return $clase::create(['school_user_id' => $membresia->id, 'user_id' => $persona->id, 'school_id' => $schoolId]);
    }

    private function datosAlta(array $datos = []): array
    {
        return array_merge([
            'name' => 'Persona nueva', 'last_name' => 'Prueba', 'email' => uniqid('alta-').'@example.test',
            'numero_documento' => strtoupper(uniqid('NUEVO-')), 'tipo_documento' => 'pasaporte', 'pais_documento' => 'UY',
            'academic_year_course_id' => $this->crearCursoCiclo($this->escuela->id)->id,
            'context_token' => str_repeat('a', 64),
        ], $datos);
    }

    public function test_una_identidad_alimenta_perfiles_academicos_y_laborales_en_varias_instituciones(): void
    {
        $persona = $this->persona();
        $alumno = $this->perfil($persona);
        $docente = $this->perfil($persona, Profesors::class);
        $otra = $this->segundaInstitucion();
        $otroPerfil = $this->perfil($persona, Students::class, $otra->school_id);
        foreach ([$alumno, $docente, $otroPerfil] as $perfil) {
            $this->assertSame($persona->numero_documento, $perfil->dni);
            $this->assertSame($persona->fecha_nacimiento, $perfil->fecha_nacimiento);
            $this->assertSame('Direccion global', $perfil->direccion);
            $this->assertNull($perfil->getRawOriginal('dni'));
            $this->assertNull($perfil->getRawOriginal('direccion'));
        }
        $persona->update(['direccion' => 'Direccion actualizada']);
        foreach ([$alumno, $docente, $otroPerfil] as $perfil) { $this->assertSame('Direccion actualizada', $perfil->fresh()->direccion); }
        $this->assertSame(1, User::where('numero_documento', $persona->numero_documento)->count());
        $this->assertSame(2, $persona->memberships()->count());
    }

    public function test_documento_duplicado_se_rechaza_entre_alumnos_y_docentes_sin_asociar_cuentas(): void
    {
        $persona = $this->persona(['numero_documento' => 'ABC-001']);
        $this->perfil($persona, Profesors::class);
        $datos = $this->datosAlta(['numero_documento' => ' abc-001 ']);
        $cantidad = User::count();
        $this->postJson(route('school.alumnos.create'), $datos)->assertStatus(422)->assertJsonValidationErrors('numero_documento');
        $this->postJson(route('school.docentes.create'), $datos)->assertStatus(422)->assertJsonValidationErrors('numero_documento');
        $this->assertSame($cantidad, User::count());
        $this->assertSame(0, $persona->students()->count());
        $this->assertSame(1, $persona->profesors()->count());
    }

    public function test_indice_global_impide_documentos_duplicados_incluso_por_sql(): void
    {
        $persona = $this->persona();
        $this->expectException(QueryException::class);
        $this->persona(['numero_documento' => $persona->numero_documento]);
    }

    public function test_mismo_numero_admite_distinto_pais_o_tipo_y_conserva_ceros_iniciales(): void
    {
        foreach ([['UY', 'pasaporte'], ['AR', 'pasaporte'], ['UY', 'cedula']] as [$pais, $tipo]) {
            $datos = $this->datosAlta(['numero_documento' => '000123', 'pais_documento' => $pais, 'tipo_documento' => $tipo]);
            $this->postJson(route('school.alumnos.create'), $datos)->assertRedirect();
            $persona = User::where('email', $datos['email'])->sole();
            $this->assertSame('000123', $persona->numero_documento);
            $this->assertSame($pais, $persona->pais_documento);
            $this->assertSame($tipo, $persona->tipo_documento);
        }
        $this->assertSame(3, User::where('numero_documento', '000123')->count());
    }

    public function test_documentos_nuevos_exigen_tipo_y_pais_y_rechazan_alias_contradictorios(): void
    {
        foreach ([['tipo_documento' => null], ['pais_documento' => null], ['pais_documento' => 'Argentina'], ['dni' => 'DISTINTO']] as $cambio) {
            $datos = $this->datosAlta($cambio);
            $cantidad = User::count();
            $this->postJson(route('school.alumnos.create'), $datos)->assertStatus(422);
            $this->assertSame($cantidad, User::count());
        }
    }

    public function test_documento_legacy_sin_clasificar_impide_asociacion_o_duplicacion_automatica(): void
    {
        $persona = $this->persona(['numero_documento' => 'LEGACY-1', 'tipo_documento' => null, 'pais_documento' => null]);
        $this->postJson(route('school.alumnos.create'), $this->datosAlta(['numero_documento' => 'LEGACY-1', 'pais_documento' => 'AR']))
            ->assertStatus(422)->assertJsonValidationErrors('numero_documento');
        $this->assertSame(0, $persona->memberships()->count());
        $this->assertNull($persona->fresh()->tipo_documento);
        $this->assertNull($persona->fresh()->pais_documento);
    }

    public function test_migracion_preserva_legacy_sin_inferir_pais_tipo_ni_modificar_ids(): void
    {
        $this->markTestSkipped('Transformación histórica: requiere esquema anterior a 000007; no ejecutar up() sobre ave migrada. Se conserva el escenario para un entorno histórico autorizado.');
        $persona = $this->persona(['numero_documento' => null, 'tipo_documento' => null, 'pais_documento' => null, 'fecha_nacimiento' => null, 'direccion' => null]);
        $perfil = $this->perfil($persona);
        DB::table('students')->where('id', $perfil->id)->update(['dni' => ' AB-0001 ', 'fecha_nacimiento' => '2000-01-01', 'direccion' => 'Direccion legacy']);
        $antes = DB::table('students')->where('id', $perfil->id)->first();
        $migracion = require database_path('migrations/2026_12_16_000007_centralize_personal_identity.php');
        $migracion->up();
        $persona = $persona->fresh();
        $this->assertSame('AB-0001', $persona->numero_documento);
        $this->assertNull($persona->tipo_documento);
        $this->assertNull($persona->pais_documento);
        $this->assertSame('2000-01-01', $persona->fecha_nacimiento);
        $this->assertSame('Direccion legacy', $persona->direccion);
        $this->assertEquals($antes, DB::table('students')->where('id', $perfil->id)->first());
        $this->assertSame($perfil->school_user_id, $perfil->fresh()->school_user_id);
    }

    public function test_relevamiento_historico_detecta_datos_contradictorios_sin_sobrescribir_ni_fusionar(): void
    {
        $persona = $this->persona();
        $perfil = $this->perfil($persona);
        DB::table('students')->where('id', $perfil->id)->update(['fecha_nacimiento' => '1999-01-01']);
        $antes = $persona->getRawOriginal();
        $migracion = require database_path('migrations/2026_12_16_000007_centralize_personal_identity.php');
        try {
            $migracion->relevarIdentidades();
            $this->fail('No se detecto la contradiccion.');
        } catch (\RuntimeException $e) { $this->assertStringContainsString('fecha_nacimiento', $e->getMessage()); }
        $this->assertSame($antes, $persona->fresh()->getRawOriginal());
    }

    public function test_migracion_detecta_documentos_legacy_repetidos_entre_cuentas(): void
    {
        $una = $this->persona(['numero_documento' => null, 'tipo_documento' => null, 'pais_documento' => null]);
        $otra = $this->persona(['numero_documento' => null, 'tipo_documento' => null, 'pais_documento' => null]);
        $alumno = $this->perfil($una);
        $docente = $this->perfil($otra, Profesors::class);
        DB::table('students')->where('id', $alumno->id)->update(['dni' => 'CONFLICTO']);
        DB::table('profesors')->where('id', $docente->id)->update(['dni' => 'CONFLICTO']);
        $migracion = require database_path('migrations/2026_12_16_000007_centralize_personal_identity.php');
        $cantidad = User::count();
        try {
            $migracion->relevarIdentidades();
            $this->fail('No se detecto el documento duplicado.');
        } catch (\RuntimeException $e) { $this->assertStringContainsString('documentos_entre_cuentas', $e->getMessage()); }
        $this->assertSame($cantidad, User::count());
        $this->assertNull($una->fresh()->numero_documento);
        $this->assertNull($otra->fresh()->numero_documento);
    }

    public function test_listado_perfil_y_edicion_muestran_inscripciones_sin_referencias_legacy(): void
    {
        $persona = $this->persona();
        $alumno = $this->perfil($persona);
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $otroCursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $alumno->inscripciones()->create(['academic_year_course_id' => $cursoCiclo->id, 'status' => 'cursando']);
        $alumno->inscripciones()->create(['academic_year_course_id' => $otroCursoCiclo->id, 'status' => 'aprobado']);
        $this->getJson(route('school.alumnos.data'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertJsonPath('data.0.name', $persona->name)
            ->assertJsonFragment(['inscripciones' => $cursoCiclo->Cursos->name.' — '.$cursoCiclo->AcademicYear->name.': Cursando | '.$otroCursoCiclo->Cursos->name.' — '.$otroCursoCiclo->AcademicYear->name.': Aprobado']);
        foreach (['school.alumnos.profile', 'school.alumnos.edit'] as $ruta) {
            $this->get(route($ruta, $alumno->id))->assertOk()->assertSee($persona->numero_documento)
                ->assertSee($cursoCiclo->Cursos->name)->assertSee($otroCursoCiclo->AcademicYear->name)
                ->assertSee('Cursando')->assertSee('Aprobado')->assertDontSee('name="condition"', false)
                ->assertDontSee('name="curso_id"', false)->assertDontSee('name="estado_matricula"', false);
        }
    }

    public function test_edicion_institucional_conserva_identidad_ids_membresias_e_historial(): void
    {
        $persona = $this->persona();
        $alumno = $this->perfil($persona);
        $cursoCiclo = $this->crearCursoCiclo($this->escuela->id);
        $alumno->inscripciones()->create(['academic_year_course_id' => $cursoCiclo->id, 'status' => 'cursando']);
        $identidad = $persona->getRawOriginal();
        $inscripciones = $alumno->inscripciones()->get()->toJson();
        $membresia = $alumno->membership->getRawOriginal();
        $this->post(route('school.alumnos.save_edit'), ['student_id' => $alumno->id, 'nombre_tutor' => 'Tutor institucional', 'alergias' => 'Dato confidencial institucional', 'context_token' => str_repeat('a', 64)])
            ->assertRedirect(route('school.alumnos.index'));
        $this->assertSame('Tutor institucional', $alumno->fresh()->nombre_tutor);
        $this->assertSame('Dato confidencial institucional', $alumno->fresh()->alergias);
        $this->assertSame($identidad, $persona->fresh()->getRawOriginal());
        $this->assertSame($membresia, $alumno->membership->fresh()->getRawOriginal());
        $this->assertSame($inscripciones, $alumno->inscripciones()->get()->toJson());
        $this->assertSame($alumno->id, $alumno->fresh()->id);
    }

    public function test_administrador_no_modifica_credenciales_ni_datos_globales_desde_ningun_perfil(): void
    {
        $persona = $this->persona();
        $alumno = $this->perfil($persona);
        $docente = $this->perfil($persona, Profesors::class);
        $otra = $this->segundaInstitucion();
        $this->perfil($persona, Students::class, $otra->school_id);
        $antes = $persona->getRawOriginal();
        foreach (['name' => 'Cambio indebido', 'last_name' => 'Cambio', 'email' => 'cambio@example.test', 'password' => 'no-permitida', 'numero_documento' => 'NUEVO', 'dni' => 'NUEVO', 'fecha_nacimiento' => '1999-01-01', 'telefono' => '999', 'direccion' => 'Otra direccion', 'pais_documento' => 'AR', 'image_profile' => 'otra.jpg', 'user_id' => $this->usuario->id] as $campo => $valor) {
            foreach ([['school.alumnos.save_edit', 'student_id', $alumno->id], ['school.docentes.update', 'profesor_id', $docente->id]] as [$ruta, $clave, $id]) {
                $this->postJson(route($ruta), [$clave => $id, $campo => $valor, 'context_token' => str_repeat('a', 64)])->assertForbidden();
            }
            $this->assertSame($antes, $persona->fresh()->getRawOriginal());
        }
    }

    public function test_edicion_personal_no_permite_alterar_inscripciones_o_campos_academicos_legacy(): void
    {
        $alumno = $this->perfil($this->persona());
        foreach (['curso_id' => 1, 'academic_year_course_id' => 1, 'condition' => 'finales', 'estado_matricula' => 'baja', 'status' => 'retirado'] as $campo => $valor) {
            $this->postJson(route('school.alumnos.save_edit'), ['student_id' => $alumno->id, $campo => $valor, 'context_token' => str_repeat('a', 64)])
                ->assertStatus(422)->assertJsonValidationErrors($campo);
        }
        $this->assertSame(0, $alumno->inscripciones()->count());
    }

    public function test_perfiles_ajenos_no_se_pueden_consultar_ni_modificar(): void
    {
        $otra = $this->segundaInstitucion();
        $persona = $this->persona();
        $alumno = $this->perfil($persona, Students::class, $otra->school_id);
        $docente = $this->perfil($persona, Profesors::class, $otra->school_id);
        foreach ([['school.alumnos.profile', $alumno->id], ['school.alumnos.edit', $alumno->id], ['school.docentes.profile', $docente->id], ['school.docentes.edit', $docente->id]] as [$ruta, $id]) {
            $this->get(route($ruta, $id))->assertNotFound();
        }
        $this->postJson(route('school.alumnos.save_edit'), ['student_id' => $alumno->id, 'nombre_tutor' => 'Ajeno', 'context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->postJson(route('school.docentes.update'), ['profesor_id' => $docente->id, 'context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->assertNull($alumno->fresh()->nombre_tutor);
        $this->getJson(route('school.alumnos.data'))->assertOk()->assertJsonPath('recordsTotal', 0);
    }

    public function test_modelos_no_aceptan_fuentes_personales_legacy_contradictorias(): void
    {
        $alumno = $this->perfil($this->persona());
        try {
            $alumno->update(['direccion' => 'Cambio desde perfil']);
            $this->fail('Se acepto una escritura personal en el perfil.');
        } catch (ValidationException $e) { $this->assertArrayHasKey('direccion', $e->errors()); }
        $this->assertSame('Direccion global', $alumno->fresh()->direccion);
    }

    public function test_datos_medicos_y_familiares_siguen_aislados_por_institucion(): void
    {
        $persona = $this->persona();
        $alumno = $this->perfil($persona);
        $otra = $this->segundaInstitucion();
        $otro = $this->perfil($persona, Students::class, $otra->school_id);
        $alumno->update(['alergias' => 'Confidencial A', 'nombre_tutor' => 'Tutor A']);
        $otro->update(['alergias' => 'Confidencial B', 'nombre_tutor' => 'Tutor B']);
        $this->get(route('school.alumnos.profile', $alumno->id))->assertOk()->assertSee('Confidencial A')->assertDontSee('Confidencial B')->assertDontSee('Tutor B');
        $this->assertArrayNotHasKey('alergias', $persona->fresh()->getAttributes());
        $this->assertSame('Confidencial B', $otro->fresh()->alergias);
    }

    public function test_formularios_piden_documento_completo_y_la_serializacion_global_no_lo_expone(): void
    {
        foreach (['school.alumnos.new', 'school.docentes.new'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee('name="tipo_documento"', false)
                ->assertSee('name="pais_documento"', false)->assertSee('name="numero_documento"', false);
        }
        foreach (['numero_documento', 'fecha_nacimiento', 'direccion', 'telefono', 'password', 'remember_token'] as $campo) {
            $this->assertArrayNotHasKey($campo, $this->persona()->toArray());
        }
    }

    public function test_perfiles_sin_inscripciones_y_documentos_pendientes_se_muestran_sin_inventar_estados(): void
    {
        $persona = $this->persona(['tipo_documento' => null, 'pais_documento' => null]);
        $alumno = $this->perfil($persona);
        $docente = $this->perfil($persona, Profesors::class);
        foreach (['school.alumnos.profile', 'school.alumnos.edit'] as $ruta) {
            $this->get(route($ruta, $alumno->id))->assertOk()->assertSee('Sin inscripciones registradas.')
                ->assertSee('Pendiente de clasificación')->assertDontSee('Condición:');
        }
        foreach (['school.docentes.profile', 'school.docentes.edit'] as $ruta) {
            $this->get(route($ruta, $docente->id))->assertOk()->assertSee($persona->numero_documento)
                ->assertSee('Pendiente de clasificación')->assertDontSee('name="password"', false);
        }
    }

    public function test_rol_inactivo_o_contexto_obsoleto_no_autorizan_edicion_personal(): void
    {
        $alumno = $this->perfil($this->persona());
        $datos = ['student_id' => $alumno->id, 'nombre_tutor' => 'No guardar', 'context_token' => 'obsoleto'];
        $this->postJson(route('school.alumnos.save_edit'), $datos)->assertStatus(409);
        $this->withSession($this->contexto($this->rol));
        $datos['context_token'] = str_repeat('a', 64);
        $this->postJson(route('school.alumnos.save_edit'), $datos)->assertForbidden();
        $this->assertNull($alumno->fresh()->nombre_tutor);
    }

    public function test_conflicto_de_documento_posterior_a_validacion_devuelve_422_y_revierte_todo(): void
    {
        $datos = $this->datosAlta();
        $cantidad = User::count();
        Event::listen('eloquent.creating: '.User::class, function (User $usuario) use ($datos) {
            if ($usuario->email !== $datos['email']) { return; }
            DB::table('users')->insert([
                'name' => 'Conflicto simulado', 'email' => uniqid('conflicto-').'@example.test', 'password' => bcrypt('prueba'),
                'numero_documento' => $datos['numero_documento'], 'tipo_documento' => $datos['tipo_documento'], 'pais_documento' => $datos['pais_documento'],
            ]);
        });
        $this->postJson(route('school.alumnos.create'), $datos)->assertStatus(422)->assertJsonValidationErrors('numero_documento');
        $this->assertSame($cantidad, User::count());
        $this->assertSame(0, User::where('numero_documento', $datos['numero_documento'])->count());
    }

    public function test_foto_de_alta_se_guarda_en_la_identidad_y_no_en_los_perfiles(): void
    {
        Storage::fake('public');
        foreach ([['school.alumnos.create', 'image_profile', Students::class], ['school.docentes.create', 'profile_photo', Profesors::class]] as [$ruta, $campo, $clase]) {
            $datos = $this->datosAlta([$campo => UploadedFile::fake()->image('foto.png')]);
            $this->post(route($ruta), $datos)->assertRedirect();
            $persona = User::where('email', $datos['email'])->sole();
            $perfil = $clase::where('user_id', $persona->id)->sole();
            $this->assertNotNull($persona->image_profile);
            Storage::disk('public')->assertExists($persona->image_profile);
            $this->assertSame($persona->image_profile, $perfil->image_profile);
            $this->assertNull($perfil->getRawOriginal('image_profile'));
        }
    }
}
