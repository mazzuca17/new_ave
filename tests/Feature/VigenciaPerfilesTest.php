<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourseStudent;
use App\Models\InvitacionInstitucional;
use App\Models\PeriodoPerfil;
use App\Models\Profesors;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\Students;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Services\InvitacionInstitucionalService;
use App\Services\VigenciaPerfilService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class VigenciaPerfilesTest extends InstitutionTestCase
{
    private $colegio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->colegio->givePermissionTo([VigenciaPerfilService::PERMISO, InvitacionInstitucionalService::PERMISO]);
        foreach (['Alumno', 'Docente', 'Padre'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'team_id' => 0, 'guard_name' => 'web']);
        }
        $this->administrador();
    }

    private function administrador(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto($this->colegio));
    }

    private function perfil(string $tipo, ?User $titular = null, ?int $escuela = null)
    {
        $titular = $titular ?: User::create([
            'name' => 'Titular', 'email' => uniqid('vigencia-').'@example.test', 'password' => bcrypt('prueba'),
            'fecha_nacimiento' => '1990-01-01',
        ]);
        $titular->forceFill(['email_verified_at' => now()])->save();
        $escuela = $escuela ?: $this->escuela->id;
        if (!$titular->school_id) { $titular->update(['school_id' => $escuela]); }
        $membresia = SchoolUser::firstOrCreate(['user_id' => $titular->id, 'school_id' => $escuela], ['status' => 'activa']);
        if (!$membresia->periods()->exists()) {
            SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        }
        app(InstitutionRoleService::class)->asignar($titular, $membresia, $tipo === 'alumno' ? 'Alumno' : 'Docente', ['starts_at' => now()->subHour()]);
        $clase = $tipo === 'alumno' ? Students::class : Profesors::class;
        return $clase::create(['user_id' => $titular->id, 'school_id' => $escuela, 'school_user_id' => $membresia->id]);
    }

    private function datos($perfil, string $accion, array $extra = []): array
    {
        return array_merge([
            'operacion' => $accion, 'motivo' => 'Motivo de prueba', 'operacion_id' => (string) Str::uuid(),
            'periodo_id' => $perfil->periodos()->latest('id')->value('id'), 'context_token' => str_repeat('a', 64),
        ], $extra);
    }

    private function operar($perfil, string $accion, array $extra = [])
    {
        $tipo = $perfil instanceof Students ? 'alumno' : 'docente';
        return $this->postJson(route('school.perfiles.vigencia.store', [$tipo, $perfil->id]), $this->datos($perfil, $accion, $extra));
    }

    private function inscripcion($perfil, string $estado = 'cursando')
    {
        $curso = $this->crearCursoCiclo($perfil->school_id);
        return $perfil->inscripciones()->create(['academic_year_course_id' => $curso->id, 'status' => $estado]);
    }

    private function asignacion($perfil): int
    {
        $curso = $this->crearCursoCiclo($perfil->school_id);
        $materia = DB::table('materias')->insertGetId([
            'school_id' => $perfil->school_id, 'curso_id' => $curso->course_id, 'code_materia' => uniqid(), 'nombre' => 'Materia',
        ]);
        return DB::table('subject_teacher')->insertGetId(['teacher_id' => $perfil->id, 'subject_courses_id' => $materia]);
    }

    public static function tipos(): array
    {
        return [['alumno'], ['docente']];
    }

    /** @dataProvider tipos */
    public function test_baja_y_reincorporacion_conservan_identidad_membresia_y_perfil(string $tipo): void
    {
        $perfil = $this->perfil($tipo);
        $usuario = $perfil->user->getRawOriginal();
        $membresia = $perfil->membership->getRawOriginal();
        $atributos = $perfil->fresh()->getRawOriginal();
        $registro = $tipo === 'alumno' ? $this->inscripcion($perfil) : $this->asignacion($perfil);
        $inicial = $perfil->periodos()->sole();
        $this->operar($perfil, 'baja')->assertOk();
        $cerrado = $inicial->fresh()->getRawOriginal();
        $this->assertNotNull($cerrado['fin']);
        $this->assertSame($this->usuario->id, $cerrado['ended_by']);
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->assertSame($cerrado, $inicial->fresh()->getRawOriginal());
        $this->assertSame($atributos, $perfil->fresh()->getRawOriginal());
        $this->assertSame($usuario, $perfil->user->fresh()->getRawOriginal());
        $this->assertSame($membresia, $perfil->membership->fresh()->getRawOriginal());
        $this->assertSame(2, $perfil->periodos()->count());
        $this->assertSame(2, $perfil->membership->rolePeriods()->count());
        $this->assertCount(1, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        if ($tipo === 'alumno') {
            $this->assertSame('retirado', $registro->fresh()->status);
            $this->assertSame(1, $perfil->inscripciones()->count());
        } else {
            $this->assertNotNull(DB::table('subject_teacher')->where('id', $registro)->value('finalizada_at'));
            $this->assertCount(0, $perfil->fresh()->subjects);
        }
    }

    /** @dataProvider tipos */
    public function test_suspension_temporal_y_recuperacion_no_reabren_registros(string $tipo): void
    {
        $perfil = $this->perfil($tipo);
        $registro = $tipo === 'alumno' ? $this->inscripcion($perfil) : $this->asignacion($perfil);
        $this->operar($perfil, 'suspender')->assertOk();
        $suspension = $perfil->periodoAbierto()->sole();
        $this->assertSame('suspendida', $suspension->estado);
        $this->assertCount(0, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        $this->assertSame('activa', $perfil->membership->fresh()->status);
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->assertSame('suspendida', $suspension->fresh()->estado);
        $this->assertNotNull($suspension->fresh()->fin);
        $this->assertCount(1, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        if ($tipo === 'alumno') { $this->assertSame('cursando', $registro->fresh()->status); }
        else { $this->assertNotNull(DB::table('subject_teacher')->where('id', $registro)->value('finalizada_at')); }
    }

    public function test_docente_con_otros_roles_y_otra_institucion_conserva_esos_accesos(): void
    {
        $perfil = $this->perfil('docente');
        $alumno = $this->perfil('alumno', $perfil->user);
        app(InstitutionRoleService::class)->asignar($perfil->user, $perfil->membership, 'Padre');
        $otra = $this->segundaInstitucion();
        $otro = $this->perfil('docente', $perfil->user, $otra->school_id);
        $historial = $otro->membership->rolePeriods()->get()->toJson();
        $this->operar($perfil, 'baja')->assertOk();
        $contextos = app(InstitutionContextService::class)->contextosValidos($perfil->user);
        $this->assertCount(3, $contextos);
        $this->assertSame(['Alumno', 'Docente', 'Padre'], $contextos->pluck('role.name')->sort()->values()->all());
        $this->assertSame($historial, $otro->membership->rolePeriods()->get()->toJson());
        $this->assertSame('activa', $alumno->periodoAbierto()->sole()->estado);
    }

    public function test_revocar_y_restituir_rol_no_finaliza_perfil_ni_inscripciones(): void
    {
        $perfil = $this->perfil('alumno');
        $inscripcion = $this->inscripcion($perfil);
        $periodo = $perfil->periodos()->sole()->getRawOriginal();
        $this->operar($perfil, 'revocar_rol')->assertOk();
        $this->assertCount(0, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        $this->assertSame($periodo, $perfil->periodos()->sole()->getRawOriginal());
        $this->operar($perfil, 'restituir_rol')->assertOk();
        $this->assertSame('cursando', $inscripcion->fresh()->status);
        $this->assertSame(1, $perfil->periodos()->count());
        $this->assertSame(2, $perfil->membership->rolePeriods()->count());
    }

    public function test_traslado_solo_retira_inscripciones_en_curso_del_origen(): void
    {
        $perfil = $this->perfil('alumno');
        $perfil->update(['alergias' => 'Dato médico de origen', 'nombre_tutor' => 'Dato familiar de origen']);
        $enCurso = $this->inscripcion($perfil);
        $aprobada = $this->inscripcion($perfil, 'aprobado');
        $materia = DB::table('materias')->insertGetId([
            'school_id' => $perfil->school_id, 'curso_id' => $enCurso->academicYearCourse->course_id, 'code_materia' => 'HIST', 'nombre' => 'Historial',
        ]);
        DB::table('notas_materias')->insert(['student_enrollment_id' => $enCurso->id, 'subject_course_id' => $materia, 'grade' => 8, 'term' => '1']);
        DB::table('attendance_records')->insert(['student_enrollment_id' => $enCurso->id, 'subject_course_id' => $materia, 'date' => '2026-12-18', 'status' => 'presente']);
        $notas = DB::table('notas_materias')->get()->toJson();
        $asistencias = DB::table('attendance_records')->get()->toJson();
        $otra = $this->segundaInstitucion();
        $destino = $this->perfil('alumno', $perfil->user, $otra->school_id);
        $otraInscripcion = $this->inscripcion($destino);
        $this->operar($perfil, 'traslado')->assertOk();
        $this->assertSame('retirado', $enCurso->fresh()->status);
        $this->assertSame('aprobado', $aprobada->fresh()->status);
        $this->assertSame('cursando', $otraInscripcion->fresh()->status);
        $this->assertSame($notas, DB::table('notas_materias')->get()->toJson());
        $this->assertSame($asistencias, DB::table('attendance_records')->get()->toJson());
        $this->assertNull($destino->fresh()->alergias);
        $this->assertNull($destino->fresh()->nombre_tutor);
        $this->assertSame(2, $perfil->inscripciones()->count());
    }

    public function test_invitacion_a_nuevo_destino_no_finaliza_origen_ni_copia_datos_privados(): void
    {
        $otra = $this->segundaInstitucion();
        $origen = $this->perfil('alumno', null, $otra->school_id);
        $origen->update(['alergias' => 'Privado', 'nombre_tutor' => 'Privado']);
        $inscripcion = $this->inscripcion($origen);
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $solicitud = $this->postJson(route('school.invitaciones.store'), [
            'email' => $origen->user->email, 'rol_solicitado' => 'Alumno', 'academic_year_course_id' => $curso->id,
            'context_token' => str_repeat('a', 64),
        ])->assertStatus(202);
        $titular = $origen->user;
        $token = app(InvitacionInstitucionalService::class)->preparar($solicitud->json('referencia'), $titular);
        app(InvitacionInstitucionalService::class)->aceptar($solicitud->json('referencia'), $titular, $token);
        $destino = Students::where('user_id', $titular->id)->where('school_id', $this->escuela->id)->sole();
        $this->assertNull($destino->alergias);
        $this->assertNull($destino->nombre_tutor);
        $this->assertSame('cursando', $inscripcion->fresh()->status);
        $this->assertSame('activa', $origen->periodoAbierto()->sole()->estado);
        $this->getJson(route('school.perfiles.vigencia.show', ['alumno', $origen->id]))->assertNotFound();
    }

    /** @dataProvider tipos */
    public function test_operaciones_ajenas_son_rechazadas(string $tipo): void
    {
        $otra = $this->segundaInstitucion();
        $perfil = $this->perfil($tipo, null, $otra->school_id);
        $this->operar($perfil, 'baja')->assertNotFound();
        $this->assertNull($perfil->periodos()->sole()->fin);
        $this->assertSame(0, DB::table('operaciones_perfiles')->count());
    }

    public function test_token_rol_activo_y_permiso_se_validan_independientemente(): void
    {
        $perfil = $this->perfil('docente');
        $this->operar($perfil, 'baja', ['context_token' => 'incorrecto'])->assertStatus(409);
        $this->colegio->revokePermissionTo(VigenciaPerfilService::PERMISO);
        $this->operar($perfil, 'baja')->assertForbidden();
        $this->rol->givePermissionTo(VigenciaPerfilService::PERMISO);
        $this->operar($perfil, 'baja')->assertForbidden();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->operar($perfil, 'baja')->assertForbidden();
        $this->assertNull($perfil->periodos()->sole()->fin);
    }

    public function test_contexto_revocado_no_recupera_acceso_al_reincorporar(): void
    {
        $perfil = $this->perfil('docente');
        $contexto = app(InstitutionContextService::class)->contextosValidos($perfil->user)->sole();
        $sesion = ['institution_context' => [
            'school_id' => $contexto['school_id'], 'role_id' => $contexto['role_id'],
            'role_period_id' => $contexto['role_period_id'], 'token' => str_repeat('d', 64),
            'institution_version' => $contexto['institution_version'],
        ]];
        $this->operar($perfil, 'suspender')->assertOk();
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->actingAs($perfil->user)->withSession($sesion);
        $this->postJson('/_pruebas/contexto', ['context_token' => str_repeat('d', 64)])->assertStatus(409);
        $this->assertNull(app(InstitutionContextService::class)->obtenerContexto($perfil->user));
    }

    public function test_idempotencia_no_duplica_periodos_y_rechaza_reutilizar_uuid(): void
    {
        $perfil = $this->perfil('docente');
        $datos = $this->datos($perfil, 'suspender');
        $ruta = route('school.perfiles.vigencia.store', ['docente', $perfil->id]);
        $this->postJson($ruta, $datos)->assertOk();
        $this->postJson($ruta, $datos)->assertOk();
        $this->assertSame(2, $perfil->periodos()->count());
        $this->assertSame(1, DB::table('operaciones_perfiles')->count());
        $datos['motivo'] = 'Otro motivo';
        $this->postJson($ruta, $datos)->assertStatus(409);
    }

    public function test_solicitud_obsoleta_no_cierra_una_reincorporacion_posterior(): void
    {
        $perfil = $this->perfil('docente');
        $datos = $this->datos($perfil, 'baja');
        $this->operar($perfil, 'baja')->assertOk();
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->postJson(route('school.perfiles.vigencia.store', ['docente', $perfil->id]), $datos)->assertStatus(409);
        $this->assertSame('activa', $perfil->periodoAbierto()->sole()->estado);
    }

    public function test_error_de_inscripcion_revierte_perfil_rol_y_auditoria(): void
    {
        $perfil = $this->perfil('alumno');
        $inscripcion = $this->inscripcion($perfil);
        $periodos = $perfil->periodos()->get()->toJson();
        $roles = $perfil->membership->rolePeriods()->get()->toJson();
        Event::listen('eloquent.updating: '.AcademicYearCourseStudent::class, function () { throw new \RuntimeException('Falla simulada'); });
        $this->withoutExceptionHandling();
        try {
            $this->operar($perfil, 'baja');
            $this->fail('La operación no falló');
        } catch (\RuntimeException $e) { $this->assertSame('Falla simulada', $e->getMessage()); }
        $this->assertSame($periodos, $perfil->periodos()->get()->toJson());
        $this->assertSame($roles, $perfil->membership->rolePeriods()->get()->toJson());
        $this->assertSame('cursando', $inscripcion->fresh()->status);
        $this->assertSame(0, DB::table('operaciones_perfiles')->count());
        $this->assertCount(1, app(InstitutionContextService::class)->contextosValidos($perfil->user));
    }

    public function test_error_al_abrir_nueva_vigencia_revierte_reincorporacion(): void
    {
        $perfil = $this->perfil('docente');
        $this->operar($perfil, 'suspender')->assertOk();
        $antes = $perfil->periodos()->get()->toJson();
        Event::listen('eloquent.creating: '.PeriodoPerfil::class, function () { throw new \RuntimeException('Falla simulada'); });
        $this->withoutExceptionHandling();
        try { $this->operar($perfil, 'reincorporar'); $this->fail('No falló'); }
        catch (\RuntimeException $e) { $this->assertSame('Falla simulada', $e->getMessage()); }
        $this->assertSame($antes, $perfil->periodos()->get()->toJson());
        $this->assertCount(0, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        $this->assertSame(1, DB::table('operaciones_perfiles')->count());
    }

    public function test_membresia_finalizada_no_se_reactiva_al_reincorporar_perfil(): void
    {
        $perfil = $this->perfil('docente');
        $this->operar($perfil, 'baja')->assertOk();
        SchoolUserPeriod::finalizarMembresia($perfil->membership, 'finalizada');
        $this->operar($perfil, 'reincorporar')->assertStatus(409);
        $this->assertSame('finalizada', $perfil->membership->fresh()->status);
        $this->assertSame(1, $perfil->periodos()->count());
    }

    public function test_frontera_temporal_contigua_sin_solapamientos_ni_cambios_retroactivos(): void
    {
        $this->travelTo(now()->startOfSecond());
        $perfil = $this->perfil('docente');
        $this->operar($perfil, 'baja')->assertOk();
        $fin = $perfil->periodos()->sole()->fin;
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->assertTrue($fin->eq($perfil->periodoAbierto()->sole()->inicio));
        $this->assertFalse(SchoolUserRolePeriod::seSolapan($fin->copy()->subDay(), $fin, $fin, null));
        $this->assertFalse(SchoolUserPeriod::estaVigenteAhora($fin->copy()->subDay(), $fin));
        $this->travelBack();
    }

    public function test_sql_rechaza_periodos_abiertos_duplicados_y_fechas_invertidas(): void
    {
        $perfil = $this->perfil('docente');
        foreach ([['estado' => 'activa', 'inicio' => now()], ['estado' => 'finalizada', 'inicio' => now(), 'fin' => now()->subDay()]] as $datos) {
            try {
                DB::table('periodos_perfiles')->insert(array_merge($datos, ['profesor_id' => $perfil->id, 'motivo' => 'Inválido']));
                $this->fail('Se aceptó el período inválido');
            } catch (QueryException $e) { $this->assertContains($e->errorInfo[1], [1062, 3819]); }
        }
    }

    public function test_periodos_solapados_legacy_bloquean_operaciones(): void
    {
        $perfil = $this->perfil('docente');
        DB::table('periodos_perfiles')->insert([
            'profesor_id' => $perfil->id, 'estado' => 'finalizada', 'inicio' => now()->subDay(),
            'fin' => now()->addDay(), 'motivo' => 'Inconsistencia',
        ]);
        $this->operar($perfil, 'baja')->assertStatus(409);
        $this->assertSame(0, DB::table('operaciones_perfiles')->count());
    }

    public function test_formulario_y_ajax_legitimos_registran_operaciones(): void
    {
        $perfil = $this->perfil('docente');
        $ruta = route('school.perfiles.vigencia.show', ['docente', $perfil->id]);
        $this->get($ruta)->assertOk()->assertSee('periodo_id')->assertSee('context_token')->assertSee('operacion_id');
        $this->from($ruta)->post(route('school.perfiles.vigencia.store', ['docente', $perfil->id]), $this->datos($perfil, 'suspender'))->assertRedirect($ruta);
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->get($ruta)->assertOk()->assertSee('suspender')->assertSee('reincorporar');
    }

    public function test_motivo_y_referencias_obligatorios_impiden_bajas_accidentales(): void
    {
        $perfil = $this->perfil('docente');
        $this->deleteJson(route('school.docentes.destroy', $perfil->id), ['context_token' => str_repeat('a', 64)])
            ->assertStatus(422)->assertJsonValidationErrors(['motivo', 'periodo_id', 'operacion_id']);
        $this->operar($perfil, 'baja', ['motivo' => '   '])->assertStatus(422);
        $this->assertNull($perfil->periodos()->sole()->fin);
    }

    public function test_contencion_real_entre_conexiones_serializa_el_perfil(): void
    {
        $perfil = $this->perfil('docente');
        $perfil->newQuery()->whereKey($perfil->id)->lockForUpdate()->firstOrFail();
        $conexion = DB::connection()->getConfig();
        $pdo = new \PDO('mysql:host='.$conexion['host'].';port='.$conexion['port'].';dbname=ave',
            $conexion['username'], $conexion['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $pdo->beginTransaction();
        try {
            $consulta = $pdo->prepare('SELECT id FROM profesors WHERE id = ? FOR UPDATE');
            $consulta->execute([$perfil->id]);
            $this->fail('La segunda conexión no respetó el bloqueo');
        } catch (\PDOException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
        }
        $this->operar($perfil, 'baja')->assertOk();
        $this->operar($perfil, 'baja')->assertStatus(409);
        $this->assertSame(1, DB::table('operaciones_perfiles')->count());
    }

    public function test_error_de_auditoria_revierte_asignaciones_y_acceso_docente(): void
    {
        $perfil = $this->perfil('docente');
        $id = $this->asignacion($perfil);
        $asignacion = (array) DB::table('subject_teacher')->where('id', $id)->first();
        Event::listen(\Illuminate\Database\Events\QueryExecuted::class, function ($consulta) {
            if (strpos($consulta->sql, 'insert into `operaciones_perfiles`') === 0) {
                throw new \RuntimeException('Falla de auditoría');
            }
        });
        $this->withoutExceptionHandling();
        try { $this->operar($perfil, 'baja'); $this->fail('No falló'); }
        catch (\RuntimeException $e) { $this->assertSame('Falla de auditoría', $e->getMessage()); }
        $this->assertSame($asignacion, (array) DB::table('subject_teacher')->where('id', $id)->first());
        $this->assertNull($perfil->periodos()->sole()->fin);
        $this->assertCount(1, app(InstitutionContextService::class)->contextosValidos($perfil->user));
        $this->assertSame(0, DB::table('operaciones_perfiles')->count());
    }

    public function test_asignacion_inconsistente_no_modifica_registros_de_otra_institucion(): void
    {
        $perfil = $this->perfil('docente');
        $otra = $this->segundaInstitucion();
        $otro = $this->perfil('docente', null, $otra->school_id);
        $asignacion = $this->asignacion($otro);
        DB::table('subject_teacher')->where('id', $asignacion)->update(['teacher_id' => $perfil->id]);
        $this->operar($perfil, 'baja')->assertStatus(409);
        $this->assertNull(DB::table('subject_teacher')->where('id', $asignacion)->value('finalizada_at'));
        $this->assertNull($perfil->periodos()->sole()->fin);
        $this->assertCount(1, app(InstitutionContextService::class)->contextosValidos($perfil->user));
    }

    public function test_baja_desde_suspension_no_reescribe_el_periodo_activo_anterior(): void
    {
        $perfil = $this->perfil('alumno');
        $inscripcion = $this->inscripcion($perfil);
        $this->operar($perfil, 'suspender')->assertOk();
        $activoAnterior = $perfil->periodos()->oldest('id')->first()->getRawOriginal();
        $this->operar($perfil, 'baja')->assertOk();
        $this->assertSame($activoAnterior, $perfil->periodos()->oldest('id')->first()->getRawOriginal());
        $this->assertSame('retirado', $inscripcion->fresh()->status);
        $this->assertNull($perfil->periodoAbierto()->first());
        $this->operar($perfil, 'reincorporar')->assertOk();
        $this->assertSame(3, $perfil->periodos()->count());
        $this->assertSame('retirado', $inscripcion->fresh()->status);
    }

    public function test_invitacion_no_reincorpora_perfil_suspendido_ni_admite_menores(): void
    {
        $perfil = $this->perfil('docente');
        $this->operar($perfil, 'suspender')->assertOk();
        $solicitud = $this->postJson(route('school.invitaciones.store'), [
            'email' => $perfil->user->email, 'rol_solicitado' => 'Docente', 'context_token' => str_repeat('a', 64),
        ])->assertStatus(202);
        $servicio = app(InvitacionInstitucionalService::class);
        $token = $servicio->preparar($solicitud->json('referencia'), $perfil->user);
        try {
            $servicio->aceptar($solicitud->json('referencia'), $perfil->user, $token);
            $this->fail('La invitación reincorporó al perfil');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $perfil->user->update(['fecha_nacimiento' => now()->subYears(12)->toDateString()]);
        try {
            $servicio->preparar($solicitud->json('referencia'), $perfil->user->fresh());
            $this->fail('Se habilitó la aceptación para un menor');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame('suspendida', $perfil->periodoAbierto()->sole()->estado);
        $this->assertSame('pendiente', InvitacionInstitucional::find($solicitud->json('referencia'))->estado);
    }

    public function test_csrf_real_es_obligatorio_ademas_del_token_institucional(): void
    {
        $perfil = $this->perfil('docente');
        $this->withSession(['_token' => 'csrf-vigencia']);
        $this->app['env'] = 'local';
        try {
            $this->operar($perfil, 'suspender')->assertStatus(419);
            $this->operar($perfil, 'suspender', ['_token' => 'csrf-vigencia'])->assertOk();
        } finally { $this->app['env'] = 'testing'; }
    }

    public function test_orm_rechaza_periodo_solapado_y_preserva_el_existente(): void
    {
        $perfil = $this->perfil('docente');
        try {
            $perfil->periodos()->create(['estado' => 'activa', 'inicio' => now()->subDay(), 'fin' => now()->addDay(), 'motivo' => 'Solapado']);
            $this->fail('Se aceptó un período solapado');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('solapa', $e->getMessage());
        }
        $this->assertSame(1, $perfil->periodos()->count());
    }

    public function test_no_se_puede_asignar_materia_a_docente_suspendido_y_no_quedan_datos_parciales(): void
    {
        $perfil = $this->perfil('docente');
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $this->operar($perfil, 'suspender')->assertOk();
        $tablas = ['materias', 'subject_academic_courses', 'subject_schedules', 'subject_teacher'];
        $antes = [];
        foreach ($tablas as $tabla) { $antes[$tabla] = DB::table($tabla)->count(); }
        $ruta = action([\App\Http\Controllers\Schools\MateriasController::class, 'store']);
        $this->post($ruta, [
            'name' => 'Asignación rechazada', 'curso_id' => $curso->course_id,
            'teachers' => [$perfil->id], 'schedules' => [['day' => 'lunes', 'from' => '08:00', 'to' => '09:00']],
            'context_token' => str_repeat('a', 64),
        ])->assertSessionHasErrors('teachers');
        foreach ($antes as $tabla => $cantidad) { $this->assertSame($cantidad, DB::table($tabla)->count(), $tabla); }
    }
}
