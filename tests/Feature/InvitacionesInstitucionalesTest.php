<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourseStudent;
use App\Models\InvitacionInstitucional;
use App\Models\Profesors;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Services\InvitacionInstitucionalService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class InvitacionesInstitucionalesTest extends InstitutionTestCase
{
    protected $colegio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->colegio->givePermissionTo(Permission::findByName(InvitacionInstitucionalService::PERMISO, 'web'));
        foreach (['Alumno', 'Docente'] as $rol) { Role::firstOrCreate(['name' => $rol, 'team_id' => 0, 'guard_name' => 'web']); }
        $this->comoAdministrador();
    }

    private function comoAdministrador(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto($this->colegio));
    }

    private function titular(array $datos = []): User
    {
        $usuario = User::create(array_merge([
            'name' => 'Titular', 'last_name' => 'Prueba', 'email' => uniqid('titular-').'@example.test',
            'password' => bcrypt('clave-personal'), 'fecha_nacimiento' => '1990-05-01',
            'numero_documento' => strtoupper(uniqid('DOC-')), 'tipo_documento' => 'pasaporte', 'pais_documento' => 'UY',
        ], $datos));
        $usuario->forceFill(['email_verified_at' => now()])->save();
        return $usuario->fresh();
    }

    private function solicitar(?User $titular = null, string $rol = 'Docente', ?int $curso = null): InvitacionInstitucional
    {
        $this->comoAdministrador();
        $datos = ['email' => $titular ? $titular->email : uniqid('sin-cuenta-').'@example.test', 'rol_solicitado' => $rol, 'context_token' => str_repeat('a', 64)];
        if ($curso !== null) { $datos['academic_year_course_id'] = $curso; }
        $respuesta = $this->postJson(route('school.invitaciones.store'), $datos)->assertStatus(202);
        return InvitacionInstitucional::findOrFail($respuesta->json('referencia'));
    }

    private function preparar(InvitacionInstitucional $invitacion, User $titular): string
    {
        $this->actingAs($titular)->withSession(['institution_context' => []]);
        $this->get(route('invitaciones.show', $invitacion->id))->assertOk();
        $respuesta = $this->post(route('invitaciones.preparar', $invitacion->id), $this->contextoTitular())->assertOk();
        return $respuesta->viewData('token');
    }

    private function contextoTitular(): array
    {
        return ['context_token' => session(InstitutionContextService::SESSION_TOKEN)];
    }

    private function aceptar(InvitacionInstitucional $invitacion, string $token)
    {
        return $this->postJson(route('invitaciones.aceptar', $invitacion->id), array_merge($this->contextoTitular(), ['token' => $token]));
    }

    private function cantidades(): array
    {
        $resultado = [];
        foreach (['users', 'school_user', 'school_user_periods', 'school_user_role_periods', 'model_has_roles', 'students', 'profesors', 'student_enrollments'] as $tabla) {
            $resultado[$tabla] = DB::table($tabla)->count();
        }
        return $resultado;
    }

    public function test_solicitud_no_enumera_cuentas_ni_vincula_por_coincidencia_de_email(): void
    {
        $titular = $this->titular();
        $antes = $this->cantidades();
        $una = $this->solicitar($titular);
        $otra = $this->solicitar();
        $this->assertSame('pendiente', $una->estado);
        $this->assertSame('pendiente', $otra->estado);
        $this->assertNull($otra->destinatario_id);
        $this->assertSame($antes, $this->cantidades());
        $this->assertSame(1, $titular->notifications()->count());
        $notificacion = $titular->notifications()->sole();
        $this->assertSame(route('invitaciones.show', $una->id), $notificacion->data['url']);
        $this->assertArrayNotHasKey('token', $notificacion->data);
        $this->assertNull($una->token_hash);
        $this->get(route('school.invitaciones.index'))->assertOk()->assertDontSee($titular->email)->assertDontSee($titular->numero_documento);
    }

    public function test_solicitudes_repetidas_reutilizan_pendiente_y_no_duplican_notificaciones(): void
    {
        $titular = $this->titular();
        $una = $this->solicitar($titular);
        $otra = $this->solicitar($titular);
        $this->assertSame($una->id, $otra->id);
        $this->assertSame(1, InvitacionInstitucional::count());
        $this->assertSame(1, $titular->notifications()->count());
        $this->assertEquals($una->expires_at, $otra->expires_at);
    }

    public function test_no_se_asocia_una_cuenta_creada_despues_de_la_solicitud(): void
    {
        $email = uniqid('todavia-inexistente-').'@example.test';
        $respuesta = $this->postJson(route('school.invitaciones.store'), ['email' => $email, 'rol_solicitado' => 'Docente', 'context_token' => str_repeat('a', 64)])->assertStatus(202);
        $invitacion = InvitacionInstitucional::findOrFail($respuesta->json('referencia'));
        $titular = $this->titular(['email' => $email]);
        $repetida = $this->solicitar($titular);
        $this->assertSame($invitacion->id, $repetida->id);
        $this->assertSame(0, $titular->notifications()->count());
        $this->actingAs($titular)->get(route('invitaciones.show', $invitacion->id))->assertNotFound();
        $this->assertNull($invitacion->fresh()->destinatario_id);
    }

    public function test_vincula_docente_a_otro_colegio_sin_cambiar_identidad_credenciales_o_vinculo_anterior(): void
    {
        $titular = $this->titular();
        $escuelaAnterior = Schools::create(['estado' => 'activa', 'name' => 'Institucion anterior', 'description' => 'Prueba', 'user_id' => $titular->id]);
        $titular->update(['school_id' => $escuelaAnterior->id]);
        $anterior = SchoolUser::create(['user_id' => $titular->id, 'school_id' => $escuelaAnterior->id, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($anterior, ['starts_at' => now()->subYear()]);
        Role::firstOrCreate(['name' => 'Docente', 'team_id' => $escuelaAnterior->id, 'guard_name' => 'web']);
        app(InstitutionRoleService::class)->asignar($titular, $anterior, 'Docente');
        $perfilAnterior = Profesors::create(['user_id' => $titular->id, 'school_id' => $escuelaAnterior->id, 'school_user_id' => $anterior->id]);
        $identidad = $titular->fresh()->getRawOriginal();
        $periodos = $anterior->rolePeriods()->get()->toJson();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->aceptar($invitacion, $token)->assertOk();
        $this->assertSame($identidad, $titular->fresh()->getRawOriginal());
        $this->assertSame(2, $titular->memberships()->count());
        $this->assertSame(2, $titular->profesors()->count());
        $this->assertSame($periodos, $anterior->rolePeriods()->get()->toJson());
        $this->assertDatabaseHas('profesors', ['id' => $perfilAnterior->id, 'school_user_id' => $anterior->id]);
        $aceptada = $invitacion->fresh();
        $this->assertSame('aceptada', $aceptada->estado);
        $this->assertSame($titular->id, $aceptada->aceptada_por);
        $this->assertNotNull($aceptada->aceptada_at);
        $this->assertNull($aceptada->token_hash);
        $this->assertSame(1, SchoolUser::find($aceptada->school_user_id)->rolePeriods()->count());
        $this->withSession(['institution_context' => ['school_id' => $this->escuela->id, 'role_id' => $this->rol->id,
            'role_period_id' => SchoolUser::find($aceptada->school_user_id)->rolePeriods()->sole()->id,
            'institution_version' => $this->escuela->version_institucional, 'token' => str_repeat('c', 64)]]);
        $this->get(route('docente.dashboard'))->assertOk();
        $this->get(route('school.alumnos.index'))->assertForbidden();
    }

    public function test_incorpora_nuevo_perfil_y_rol_en_membresia_existente_sin_duplicar_periodos(): void
    {
        $this->usuario->forceFill(['fecha_nacimiento' => '1990-01-01', 'email_verified_at' => now()])->save();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $invitacion = $this->solicitar($this->usuario, 'Alumno', $curso->id);
        $periodos = $this->membresia->periods()->get()->toJson();
        $token = $this->preparar($invitacion, $this->usuario);
        $this->aceptar($invitacion, $token)->assertOk();
        $this->assertSame(1, $this->usuario->memberships()->count());
        $this->assertSame($periodos, $this->membresia->periods()->get()->toJson());
        $this->assertSame(3, $this->membresia->rolePeriods()->count());
        $perfil = $this->membresia->student()->sole();
        $this->assertSame($curso->id, $perfil->inscripciones()->sole()->academic_year_course_id);
        $this->assertSame('cursando', $perfil->inscripciones()->sole()->status);
        $this->assertSame($this->membresia->id, $invitacion->fresh()->school_user_id);
    }

    public function test_token_solo_se_guarda_hasheado_no_se_filtra_a_sesion_notificaciones_o_serializacion(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $invitacion->fresh()->token_hash);
        $this->assertStringNotContainsString($token, json_encode(session()->all()));
        $this->assertStringNotContainsString($token, $titular->notifications()->sole()->getRawOriginal('data'));
        $this->assertArrayNotHasKey('token_hash', $invitacion->fresh()->toArray());
        $this->aceptar($invitacion, str_repeat('f', 64))->assertStatus(409);
        $this->assertFalse(session()->has('_old_input.token'));
    }

    public function test_otro_usuario_o_visitante_no_pueden_ver_preparar_ni_aceptar_la_invitacion(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $otro = $this->titular();
        $this->actingAs($otro)->get(route('invitaciones.show', $invitacion->id))->assertNotFound();
        $this->post(route('invitaciones.preparar', $invitacion->id), $this->contextoTitular())->assertNotFound();
        $this->aceptar($invitacion, $token)->assertNotFound();
        $this->post(route('logout'));
        $this->get(route('invitaciones.show', $invitacion->id))->assertRedirect(route('login'));
        $this->assertSame('pendiente', $invitacion->fresh()->estado);
    }

    public function test_aceptacion_consumida_es_idempotente_en_sus_efectos_y_no_reutiliza_token(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->aceptar($invitacion, $token)->assertOk();
        $despues = $this->cantidades();
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $this->assertSame($despues, $this->cantidades());
        $this->assertNull($invitacion->fresh()->token_hash);
    }

    public function test_nueva_invitacion_reutiliza_perfil_rol_y_periodos_ya_vigentes(): void
    {
        $titular = $this->titular();
        $una = $this->solicitar($titular);
        $token = $this->preparar($una, $titular);
        $this->aceptar($una, $token)->assertOk();
        $antes = $this->cantidades();
        $perfil = Profesors::where('user_id', $titular->id)->sole()->id;
        $otra = $this->solicitar($titular);
        $token = $this->preparar($otra, $titular);
        $this->aceptar($otra, $token)->assertOk();
        $this->assertSame($antes, $this->cantidades());
        $this->assertSame($perfil, Profesors::where('user_id', $titular->id)->sole()->id);
    }

    public function test_invitacion_y_token_vencidos_o_rotados_no_autorizan(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $viejo = $this->preparar($invitacion, $titular);
        $nuevo = $this->preparar($invitacion, $titular);
        $antes = $this->cantidades();
        $this->aceptar($invitacion, $viejo)->assertStatus(409);
        $invitacion->update(['token_expires_at' => now()->subSecond()]);
        $this->aceptar($invitacion, $nuevo)->assertStatus(409);
        $invitacion->update(['expires_at' => now()->subSecond()]);
        $this->post(route('invitaciones.preparar', $invitacion->id), $this->contextoTitular())->assertStatus(409);
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_revocacion_invalida_token_y_no_revoca_vinculos_aceptados(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->comoAdministrador();
        $this->postJson(route('school.invitaciones.revocar', $invitacion->id), ['context_token' => str_repeat('a', 64)])->assertOk();
        $this->assertSame($this->usuario->id, $invitacion->fresh()->revocada_por);
        $this->assertNotNull($invitacion->fresh()->revocada_at);
        $this->actingAs($titular);
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $nueva = $this->solicitar($titular);
        $token = $this->preparar($nueva, $titular);
        $this->aceptar($nueva, $token)->assertOk();
        $antes = $this->cantidades();
        $this->comoAdministrador();
        $this->postJson(route('school.invitaciones.revocar', $nueva->id), ['context_token' => str_repeat('a', 64)])->assertStatus(409);
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_no_asigna_roles_no_autorizados_ni_superadmin_institucional(): void
    {
        $titular = $this->titular();
        foreach (['Superadmin', 'Colegio', 'Padre', 'RolInexistente'] as $rol) {
            $this->postJson(route('school.invitaciones.store'), ['email' => $titular->email, 'rol_solicitado' => $rol, 'context_token' => str_repeat('a', 64)])->assertForbidden();
        }
        $this->assertSame(0, InvitacionInstitucional::count());
        $this->withSession($this->contexto($this->rol));
        $this->postJson(route('school.invitaciones.store'), ['email' => $titular->email, 'rol_solicitado' => 'Docente', 'context_token' => str_repeat('a', 64)])->assertForbidden();
    }

    public function test_permiso_de_rol_inactivo_no_se_acumula_y_rol_colegio_sin_permiso_no_solicita(): void
    {
        $this->colegio->revokePermissionTo(InvitacionInstitucionalService::PERMISO);
        $this->rol->givePermissionTo(InvitacionInstitucionalService::PERMISO);
        $this->postJson(route('school.invitaciones.store'), ['email' => 'prueba@example.test', 'rol_solicitado' => 'Docente', 'context_token' => str_repeat('a', 64)])->assertForbidden();
        $this->assertSame(0, InvitacionInstitucional::count());
    }

    public function test_revocacion_de_autorizacion_del_solicitante_se_revalida_al_aceptar(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $otroAdmin = $this->titular();
        $otroAdmin->update(['school_id' => $this->escuela->id]);
        $otraMembresia = SchoolUser::create(['school_id' => $this->escuela->id, 'user_id' => $otroAdmin->id, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($otraMembresia, ['starts_at' => now()->subDay()]);
        app(InstitutionRoleService::class)->asignar($otroAdmin, $otraMembresia, 'Colegio');
        app(InstitutionRoleService::class)->revocar($this->usuario, $this->membresia, $this->colegio->id);
        $antes = $this->cantidades();
        $this->aceptar($invitacion, $token)->assertForbidden();
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_revalida_permiso_institucion_y_curso_al_aceptar(): void
    {
        $titular = $this->titular();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $invitacion = $this->solicitar($titular, 'Alumno', $curso->id);
        $token = $this->preparar($invitacion, $titular);
        $this->colegio->revokePermissionTo(InvitacionInstitucionalService::PERMISO);
        $this->aceptar($invitacion, $token)->assertForbidden();
        $this->colegio->givePermissionTo(InvitacionInstitucionalService::PERMISO);
        DB::table('schools')->where('id', $this->escuela->id)->update(['is_active' => 0, 'estado' => 'suspendida']);
        $this->aceptar($invitacion, $token)->assertForbidden();
        DB::table('schools')->where('id', $this->escuela->id)->update(['is_active' => 1, 'estado' => 'activa']);
        $otra = $this->segundaInstitucion();
        DB::table('academic_years')->where('id', $curso->academic_year_id)->update(['school_id' => $otra->school_id]);
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $this->assertSame(0, $titular->memberships()->count());
    }

    public function test_cuenta_no_verificada_menor_edad_desconocida_o_futura_no_aceptan(): void
    {
        foreach (['2015-01-01', null, now()->addYears(25)->format('Y-m-d')] as $fecha) {
            $titular = $this->titular(['fecha_nacimiento' => $fecha]);
            $invitacion = $this->solicitar($titular);
            $this->actingAs($titular);
            $this->post(route('invitaciones.preparar', $invitacion->id), $this->contextoTitular())->assertStatus(409);
            $this->assertNull($invitacion->fresh()->token_hash);
        }
        $titular = $this->titular();
        $titular->forceFill(['email_verified_at' => null])->save();
        $invitacion = $this->solicitar($titular);
        $this->actingAs($titular);
        $this->post(route('invitaciones.preparar', $invitacion->id), $this->contextoTitular())->assertForbidden();
        $this->get(route('invitaciones.show', $invitacion->id))->assertOk()->assertSee(route('verification.resend'));
    }

    public function test_cambio_de_email_o_conflicto_documental_no_vincula_identidades(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $emailAnterior = $titular->email;
        $titular->update(['email' => uniqid('cambiado-').'@example.test']);
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $titular->update(['email' => $emailAnterior]);
        $this->titular(['numero_documento' => $titular->numero_documento, 'tipo_documento' => null, 'pais_documento' => null]);
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $this->assertSame(0, $titular->memberships()->count());
    }

    public function test_no_reactiva_membresias_finalizadas_suspendidas_o_sin_periodo_vigente(): void
    {
        foreach (['finalizada', 'suspendida', 'revocada', 'activa'] as $estado) {
            $titular = $this->titular();
            $membresia = SchoolUser::create(['user_id' => $titular->id, 'school_id' => $this->escuela->id, 'status' => $estado]);
            $invitacion = $this->solicitar($titular);
            $token = $this->preparar($invitacion, $titular);
            $antes = $this->cantidades();
            $this->aceptar($invitacion, $token)->assertStatus(409);
            $this->assertSame($antes, $this->cantidades());
            $this->assertSame($estado, $membresia->fresh()->status);
        }
    }

    public function test_falla_de_inscripcion_revierte_toda_la_vinculacion_y_no_consume_invitacion(): void
    {
        $titular = $this->titular();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $invitacion = $this->solicitar($titular, 'Alumno', $curso->id);
        $token = $this->preparar($invitacion, $titular);
        $antes = $this->cantidades();
        Event::listen('eloquent.creating: '.AcademicYearCourseStudent::class, function () { throw new \RuntimeException('Falla de inscripción simulada.'); });
        $this->withoutExceptionHandling();
        try {
            $this->aceptar($invitacion, $token);
            $this->fail('La falla de inscripción no se propagó.');
        } catch (\RuntimeException $e) { $this->assertSame('Falla de inscripción simulada.', $e->getMessage()); }
        $this->assertSame($antes, $this->cantidades());
        $this->assertSame('pendiente', $invitacion->fresh()->estado);
        $this->assertSame(hash('sha256', $token), $invitacion->fresh()->token_hash);
    }

    public function test_las_altas_distinguen_identidad_nueva_y_solicitud_sin_pedir_datos_globales(): void
    {
        $titular = $this->titular();
        foreach ([['school.alumnos.create', 'Alumno'], ['school.docentes.create', 'Docente']] as [$ruta, $rol]) {
            $this->comoAdministrador();
            $datos = ['tipo_alta' => 'existente', 'email' => $titular->email, 'context_token' => str_repeat('a', 64)];
            if ($rol === 'Alumno') { $datos['academic_year_course_id'] = $this->crearCursoCiclo($this->escuela->id)->id; }
            $this->postJson(route($ruta), $datos)->assertStatus(202)->assertJsonPath('message', InvitacionInstitucionalService::MENSAJE);
        }
        $this->assertSame(0, $titular->memberships()->count());
        $this->assertSame(2, InvitacionInstitucional::where('destinatario_id', $titular->id)->count());
        $this->get(route('school.alumnos.new'))->assertOk()->assertSee('name="tipo_alta"', false);
        $this->get(route('school.docentes.new'))->assertOk()->assertSee('name="tipo_alta"', false);
    }

    public function test_contextos_ausentes_o_manipulados_no_permiten_solicitar_o_aceptar(): void
    {
        $titular = $this->titular();
        $this->postJson(route('school.invitaciones.store'), ['email' => $titular->email, 'rol_solicitado' => 'Docente'])->assertStatus(409);
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->postJson(route('invitaciones.aceptar', $invitacion->id), ['token' => $token])->assertStatus(409);
        $this->postJson(route('invitaciones.aceptar', $invitacion->id), ['token' => $token, 'context_token' => 'manipulado'])->assertStatus(409);
        $this->assertSame('pendiente', $invitacion->fresh()->estado);
    }

    public function test_login_con_invitacion_pendiente_llega_a_bandeja_sin_habilitar_modulos_legacy(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $titular->email, 'password' => 'clave-personal'])->assertRedirect(route('invitaciones.index'));
        $this->get(route('invitaciones.show', $invitacion->id))->assertOk();
        $this->get(route('school.dashboard'))->assertForbidden();
    }

    public function test_verificacion_de_correo_reutiliza_flujo_firmado_y_no_notifica_servicios_reales_en_pruebas(): void
    {
        Notification::fake();
        $titular = $this->titular();
        $titular->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($titular);
        $this->post(route('verification.resend'))->assertRedirect();
        Notification::assertSentTo($titular, VerifyEmail::class);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), ['id' => $titular->id, 'hash' => sha1($titular->email)]);
        $this->get($url)->assertRedirect();
        $this->assertNotNull($titular->fresh()->email_verified_at);
    }

    public function test_indice_unico_de_pendientes_y_bloqueo_real_entre_dos_conexiones_ave(): void
    {
        $invitacion = $this->solicitar($this->titular());
        $datos = $invitacion->getAttributes();
        $datos['id'] = (string) \Illuminate\Support\Str::uuid();
        try {
            DB::table('invitaciones_institucionales')->insert($datos);
            $this->fail('Se aceptó una invitación pendiente duplicada.');
        } catch (QueryException $e) { $this->assertSame(1062, $e->errorInfo[1]); }
        $config = config('database.connections.'.config('database.default'));
        config(['database.connections.concurrencia_invitaciones' => $config]);
        $otra = DB::connection('concurrencia_invitaciones');
        $this->assertSame('ave', $otra->getDatabaseName());
        try {
            $otra->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $otra->beginTransaction();
            try {
                $otra->table('schools')->where('id', $this->escuela->id)->lockForUpdate()->first();
                $this->fail('La segunda conexión atravesó el bloqueo institucional.');
            } catch (QueryException $e) { $this->assertSame(1205, $e->errorInfo[1]); }
        } finally {
            if ($otra->transactionLevel() > 0) { $otra->rollBack(); }
            DB::purge('concurrencia_invitaciones');
        }
    }

    public function test_reutiliza_inscripcion_activa_y_no_reabre_una_inscripcion_finalizada(): void
    {
        $titular = $this->titular();
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $primera = $this->solicitar($titular, 'Alumno', $curso->id);
        $token = $this->preparar($primera, $titular);
        $this->aceptar($primera, $token)->assertOk();
        $perfil = Students::where('user_id', $titular->id)->sole();
        $inscripcion = $perfil->inscripciones()->sole();
        $antes = $this->cantidades();
        $segunda = $this->solicitar($titular, 'Alumno', $curso->id);
        $token = $this->preparar($segunda, $titular);
        $this->aceptar($segunda, $token)->assertOk();
        $this->assertSame($antes, $this->cantidades());
        $this->assertSame($inscripcion->id, $perfil->inscripciones()->sole()->id);
        $inscripcion->update(['status' => 'retirado']);
        $tercera = $this->solicitar($titular, 'Alumno', $curso->id);
        $token = $this->preparar($tercera, $titular);
        $this->aceptar($tercera, $token)->assertStatus(409);
        $this->assertSame('retirado', $inscripcion->fresh()->status);
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_no_reincorpora_un_perfil_cuyo_rol_fue_revocado(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->aceptar($invitacion, $token)->assertOk();
        $membresia = SchoolUser::findOrFail($invitacion->fresh()->school_user_id);
        $rol = $membresia->rolePeriods()->sole()->role_id;
        app(InstitutionRoleService::class)->revocar($titular, $membresia, $rol);
        $perfil = Profesors::where('school_user_id', $membresia->id)->sole()->id;
        $antes = $this->cantidades();
        $nueva = $this->solicitar($titular);
        $token = $this->preparar($nueva, $titular);
        $this->aceptar($nueva, $token)->assertStatus(409);
        $this->assertSame($antes, $this->cantidades());
        $this->assertDatabaseHas('profesors', ['id' => $perfil, 'school_user_id' => $membresia->id]);
        $this->assertSame('revocada', $membresia->rolePeriods()->sole()->status);
    }

    public function test_no_acepta_referencias_ajenas_identificadores_o_datos_personales_en_la_solicitud(): void
    {
        $titular = $this->titular();
        $otra = $this->segundaInstitucion();
        $curso = $this->crearCursoCiclo($otra->school_id);
        $this->postJson(route('school.invitaciones.store'), ['email' => $titular->email, 'rol_solicitado' => 'Alumno', 'academic_year_course_id' => $curso->id, 'context_token' => str_repeat('a', 64)])->assertStatus(409);
        foreach (['user_id' => $titular->id, 'school_id' => $otra->school_id, 'fecha_nacimiento' => '1990-01-01', 'telefono' => '999'] as $campo => $valor) {
            $this->postJson(route('school.invitaciones.store'), ['email' => $titular->email, 'rol_solicitado' => 'Docente', $campo => $valor, 'context_token' => str_repeat('a', 64)])->assertStatus(422)->assertJsonValidationErrors($campo);
        }
        $this->assertSame(0, InvitacionInstitucional::count());
        $this->assertSame(0, $titular->memberships()->count());
    }

    public function test_revalida_edad_y_correo_verificado_despues_de_emitir_el_token(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $titular->update(['fecha_nacimiento' => '2015-01-01']);
        $this->aceptar($invitacion, $token)->assertStatus(409);
        $titular->forceFill(['fecha_nacimiento' => '1990-01-01', 'email_verified_at' => null])->save();
        $this->aceptar($invitacion, $token)->assertForbidden();
        $this->assertSame(0, $titular->memberships()->count());
        $this->assertSame('pendiente', $invitacion->fresh()->estado);
    }

    public function test_aceptacion_con_csrf_real_y_token_de_contexto_no_permite_sustituir_el_rol(): void
    {
        $titular = $this->titular();
        $invitacion = $this->solicitar($titular);
        $token = $this->preparar($invitacion, $titular);
        $this->withSession(['_token' => 'csrf-de-prueba']);
        $this->app['env'] = 'local';
        try {
            $this->aceptar($invitacion, $token)->assertStatus(419);
            $datos = array_merge($this->contextoTitular(), ['_token' => 'csrf-de-prueba', 'token' => $token, 'rol_solicitado' => 'Superadmin']);
            $this->postJson(route('invitaciones.aceptar', $invitacion->id), $datos)->assertStatus(422);
            unset($datos['rol_solicitado']);
            $this->postJson(route('invitaciones.aceptar', $invitacion->id), $datos)->assertOk();
        } finally { $this->app['env'] = 'testing'; }
        $this->assertSame('Docente', $invitacion->fresh()->rol_solicitado);
    }

    public function test_limite_de_solicitudes_no_permita_enumeracion_masiva_por_cuentas(): void
    {
        $datos = ['email' => 'sin-cuenta@example.test', 'rol_solicitado' => 'Docente', 'context_token' => str_repeat('a', 64)];
        for ($i = 0; $i < 30; $i++) { $this->postJson(route('school.invitaciones.store'), $datos)->assertStatus(202); }
        $this->postJson(route('school.invitaciones.store'), $datos)->assertStatus(429);
        $this->assertSame(1, InvitacionInstitucional::count());
    }

    public function test_servicio_de_roles_no_admite_superadmin_institucional_ni_usuario_de_otra_membresia(): void
    {
        $titular = $this->titular();
        $membresia = SchoolUser::create(['user_id' => $titular->id, 'school_id' => $this->escuela->id, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()]);
        $antes = $this->cantidades();
        Role::firstOrCreate(['name' => 'Superadmin', 'team_id' => 0, 'guard_name' => 'web']);
        foreach ([[$this->membresia, 'Superadmin'], [$this->membresia, 'superadmin'], [$this->membresia, 'SÚPERADMIN'], [$membresia, 'Docente']] as [$destino, $rol]) {
            try {
                app(InstitutionRoleService::class)->asignar($this->usuario, $destino, $rol);
                $this->fail('Se permitió una asignación institucional indebida.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        }
        $this->assertSame($antes, $this->cantidades());
    }

    public function test_invitacion_pendiente_no_atrapa_al_usuario_ni_reinicia_contexto_validado(): void
    {
        $this->usuario->forceFill(['fecha_nacimiento' => '1990-01-01', 'email_verified_at' => now()])->save();
        $this->solicitar($this->usuario);
        $token = session(InstitutionContextService::SESSION_TOKEN);
        $this->get(route('home'))->assertRedirect(route('invitaciones.index'));
        $this->get(route('home', ['continuar' => 1]))->assertRedirect(route('school.dashboard'));
        $this->assertSame($token, session(InstitutionContextService::SESSION_TOKEN));
        $this->assertSame($this->colegio->id, session(InstitutionContextService::SESSION_ROLE));
        $this->withSession(['institution_context' => ['token' => str_repeat('b', 64)]]);
        $this->get(route('home', ['continuar' => 1]))->assertRedirect(route('institution.context.index'));
        $this->post(route('institution.context.switch'), ['school_id' => $this->escuela->id, 'role_id' => $this->colegio->id, 'context_token' => str_repeat('b', 64)])
            ->assertRedirect(route('home', ['continuar' => 1]));
        $this->get(route('home', ['continuar' => 1]))->assertRedirect(route('school.dashboard'));
    }
}
