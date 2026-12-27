<?php

namespace Tests\Feature;

use App\Models\Parentesco;
use App\Models\ResponsabilidadAlumno;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Services\ResponsabilidadAlumnoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class ResponsabilidadesAlumnosTest extends InstitutionTestCase
{
    private $admin;
    private $adminInicial;
    private $cantidadesIniciales;

    public static function institucionesInactivas(): array
    {
        return [['suspendida'], ['cerrada']];
    }

    /** @dataProvider institucionesInactivas */
    public function test_adulto_retira_consentimiento_propio_en_institucion_inactiva_sin_reabrir_accesos(string $estado): void
    {
        $alumno = $this->alumno(['fecha_nacimiento' => '1990-01-01']);
        $responsable = $this->cuenta();
        $r = $this->conceder($alumno, $responsable);
        $this->decision($r, $alumno->user, 'consentir');
        $otroAlumno = $this->alumno();
        $otra = $this->conceder($otroAlumno, $responsable);
        $this->assertTrue($this->efectiva($r));
        $this->assertTrue($this->efectiva($otra));
        $vinculos = DB::table('padres_hijos')->get()->toJson();
        $otraAntes = $otra->fresh()->getRawOriginal();
        $roles = DB::table('school_user_role_periods')->get()->toJson();
        $this->escuela->forceFill(['estado' => $estado, 'version_institucional' => $this->escuela->version_institucional + 1])->save();
        foreach (['aceptar', 'consentir'] as $accion) {
            $this->actingAs($accion === 'aceptar' ? $responsable : $alumno->user)
                ->withSession(['institution_context' => ['token' => str_repeat('r', 64)]]);
            $this->postJson(route('responsabilidades.preparar', $r->id), ['accion' => $accion, 'context_token' => str_repeat('r', 64)])
                ->assertForbidden();
        }
        $this->actingAs($responsable)->withSession(['institution_context' => ['token' => str_repeat('r', 64)]]);
        $this->postJson(route('responsabilidades.preparar', $r->id), ['accion' => 'retirar', 'context_token' => str_repeat('r', 64)])
            ->assertNotFound();
        $token = $this->preparar($r, $alumno->user, 'retirar');
        $this->postJson(route('responsabilidades.responder', $r->id), ['accion' => 'retirar', 'token' => $token])->assertStatus(409);
        $this->responder($r, 'consentir', $token)->assertForbidden();
        $this->responder($r, 'retirar', str_repeat('0', 64))->assertStatus(409);
        $this->assertNull($r->fresh()->consentimiento_retirado_at);
        $this->responder($r, 'retirar', $token)->assertOk();
        $this->responder($r, 'retirar', $token)->assertStatus(409);
        $this->assertNotNull($r->fresh()->consentimiento_retirado_at);
        $this->assertDatabaseHas('operaciones_responsabilidades', ['responsabilidad_id' => $r->id, 'operacion' => 'retirar', 'responsable_id' => $alumno->user_id]);
        $periodo = DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->first();
        $this->assertNotNull($periodo->fin);
        $this->assertSame($alumno->user_id, $periodo->ended_by);
        $this->assertSame('Retiro de consentimiento del alumno adulto', $periodo->motivo_cierre);
        $this->assertSame($vinculos, DB::table('padres_hijos')->get()->toJson());
        $this->assertSame($otraAntes, $otra->fresh()->getRawOriginal());
        $this->assertSame($roles, DB::table('school_user_role_periods')->get()->toJson());
        $this->getJson(route('school.alumnos.index'))->assertForbidden();
        $this->escuela->refresh()->forceFill(['estado' => 'activa', 'version_institucional' => $this->escuela->version_institucional + 1])->save();
        $this->assertFalse($this->efectiva($r));
        $this->assertTrue($this->efectiva($otra));
        $this->assertSame(0, DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->whereNull('fin')->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['padres_hijos', 'responsabilidades_alumnos', 'roles_responsabilidades'] as $tabla) {
            $this->cantidadesIniciales[$tabla] = DB::table($tabla)->count();
        }
        foreach (['Padre', 'Alumno', 'Docente', 'Colegio'] as $nombre) {
            Role::firstOrCreate(['name' => $nombre, 'team_id' => 0, 'guard_name' => 'web']);
        }
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $colegio->givePermissionTo(ResponsabilidadAlumnoService::PERMISO);
        $this->admin = $this->adminInicial = [$this->usuario, $this->membresia, $colegio];
    }

    private function cuenta(array $datos = []): User
    {
        $u = User::create(array_merge([
            'name' => 'Persona', 'email' => uniqid('familia-').'@example.test', 'password' => bcrypt('prueba'),
            'fecha_nacimiento' => '1980-01-01',
        ], $datos));
        $u->forceFill(['email_verified_at' => now()])->save();
        return $u->fresh();
    }

    private function cantidadCreada(string $tabla): int
    {
        return DB::table($tabla)->count() - $this->cantidadesIniciales[$tabla];
    }

    private function membresia(User $u, int $school): SchoolUser
    {
        $m = SchoolUser::create(['user_id' => $u->id, 'school_id' => $school, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($m, ['starts_at' => now()->subDay()]);
        return $m;
    }

    private function alumno(array $datos = [], ?int $school = null): Students
    {
        $school = $school ?: $this->admin[1]->school_id;
        $u = $this->cuenta(array_merge(['fecha_nacimiento' => now()->subYears(12)->toDateString(), 'school_id' => $school], $datos));
        $m = $this->membresia($u, $school);
        app(InstitutionRoleService::class)->asignar($u, $m, 'Alumno');
        return Students::create(['user_id' => $u->id, 'school_id' => $school, 'school_user_id' => $m->id]);
    }

    private function comoAdmin(): void
    {
        $this->actingAs($this->admin[0])->withSession($this->contexto($this->admin[2], $this->admin[1]));
    }

    private function solicitar(Students $alumno, $responsable, string $parentesco = 'sin_parentesco'): ResponsabilidadAlumno
    {
        $this->comoAdmin();
        $respuesta = $this->postJson(route('school.responsabilidades.solicitar'), [
            'student_id' => $alumno->id, 'email' => $responsable instanceof User ? $responsable->email : $responsable,
            'parentesco_declarado' => $parentesco, 'context_token' => str_repeat('a', 64),
        ])->assertStatus(202);
        return ResponsabilidadAlumno::findOrFail($respuesta->json('referencia'));
    }

    private function datosOperacion(ResponsabilidadAlumno $r, string $operacion): array
    {
        return [
            'operacion' => $operacion, 'motivo' => 'Decisión de prueba', 'operacion_id' => (string) Str::uuid(),
            'version' => app(ResponsabilidadAlumnoService::class)->version($r), 'context_token' => str_repeat('a', 64),
            'tipo_verificacion' => 'Revisión presencial', 'referencia_interna' => 'REF-INTERNA',
        ];
    }

    private function operar(ResponsabilidadAlumno $r, string $operacion)
    {
        $this->comoAdmin();
        return $this->postJson(route('school.responsabilidades.operar', $r->id), $this->datosOperacion($r, $operacion));
    }

    private function preparar(ResponsabilidadAlumno $r, User $u, string $accion): string
    {
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $this->get(route('responsabilidades.index'))->assertOk();
        return $this->post(route('responsabilidades.preparar', $r->id), [
            'accion' => $accion, 'context_token' => session(InstitutionContextService::SESSION_TOKEN),
        ])->assertOk()->viewData('token');
    }

    private function responder(ResponsabilidadAlumno $r, string $accion, string $token)
    {
        return $this->postJson(route('responsabilidades.responder', $r->id), [
            'accion' => $accion, 'token' => $token, 'context_token' => session(InstitutionContextService::SESSION_TOKEN),
        ]);
    }

    private function decision(ResponsabilidadAlumno $r, User $u, string $accion): void
    {
        $this->responder($r, $accion, $this->preparar($r, $u, $accion))->assertOk();
    }

    private function conceder(Students $alumno, User $u): ResponsabilidadAlumno
    {
        $r = $this->solicitar($alumno, $u);
        $this->operar($r, 'aprobar')->assertOk();
        $this->decision($r, $u, 'aceptar');
        return $r->fresh();
    }

    private function efectiva(ResponsabilidadAlumno $r): bool
    {
        return app(ResponsabilidadAlumnoService::class)->efectiva($r->fresh());
    }

    private function contextoPadre(User $u, int $school): void
    {
        $ctx = app(InstitutionContextService::class)->contextosValidos($u)->first(function ($c) use ($school) {
            return $c['school_id'] === $school && $c['role']->name === 'Padre';
        });
        $this->assertNotNull($ctx);
        $this->actingAs($u)->withSession(['institution_context' => [
            'school_id' => $school, 'role_id' => $ctx['role_id'], 'role_period_id' => $ctx['role_period_id'], 'token' => str_repeat('b', 64),
            'institution_version' => $ctx['institution_version'],
        ]]);
    }

    private function segundaEscuela(): Schools
    {
        $u = $this->cuenta();
        $school = Schools::create(['estado' => 'activa', 'name' => 'Segundo colegio', 'description' => 'Prueba', 'user_id' => $u->id]);
        $u->update(['school_id' => $school->id]);
        $m = $this->membresia($u, $school->id);
        $p = app(InstitutionRoleService::class)->asignar($u, $m, 'Colegio');
        $rol = Role::findOrFail($p->role_id);
        $rol->givePermissionTo(ResponsabilidadAlumnoService::PERMISO);
        $this->admin = [$u, $m, $rol];
        return $school;
    }

    public function test_aprobacion_aceptacion_y_efectividad_son_independientes(): void
    {
        $a = $this->alumno(); $u = $this->cuenta();
        $r = $this->solicitar($a, $u);
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(0, $this->cantidadCreada('padres_hijos'));
        $this->operar($r, 'aprobar')->assertOk();
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(0, $u->memberships()->count());
        $this->decision($r, $u, 'aceptar');
        $this->assertTrue($this->efectiva($r));
        $this->assertSame(1, $this->cantidadCreada('padres_hijos'));
        $this->assertNotNull($r->fresh()->aprobada_at);
        $this->assertNotNull($r->fresh()->aceptada_at);
        $this->assertSame($this->usuario->id, $r->fresh()->aprobada_por);
        $this->assertSame('REF-INTERNA', $r->fresh()->referencia_interna);
        $this->contextoPadre($u, $a->school_id);
        $this->get(route('padres.alumnos.autorizacion', $a->id))->assertOk()->assertDontSee('alergias');
    }

    public function test_dos_responsables_y_revocacion_independiente(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $v = $this->cuenta();
        $r = $this->conceder($a, $u); $s = $this->conceder($a, $v);
        $this->assertTrue($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
        $this->operar($r, 'revocar')->assertOk();
        $this->assertFalse($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
        $this->assertSame(2, $this->cantidadCreada('padres_hijos'));
        $this->assertSame(2, $this->cantidadCreada('responsabilidades_alumnos'));
    }

    public function test_dos_hijos_conservan_rol_al_revocar_un_vinculo(): void
    {
        $u = $this->cuenta(); $a = $this->alumno(); $b = $this->alumno();
        $r = $this->conceder($a, $u); $s = $this->conceder($b, $u);
        $this->operar($r, 'revocar')->assertOk();
        $this->assertTrue($this->efectiva($s));
        $this->contextoPadre($u, $a->school_id);
        $this->get(route('padres.alumnos.autorizacion', $a->id))->assertForbidden();
        $this->get(route('padres.alumnos.autorizacion', $b->id))->assertOk();
        $this->assertSame(1, $u->memberships()->count());
    }

    public function test_responsable_con_hijos_en_dos_instituciones_y_aislamiento(): void
    {
        $u = $this->cuenta(); $a = $this->alumno(); $r = $this->conceder($a, $u);
        $school = $this->segundaEscuela(); $b = $this->alumno(); $s = $this->conceder($b, $u);
        $this->assertTrue($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
        $this->assertSame(2, $u->memberships()->count());
        $this->contextoPadre($u, $a->school_id);
        $this->get(route('padres.alumnos.autorizacion', $a->id))->assertOk();
        $this->get(route('padres.alumnos.autorizacion', $b->id))->assertForbidden();
        $this->contextoPadre($u, $school->id);
        $this->get(route('padres.alumnos.autorizacion', $b->id))->assertOk();
        $this->get(route('padres.dashboard'))->assertForbidden();
        $this->operar($s, 'revocar')->assertOk();
        $this->assertTrue($this->efectiva($r));
    }

    public function test_docente_padre_reutiliza_cuenta_y_preserva_rol_docente(): void
    {
        $u = $this->cuenta(['school_id' => $this->escuela->id]);
        $m = $this->membresia($u, $this->escuela->id);
        $p = app(InstitutionRoleService::class)->asignar($u, $m, 'Docente');
        $antes = $u->fresh()->getRawOriginal(); $cantidad = User::count();
        $r = $this->conceder($this->alumno(), $u);
        $this->assertSame($cantidad + 1, User::count());
        $this->assertSame($antes, $u->fresh()->getRawOriginal());
        $this->assertSame($m->id, $r->school_user_id);
        $this->operar($r, 'revocar')->assertOk();
        $this->assertSame('activa', $p->fresh()->status);
        $this->assertSame(1, app(InstitutionContextService::class)->contextosValidos($u)->count());
    }

    public function test_rol_padre_independiente_no_se_revoca(): void
    {
        $u = $this->cuenta(); $m = $this->membresia($u, $this->escuela->id);
        $p = app(InstitutionRoleService::class)->asignar($u, $m, 'Padre');
        $r = $this->conceder($this->alumno(), $u);
        $this->operar($r, 'revocar')->assertOk();
        $this->assertSame('activa', $p->fresh()->status);
        $this->assertSame(0, $this->cantidadCreada('roles_responsabilidades'));
    }

    public function test_alumno_adulto_exige_consentimiento_y_puede_retirarlo(): void
    {
        $a = $this->alumno(['fecha_nacimiento' => '1990-01-01']); $u = $this->cuenta();
        $r = $this->conceder($a, $u);
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(0, $u->memberships()->count());
        $this->decision($r, $a->user, 'consentir');
        $this->assertTrue($this->efectiva($r));
        $this->decision($r, $a->user, 'retirar');
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(1, $this->cantidadCreada('padres_hijos'));
        $this->assertNotNull(DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->value('fin'));
        $this->decision($r, $a->user, 'consentir');
        $this->assertTrue($this->efectiva($r));
        $this->assertSame(2, DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->count());
    }

    public function test_consentimiento_previo_no_sustituye_aceptacion(): void
    {
        $a = $this->alumno(['fecha_nacimiento' => '1990-01-01']); $u = $this->cuenta();
        $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $this->decision($r, $a->user, 'consentir');
        $this->assertFalse($this->efectiva($r));
        $this->decision($r, $u, 'aceptar');
        $this->assertTrue($this->efectiva($r));
    }

    public function test_transicion_a_adulto_invalida_acceso_sin_tarea_programada(): void
    {
        $this->travelTo(now()->addDay()->startOfDay());
        $a = $this->alumno(['fecha_nacimiento' => now()->subYears(18)->addDay()->toDateString()]); $u = $this->cuenta();
        $r = $this->conceder($a, $u);
        $this->assertTrue($this->efectiva($r));
        $this->contextoPadre($u, $a->school_id);
        $this->travel(1)->days();
        $this->assertFalse($this->efectiva($r));
        $this->get(route('padres.alumnos.autorizacion', $a->id))->assertForbidden();
        $this->decision($r, $a->user, 'consentir');
        $this->assertTrue($this->efectiva($r));
        $this->travelBack();
    }

    public function test_edad_desconocida_o_futura_no_concede_acceso(): void
    {
        foreach ([null, now()->addYear()->toDateString()] as $fecha) {
            $r = $this->conceder($this->alumno(['fecha_nacimiento' => $fecha]), $this->cuenta());
            $this->assertFalse($this->efectiva($r));
            $this->assertNull($r->school_user_id);
        }
    }

    public function test_autoaprobacion_y_aceptacion_sin_aprobar_son_rechazadas(): void
    {
        $this->usuario->forceFill(['fecha_nacimiento' => '1980-01-01', 'email_verified_at' => now()])->save();
        $r = $this->solicitar($this->alumno(), $this->usuario);
        $this->operar($r, 'aprobar')->assertForbidden();
        $this->actingAs($this->usuario)->withSession($this->contexto($this->admin[2]));
        $this->postJson(route('responsabilidades.preparar', $r->id), ['accion' => 'aceptar', 'context_token' => str_repeat('a', 64)])->assertStatus(409);
        $this->assertNull($r->fresh()->aprobada_at);
    }

    public function test_un_responsable_no_puede_revocar_al_otro_ni_ver_su_solicitud(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $v = $this->cuenta();
        $r = $this->conceder($a, $u); $s = $this->conceder($a, $v);
        $this->contextoPadre($u, $a->school_id);
        $this->get(route('responsabilidades.show', $s->id))->assertNotFound();
        $this->postJson(route('school.responsabilidades.operar', $s->id), array_merge($this->datosOperacion($s, 'revocar'), ['context_token' => str_repeat('b', 64)]))->assertForbidden();
        $this->assertTrue($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
    }

    public function test_alumno_no_vinculado_y_rol_padre_solo_no_otorgan_acceso(): void
    {
        $u = $this->cuenta(); $a = $this->alumno(); $b = $this->alumno();
        $this->conceder($a, $u); $this->contextoPadre($u, $a->school_id);
        $this->get(route('padres.alumnos.autorizacion', $b->id))->assertForbidden();
        $this->get(route('padres.alumnos.autorizacion', 999999999))->assertForbidden();
    }

    public function test_solicitudes_repetidas_no_duplican_y_no_enumeran_cuentas(): void
    {
        $a = $this->alumno(); $u = $this->cuenta();
        $r = $this->solicitar($a, $u); $s = $this->solicitar($a, $u);
        $v = $this->solicitar($a, 'sin-cuenta@example.test');
        $this->assertSame($r->id, $s->id);
        $this->assertNull($v->destinatario_id);
        $this->assertSame(2, $this->cantidadCreada('responsabilidades_alumnos'));
        $this->assertSame(0, $this->cantidadCreada('padres_hijos'));
    }

    public function test_contexto_y_permiso_de_otro_rol_no_autorizan(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u);
        $datos = $this->datosOperacion($r, 'aprobar'); $datos['context_token'] = 'obsoleto';
        $this->postJson(route('school.responsabilidades.operar', $r->id), $datos)->assertStatus(409);
        $this->admin[2]->revokePermissionTo(ResponsabilidadAlumnoService::PERMISO);
        $this->rol->givePermissionTo(ResponsabilidadAlumnoService::PERMISO);
        $this->operar($r, 'aprobar')->assertForbidden();
        $this->assertNull($r->fresh()->aprobada_at);
    }

    public function test_suspension_revision_y_renovacion_preservan_historial(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->conceder($a, $u);
        $this->operar($r, 'revision')->assertOk();
        $this->assertFalse($this->efectiva($r));
        $this->operar($r, 'renovar')->assertOk(); $this->operar($r, 'aprobar')->assertOk();
        $this->decision($r, $u, 'aceptar');
        $this->assertTrue($this->efectiva($r));
        $this->operar($r, 'suspender')->assertOk();
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(2, DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->count());
        $this->assertSame(1, $this->cantidadCreada('padres_hijos'));
        $this->assertGreaterThan(6, DB::table('operaciones_responsabilidades')->where('responsabilidad_id', $r->id)->count());
    }

    public function test_uuid_y_version_impiden_repetir_efectos_y_operaciones_obsoletas(): void
    {
        $r = $this->solicitar($this->alumno(), $this->cuenta()); $datos = $this->datosOperacion($r, 'aprobar');
        $ruta = route('school.responsabilidades.operar', $r->id);
        $this->postJson($ruta, $datos)->assertOk(); $this->postJson($ruta, $datos)->assertOk();
        $this->assertSame(2, DB::table('operaciones_responsabilidades')->where('responsabilidad_id', $r->id)->count());
        $datos['operacion_id'] = (string) Str::uuid(); $datos['operacion'] = 'revocar';
        $this->postJson($ruta, $datos)->assertStatus(409);
    }

    public function test_aceptacion_rechaza_token_rotado_reutilizado_y_correo_sin_verificar(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $viejo = $this->preparar($r, $u, 'aceptar'); $nuevo = $this->preparar($r, $u, 'aceptar');
        $this->responder($r, 'aceptar', $viejo)->assertStatus(409);
        $u->forceFill(['email_verified_at' => null])->save();
        $this->responder($r, 'aceptar', $nuevo)->assertForbidden();
        $u->forceFill(['email_verified_at' => now()])->save();
        $this->responder($r, 'aceptar', $nuevo)->assertOk();
        $this->responder($r, 'aceptar', $nuevo)->assertStatus(409);
    }

    public function test_error_al_activar_revierte_aceptacion_membresia_parentesco_y_rol(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $token = $this->preparar($r, $u, 'aceptar');
        Event::listen(\Illuminate\Database\Events\QueryExecuted::class, function ($q) {
            if (strpos($q->sql, 'insert into `periodos_responsabilidades`') === 0) { throw new \RuntimeException('Falla simulada'); }
        });
        $this->withoutExceptionHandling();
        try { $this->responder($r, 'aceptar', $token); $this->fail('No falló'); }
        catch (\RuntimeException $e) { $this->assertSame('Falla simulada', $e->getMessage()); }
        $this->assertNull($r->fresh()->aceptada_at);
        $this->assertSame(0, $this->cantidadCreada('padres_hijos')); $this->assertSame(0, $u->memberships()->count());
        $this->assertSame(0, $this->cantidadCreada('roles_responsabilidades'));
        $this->assertNotNull($r->fresh()->token_hash);
    }

    public function test_traslado_preserva_parentesco_y_destino_requiere_autorizacion_propia(): void
    {
        $u = $this->cuenta(); $a = $this->alumno(); $r = $this->conceder($a, $u);
        $parentesco = Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->getRawOriginal();
        $otra = $this->segundaEscuela();
        $m = $this->membresia($a->user, $otra->id);
        app(InstitutionRoleService::class)->asignar($a->user, $m, 'Alumno');
        $destino = Students::create(['user_id' => $a->user_id, 'school_id' => $otra->id, 'school_user_id' => $m->id]);
        $this->comoAdmin();
        $this->get(route('school.responsabilidades.show', $r->id))->assertNotFound();
        $s = $this->conceder($destino, $u);
        $this->assertSame($r->parentesco_id, $s->parentesco_id);
        $this->assertSame($parentesco, Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->getRawOriginal());
        $this->admin = $this->adminInicial; $this->comoAdmin();
        $this->admin[2]->givePermissionTo(\App\Services\VigenciaPerfilService::PERMISO);
        $this->postJson(route('school.perfiles.vigencia.store', ['alumno', $a->id]), [
            'operacion' => 'traslado', 'motivo' => 'Traslado', 'periodo_id' => $a->periodos()->latest('id')->value('id'),
            'operacion_id' => (string) Str::uuid(), 'context_token' => str_repeat('a', 64),
        ])->assertOk();
        $this->assertFalse($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
        $this->assertSame($parentesco, Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->getRawOriginal());
        $this->assertSame(2, $this->cantidadCreada('responsabilidades_alumnos'));
    }

    public function test_reincorporacion_no_reactiva_responsabilidad_anterior(): void
    {
        $u = $this->cuenta(); $a = $this->alumno(); $r = $this->conceder($a, $u);
        $this->comoAdmin(); $this->admin[2]->givePermissionTo(\App\Services\VigenciaPerfilService::PERMISO);
        foreach (['baja', 'reincorporar'] as $accion) {
            $this->postJson(route('school.perfiles.vigencia.store', ['alumno', $a->id]), [
                'operacion' => $accion, 'motivo' => 'Vigencia del alumno', 'periodo_id' => $a->periodos()->latest('id')->value('id'),
                'operacion_id' => (string) Str::uuid(), 'context_token' => str_repeat('a', 64),
            ])->assertOk();
        }
        $this->assertFalse($this->efectiva($r));
        $this->operar($r, 'renovar')->assertOk(); $this->operar($r, 'aprobar')->assertOk();
        $this->decision($r, $u, 'aceptar');
        $this->assertTrue($this->efectiva($r));
        $this->assertSame(2, DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->count());
    }

    public function test_parentesco_global_no_se_reescribe_por_otro_colegio(): void
    {
        $u = $this->cuenta(); $a = $this->alumno();
        $r = $this->solicitar($a, $u, 'tutor'); $this->operar($r, 'aprobar')->assertOk(); $this->decision($r, $u, 'aceptar');
        $this->segundaEscuela(); $m = $this->membresia($a->user, $this->admin[1]->school_id);
        app(InstitutionRoleService::class)->asignar($a->user, $m, 'Alumno');
        $b = Students::create(['user_id' => $a->user_id, 'school_id' => $m->school_id, 'school_user_id' => $m->id]);
        $s = $this->solicitar($b, $u, 'sin_parentesco'); $this->operar($s, 'aprobar')->assertOk(); $this->decision($s, $u, 'aceptar');
        $this->assertSame('tutor', Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->relation);
        $this->assertSame('sin_parentesco', $s->fresh()->parentesco_declarado);
        $this->assertTrue($this->efectiva($r)); $this->assertTrue($this->efectiva($s));
    }

    public function test_concurrencia_real_y_unicidad_sql_de_solicitudes(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u);
        DB::table('responsabilidades_alumnos')->where('id', $r->id)->lockForUpdate()->first();
        $c = DB::connection()->getConfig();
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname=ave', $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1'); $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT id FROM responsabilidades_alumnos WHERE id = ? FOR UPDATE'); $q->execute([$r->id]);
            $this->fail('No se bloqueó la solicitud');
        } catch (\PDOException $e) { $this->assertSame(1205, $e->errorInfo[1]); }
        finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
        $datos = $r->getAttributes(); $datos['id'] = (string) Str::uuid(); $datos['clave_pendiente'] = null;
        try { DB::table('responsabilidades_alumnos')->insert($datos); $this->fail('Se duplicó el vínculo'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1062, $e->errorInfo[1]); }
        $this->assertSame(1, $this->cantidadCreada('responsabilidades_alumnos'));
    }

    public function test_autorrelaciones_y_parentescos_duplicados_son_rechazados_por_sql(): void
    {
        $u = $this->cuenta(); $v = $this->cuenta();
        try { Parentesco::create(['padre_id' => $u->id, 'hijo_id' => $u->id, 'relation' => 'otro']); $this->fail('Se aceptó autorrelación'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertSame(3819, $e->errorInfo[1]); }
        Parentesco::create(['padre_id' => $u->id, 'hijo_id' => $v->id, 'relation' => 'sin_parentesco']);
        try { Parentesco::create(['padre_id' => $u->id, 'hijo_id' => $v->id, 'relation' => 'tutor']); $this->fail('Se duplicó la relación'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertSame(1062, $e->errorInfo[1]); }
    }

    public function test_csrf_real_y_token_de_contexto_son_obligatorios(): void
    {
        $r = $this->solicitar($this->alumno(), $this->cuenta());
        $this->withSession(['_token' => 'csrf-familia']); $this->app['env'] = 'local';
        try {
            $this->postJson(route('school.responsabilidades.operar', $r->id), $this->datosOperacion($r, 'aprobar'))->assertStatus(419);
            $this->postJson(route('school.responsabilidades.operar', $r->id), array_merge($this->datosOperacion($r, 'aprobar'), ['_token' => 'csrf-familia']))->assertOk();
        } finally { $this->app['env'] = 'testing'; }
    }

    public function test_token_no_puede_usarse_para_otra_accion_o_por_otro_usuario(): void
    {
        $a = $this->alumno(['fecha_nacimiento' => '1990-01-01']); $u = $this->cuenta();
        $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $token = $this->preparar($r, $u, 'aceptar');
        $this->responder($r, 'consentir', $token)->assertNotFound();
        $this->actingAs($a->user);
        $this->responder($r, 'consentir', $token)->assertStatus(409);
        $this->assertNull($r->fresh()->consentimiento_at);
        $this->assertNull($r->fresh()->aceptada_at);
    }

    public function test_vencimiento_del_token_y_revocacion_del_aprobador_impiden_aceptar(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $token = $this->preparar($r, $u, 'aceptar');
        $r->update(['token_expires_at' => now()->subMinute()]);
        $this->responder($r, 'aceptar', $token)->assertStatus(409);
        $token = $this->preparar($r, $u, 'aceptar');
        $this->admin[2]->revokePermissionTo(ResponsabilidadAlumnoService::PERMISO);
        $this->responder($r, 'aceptar', $token)->assertForbidden();
        $this->assertNull($r->fresh()->aceptada_at);
    }

    public function test_cuenta_inexistente_no_se_vincula_a_usuario_creado_despues(): void
    {
        $a = $this->alumno(); $email = uniqid('posterior-').'@example.test'; $r = $this->solicitar($a, $email);
        $u = $this->cuenta(['email' => $email]);
        $this->operar($r, 'aprobar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $this->get(route('responsabilidades.show', $r->id))->assertNotFound();
        $this->assertNull($r->fresh()->destinatario_id);
    }

    public function test_solicitud_ajena_y_cambios_de_identidad_manipulados_no_se_aceptan(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $token = $this->preparar($r, $u, 'aceptar');
        $this->postJson(route('responsabilidades.responder', $r->id), [
            'token' => $token, 'accion' => 'aceptar', 'context_token' => session(InstitutionContextService::SESSION_TOKEN), 'destinatario_id' => $a->user_id,
        ])->assertStatus(422);
        $this->assertNull($r->fresh()->aceptada_at);
        $this->segundaEscuela(); $this->comoAdmin();
        $this->postJson(route('school.responsabilidades.operar', $r->id), $this->datosOperacion($r, 'revocar'))->assertNotFound();
    }

    public function test_rol_revocado_independientemente_no_se_restituye_por_consentimiento(): void
    {
        $a = $this->alumno(['fecha_nacimiento' => '1990-01-01']); $u = $this->cuenta(); $r = $this->conceder($a, $u);
        $this->decision($r, $a->user, 'consentir');
        $m = SchoolUser::findOrFail($r->fresh()->school_user_id);
        $p = $m->rolePeriods()->where('status', 'activa')->sole();
        app(InstitutionRoleService::class)->revocar($u, $m, $p->role_id, 'Revocación independiente');
        $token = $this->preparar($r, $a->user, 'consentir');
        $this->responder($r, 'consentir', $token)->assertStatus(409);
        $this->assertFalse($this->efectiva($r));
        $this->assertSame('revocada', $p->fresh()->status);
    }

    public function test_navegacion_sin_membresia_permite_revisar_solicitudes_aprobadas(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $this->get(route('home'))->assertRedirect(route('responsabilidades.index'));
        $this->get(route('responsabilidades.show', $r->id))->assertOk()->assertDontSee('REF-INTERNA');
    }

    public function test_selector_padre_requiere_contexto_vigente_y_permite_elegirlo_tras_aceptar(): void
    {
        $a = $this->alumno();
        $u = $this->cuenta();
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $this->get(route('institution.context.index'))->assertRedirect(route('responsabilidades.index'));
        $this->get(route('responsabilidades.index'))->assertOk()->assertSee('No hay contextos institucionales vigentes.');

        $r = $this->solicitar($a, $u);
        $this->operar($r, 'aprobar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $this->get(route('institution.context.index'))->assertRedirect(route('responsabilidades.index'));
        $this->decision($r, $u, 'aceptar');
        $this->actingAs($u)->withSession(['institution_context' => []]);
        $contexto = app(InstitutionContextService::class)->contextosValidos($u)->sole();
        $this->get(route('institution.context.index'))->assertOk()->assertSee('Padre')->assertSee('Seleccionar perfil');
        $this->post(route('institution.context.switch'), [
            'school_id' => $contexto['school_id'], 'role_id' => $contexto['role_id'],
            'context_token' => session(InstitutionContextService::SESSION_TOKEN),
        ])->assertRedirect(route('home'))->assertSessionHas(InstitutionContextService::SESSION_SCHOOL, $contexto['school_id']);
        $this->get(route('institution.context.index'))->assertOk()->assertSee('Contexto activo');
        $this->get(route('padres.alumnos.autorizacion', $a->id))->assertOk();
        $this->get(route('school.alumnos.index'))->assertForbidden();
        $this->get(route('forums.index'))->assertOk()->assertViewHas('materias', function ($materias) {
            return $materias->isEmpty();
        });
        $this->get(route('forums.create'))->assertForbidden();
    }

    public function test_pantallas_institucionales_y_formulario_legitimo_funcionan(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->solicitar($a, $u);
        $this->get(route('school.responsabilidades.index'))->assertOk()->assertSee('parentesco_declarado');
        $ruta = route('school.responsabilidades.show', $r->id);
        $this->get($ruta)->assertOk()->assertSee('referencia_interna')->assertSee('context_token');
        $this->from($ruta)->post(route('school.responsabilidades.operar', $r->id), $this->datosOperacion($r, 'aprobar'))->assertRedirect($ruta);
        $this->get($ruta)->assertOk()->assertSee('REF-INTERNA');
        $this->assertSame(2, DB::table('notifications')->count());
        foreach (DB::table('notifications')->get() as $n) {
            $this->assertStringNotContainsString('token', $n->data);
            $this->assertStringNotContainsString($a->user->name, $n->data);
        }
    }

    public function test_umbral_operativo_es_configurable_y_se_revalida_al_acceder(): void
    {
        config(['responsabilidades.umbral_adulto' => 21]);
        $a = $this->alumno(['fecha_nacimiento' => now()->subYears(20)->toDateString()]); $u = $this->cuenta();
        $r = $this->conceder($a, $u); $this->assertTrue($this->efectiva($r));
        config(['responsabilidades.umbral_adulto' => 18]);
        $this->assertFalse($this->efectiva($r));
        $this->decision($r, $a->user, 'consentir');
        $this->assertTrue($this->efectiva($r));
    }

    public function test_menor_no_puede_consentir_como_adulto_ni_aceptar_como_responsable(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(['fecha_nacimiento' => now()->subYears(15)->toDateString()]);
        $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        foreach ([[$a->user, 'consentir'], [$u, 'aceptar']] as [$persona, $accion]) {
            $this->actingAs($persona)->withSession(['institution_context' => ['token' => str_repeat('c', 64)]]);
            $this->postJson(route('responsabilidades.preparar', $r->id), ['accion' => $accion, 'context_token' => str_repeat('c', 64)])->assertStatus(409);
        }
        $this->assertFalse($this->efectiva($r));
        $this->assertSame(0, $this->cantidadCreada('padres_hijos'));
    }

    public function test_membresia_suspendida_no_se_reactiva_por_aceptacion(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $m = $this->membresia($u, $a->school_id);
        $m->update(['status' => 'suspendida']);
        $r = $this->solicitar($a, $u); $this->operar($r, 'aprobar')->assertOk();
        $token = $this->preparar($r, $u, 'aceptar'); $this->responder($r, 'aceptar', $token)->assertStatus(409);
        $this->assertSame('suspendida', $m->fresh()->status);
        $this->assertNull($r->fresh()->aceptada_at);
        $this->assertSame(0, $this->cantidadCreada('padres_hijos'));
    }

    public function test_revocacion_invalida_contexto_anterior_sin_afectar_docente(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(['school_id' => $a->school_id]); $m = $this->membresia($u, $a->school_id);
        $docente = app(InstitutionRoleService::class)->asignar($u, $m, 'Docente');
        $r = $this->conceder($a, $u);
        $padre = app(InstitutionContextService::class)->contextosValidos($u)->firstWhere('role.name', 'Padre');
        $this->operar($r, 'revocar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context' => [
            'school_id' => $a->school_id, 'role_id' => $padre['role_id'], 'role_period_id' => $padre['role_period_id'], 'token' => str_repeat('d', 64),
            'institution_version' => $padre['institution_version'],
        ]]);
        $this->postJson('/_pruebas/contexto', ['context_token' => str_repeat('d', 64)])->assertStatus(409);
        $this->assertSame('activa', $docente->fresh()->status);
        $this->assertNull(app(InstitutionContextService::class)->obtenerContexto($u));
    }

    public function test_cambiar_declaracion_exige_renovacion_y_no_modifica_relacion_global(): void
    {
        $a = $this->alumno(); $u = $this->cuenta(); $r = $this->conceder($a, $u);
        $parentesco = Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->getRawOriginal();
        $this->operar($r, 'suspender')->assertOk(); $this->comoAdmin();
        $datos = $this->datosOperacion($r, 'renovar'); $datos['nuevo_parentesco'] = 'tutor';
        $this->postJson(route('school.responsabilidades.operar', $r->id), $datos)->assertOk();
        $this->assertSame('tutor', $r->fresh()->parentesco_declarado);
        $this->assertSame($parentesco, Parentesco::where('padre_id', $u->id)->where('hijo_id', $a->user_id)->sole()->getRawOriginal());
        $this->assertFalse($this->efectiva($r));
        $this->operar($r, 'aprobar')->assertOk(); $this->decision($r, $u, 'aceptar');
        $this->assertTrue($this->efectiva($r));
    }
}
