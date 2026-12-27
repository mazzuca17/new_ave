<?php

namespace Tests\Feature;

use App\Models\DesignacionAdministrativa;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\Profesors;
use App\Models\User;
use App\Services\CicloInstitucionalService;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class CicloInstitucionalTest extends InstitutionTestCase
{
    private $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = $this->cuenta();
        $rol = Role::firstOrCreate(['name'=>'Superadmin','team_id'=>0,'guard_name'=>'web']);
        $colegio = Role::firstOrCreate(['name'=>'Colegio','team_id'=>0,'guard_name'=>'web']);
        $colegio->givePermissionTo(CicloInstitucionalService::PERMISO_ADMINISTRAR);
        setPermissionsTeamId(0);
        $this->superadmin->assignRole($rol);
        $this->comoSuper();
    }

    private function cuenta(array $datos = []): User
    {
        $u = User::create(array_merge(['name'=>'Persona de prueba','email'=>uniqid('ciclo-').'@example.test','password'=>bcrypt('prueba')],$datos));
        $u->forceFill(['email_verified_at'=>now()])->save();
        return $u->fresh();
    }

    private function comoSuper(): void
    {
        $this->actingAs($this->superadmin)->withSession(['institution_context'=>['token'=>str_repeat('s',64)]]);
    }

    private function crear(): Schools
    {
        $this->comoSuper();
        $r = $this->postJson(route('admin.schools.store'),['name_school'=>'Institución independiente','description'=>'Prueba','context_token'=>str_repeat('s',64)])->assertCreated();
        return Schools::findOrFail($r->json('id'));
    }

    private function datosEstado(Schools $escuela, string $accion): array
    {
        return ['school_id'=>$escuela->id,'operacion'=>$accion,'motivo'=>'Decisión institucional','confirmar'=>1,
            'version'=>$escuela->fresh()->version_institucional,'operacion_id'=>(string) Str::uuid(),'context_token'=>str_repeat('s',64)];
    }

    private function transicion(Schools $escuela, string $accion)
    {
        $this->comoSuper();
        return $this->postJson(route('admin.schools.destroy'),$this->datosEstado($escuela,$accion));
    }

    private function designar(Schools $escuela, User $usuario): DesignacionAdministrativa
    {
        $this->comoSuper();
        $r = $this->postJson(route('admin.schools.designar',$escuela->id),['email'=>$usuario->email,'motivo'=>'Designación autorizada','context_token'=>str_repeat('s',64)])->assertStatus(202);
        return DesignacionAdministrativa::findOrFail($r->json('referencia'));
    }

    private function preparar(DesignacionAdministrativa $d, User $usuario): string
    {
        $this->actingAs($usuario)->withSession(['institution_context'=>[]]);
        $this->get(route('designaciones.index'))->assertOk();
        return $this->post(route('designaciones.preparar',$d->id),['context_token'=>session(InstitutionContextService::SESSION_TOKEN)])->assertOk()->viewData('token');
    }

    private function aceptar(DesignacionAdministrativa $d, string $token)
    {
        return $this->postJson(route('designaciones.aceptar',$d->id),['token'=>$token,'context_token'=>session(InstitutionContextService::SESSION_TOKEN)]);
    }

    private function administrador(Schools $escuela, ?User $usuario = null): User
    {
        $usuario = $usuario ?: $this->cuenta();
        $d = $this->designar($escuela,$usuario);
        $this->aceptar($d,$this->preparar($d,$usuario))->assertOk();
        return $usuario->fresh();
    }

    private function operativos(Schools $escuela)
    {
        return app(CicloInstitucionalService::class)->administradores($escuela->fresh());
    }

    public function test_alta_independiente_suspendida_sin_credenciales_automaticas(): void
    {
        $usuarios = User::count(); $membresias = SchoolUser::count();
        $escuela = $this->crear();
        $this->assertSame($usuarios,User::count()); $this->assertSame($membresias,SchoolUser::count());
        $this->assertNull($escuela->user_id);
        $this->assertSame('suspendida',$escuela->estado); $this->assertFalse($escuela->is_active);
        $this->assertDatabaseHas('operaciones_instituciones',['school_id'=>$escuela->id,'operacion'=>'crear']);
        $this->transicion($escuela,'activar')->assertStatus(409);
    }

    public function test_configuracion_no_modifica_identidad_del_administrador_historico(): void
    {
        $datos = $this->usuario->fresh()->getRawOriginal();
        $this->postJson(route('admin.schools.update'),['school_id'=>$this->escuela->id,'name_school'=>'Nuevo nombre','description'=>'Nueva descripción','context_token'=>str_repeat('s',64)])->assertOk();
        $this->assertSame($datos,$this->usuario->fresh()->getRawOriginal());
        $this->assertSame('Nuevo nombre',$this->escuela->fresh()->name);
        $this->postJson(route('admin.schools.update'),['school_id'=>$this->escuela->id,'name_school'=>'Nombre','description'=>'Prueba','email'=>'alterado@example.test','context_token'=>str_repeat('s',64)])->assertStatus(422);
    }

    public function test_designacion_requiere_aceptacion_y_no_activa_institucion(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u);
        $this->assertSame(0,$u->memberships()->count());
        $this->aceptar($d,$this->preparar($d,$u))->assertOk();
        $this->assertSame('suspendida',$e->fresh()->estado); $this->assertSame(1,$this->operativos($e)->count());
        $this->assertSame($e->id,$u->fresh()->school_id);
        $this->get(route('school.dashboard'))->assertForbidden();
        $this->transicion($e,'activar')->assertOk();
        $this->assertTrue($e->fresh()->estaOperativa());
        $this->assertSame(1,$u->memberships()->count());
    }

    public function test_multiples_administradores_y_retiro_independiente(): void
    {
        $e = $this->crear(); $u = $this->administrador($e); $v = $this->administrador($e);
        $this->transicion($e,'activar')->assertOk();
        $m = $u->memberships()->sole();
        Role::firstOrCreate(['name'=>'Docente','team_id'=>0,'guard_name'=>'web']);
        $p = app(InstitutionRoleService::class)->asignar($u,$m,'Docente');
        $this->comoSuper();
        $this->postJson(route('admin.schools.retirar_administrador',[$e->id,$m->id]),['motivo'=>'Cambio de administrador','context_token'=>str_repeat('s',64)])->assertOk();
        $this->assertSame(1,$this->operativos($e)->count());
        $this->assertSame($v->id,$this->operativos($e)->first()->user_id);
        $this->assertSame('activa',$p->fresh()->status); $this->assertSame('activa',$m->fresh()->status);
        $this->assertTrue($e->fresh()->estaOperativa());
    }

    public function test_ultimo_administrador_no_puede_retirarse_de_institucion_activa(): void
    {
        $e = $this->crear(); $u = $this->administrador($e); $this->transicion($e,'activar')->assertOk();
        $m = $u->memberships()->sole(); $this->comoSuper();
        $this->postJson(route('admin.schools.retirar_administrador',[$e->id,$m->id]),['motivo'=>'Retiro','context_token'=>str_repeat('s',64)])->assertStatus(409);
        $this->assertSame(1,$this->operativos($e)->count());
        $this->transicion($e,'suspender')->assertOk(); $this->comoSuper();
        $this->postJson(route('admin.schools.retirar_administrador',[$e->id,$m->id]),['motivo'=>'Recuperación','context_token'=>str_repeat('s',64)])->assertOk();
        $this->transicion($e,'activar')->assertStatus(409);
    }

    public function test_ultimo_administrador_protegido_al_finalizar_membresia(): void
    {
        $e = $this->crear(); $u = $this->administrador($e); $this->transicion($e,'activar')->assertOk();
        try { SchoolUserPeriod::finalizarMembresia($u->memberships()->sole(),'finalizada'); $this->fail('Se finalizó al último administrador'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $ex) { $this->assertSame(409,$ex->getStatusCode()); }
        $this->assertSame(1,$this->operativos($e)->count());
    }

    public function test_suspension_invalida_sesion_previa_y_preserva_roles(): void
    {
        $colegio = $this->asignarRol('Colegio',$this->membresia);
        $sesion = $this->contexto($colegio);
        $roles = $this->membresia->rolePeriods()->get()->toJson();
        $this->transicion($this->escuela,'suspender')->assertOk();
        $this->actingAs($this->usuario)->withSession($sesion);
        $this->postJson('/_pruebas/contexto',['context_token'=>str_repeat('a',64)])->assertForbidden();
        $this->assertSame($roles,$this->membresia->rolePeriods()->get()->toJson());
        $this->assertSame('activa',$this->membresia->fresh()->status);
        $this->transicion($this->escuela,'activar')->assertOk();
        $this->actingAs($this->usuario)->withSession($sesion);
        $this->postJson('/_pruebas/contexto',['context_token'=>str_repeat('a',64)])->assertStatus(409);
        $this->assertNull(app(InstitutionContextService::class)->obtenerContexto($this->usuario));
    }

    public function test_otras_instituciones_siguen_disponibles(): void
    {
        $otra = $this->segundaInstitucion(); $this->asignarRol('Padre',$otra);
        $this->transicion($this->escuela,'suspender')->assertOk();
        $ctx = app(InstitutionContextService::class)->contextosValidos($this->usuario);
        $this->assertCount(1,$ctx); $this->assertSame($otra->school_id,$ctx->sole()['school_id']);
        $this->assertSame('activa',$otra->fresh()->status);
    }

    public function test_reapertura_exige_confirmacion_y_administrador_operativo(): void
    {
        $e = $this->crear(); $this->transicion($e,'cerrar')->assertOk();
        $this->transicion($e,'reabrir')->assertStatus(409);
        $u = $this->administrador($e); $this->comoSuper();
        $datos = $this->datosEstado($e,'reabrir'); unset($datos['confirmar']);
        $this->postJson(route('admin.schools.destroy'),$datos)->assertStatus(422);
        $this->transicion($e,'activar')->assertStatus(409);
        $this->transicion($e,'reabrir')->assertOk();
        $this->assertSame($e->id,$u->fresh()->school_id);
    }

    public function test_superadmin_administra_inactivas_sin_acceso_a_legajos(): void
    {
        $e = $this->crear(); $this->comoSuper();
        $this->get(route('admin.schools.edit',$e->id))->assertOk()->assertSee('Historial institucional');
        $this->get(route('school.alumnos.index'))->assertForbidden();
        $this->get(route('school.responsabilidades.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Requiere recuperación');
    }

    public function test_colegio_y_superadmin_de_team_institucional_no_pueden_cambiar_estado(): void
    {
        $colegio = $this->asignarRol('Colegio',$this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $this->postJson(route('admin.schools.destroy'),array_merge($this->datosEstado($this->escuela,'suspender'),['context_token'=>str_repeat('a',64)]))->assertForbidden();
        $rol = Role::create(['name'=>'Superadmin','team_id'=>$this->escuela->id,'guard_name'=>'web']);
        DB::table('model_has_roles')->insert(['role_id'=>$rol->id,'team_id'=>$this->escuela->id,'model_type'=>User::class,'model_id'=>$this->usuario->id]);
        $this->postJson(route('admin.schools.destroy'),array_merge($this->datosEstado($this->escuela,'cerrar'),['context_token'=>str_repeat('a',64)]))->assertForbidden();
        $this->assertTrue($this->escuela->fresh()->estaOperativa());
    }

    public function test_idempotencia_y_version_obsoleta_no_repite_transiciones(): void
    {
        $datos = $this->datosEstado($this->escuela,'suspender');
        $this->postJson(route('admin.schools.destroy'),$datos)->assertOk();
        $this->postJson(route('admin.schools.destroy'),$datos)->assertOk();
        $this->assertSame(2,$this->escuela->fresh()->version_institucional);
        $datos['operacion_id'] = (string) Str::uuid(); $datos['operacion']='cerrar';
        $this->postJson(route('admin.schools.destroy'),$datos)->assertStatus(409);
    }

    public function test_designaciones_duplicadas_reutilizan_solicitud(): void
    {
        $e = $this->crear(); $u = $this->cuenta();
        $d = $this->designar($e,$u); $otra = $this->designar($e,$u);
        $this->assertSame($d->id,$otra->id); $this->assertSame(1,DesignacionAdministrativa::count());
        $this->assertSame(0,$u->memberships()->count());
        $this->assertSame(1,$u->notifications()->count());
    }

    public function test_designacion_no_admite_cuenta_inexistente_o_sin_verificar(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $u->forceFill(['email_verified_at'=>null])->save();
        foreach ([$u->email,'inexistente@example.test'] as $email) {
            $this->postJson(route('admin.schools.designar',$e->id),['email'=>$email,'motivo'=>'Prueba','context_token'=>str_repeat('s',64)])->assertStatus(422);
        }
        $this->assertSame(0,DesignacionAdministrativa::count());
    }

    public function test_designacion_rechaza_tokens_ajenos_rotados_y_reutilizados(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u);
        $viejo = $this->preparar($d,$u); $nuevo = $this->preparar($d,$u);
        $this->aceptar($d,$viejo)->assertStatus(409);
        $this->actingAs($this->cuenta()); $this->aceptar($d,$nuevo)->assertNotFound();
        $this->actingAs($u); $this->aceptar($d,$nuevo)->assertOk(); $this->aceptar($d,$nuevo)->assertStatus(409);
    }

    public function test_recuperacion_no_reactiva_membresias_suspendidas(): void
    {
        $e = $this->crear(); $u = $this->cuenta();
        $m = SchoolUser::create(['school_id'=>$e->id,'user_id'=>$u->id,'status'=>'suspendida']);
        $d = $this->designar($e,$u);
        $this->aceptar($d,$this->preparar($d,$u))->assertStatus(409);
        $this->assertSame('suspendida',$m->fresh()->status);
        $this->assertNull($d->fresh()->aceptada_at);
    }

    public function test_vencimiento_o_revocacion_de_permiso_deja_via_de_recuperacion(): void
    {
        $e = $this->crear(); $u = $this->administrador($e); $this->transicion($e,'activar')->assertOk();
        $m = $u->memberships()->sole(); $p = $m->rolePeriods()->sole(); $rol = Role::findOrFail($p->role_id);
        $rol->revokePermissionTo(CicloInstitucionalService::PERMISO_ADMINISTRAR);
        $this->assertCount(0,$this->operativos($e)); $this->assertTrue($e->fresh()->estaOperativa());
        $this->comoSuper();
        $this->postJson(route('admin.schools.recuperar_permiso',$e->id),['motivo'=>'Recuperación','confirmar'=>1,'context_token'=>str_repeat('s',64)])->assertOk();
        $this->assertCount(1,$this->operativos($e));
        $p->update(['ends_at'=>now()->addMinute()]); $this->travel(2)->minutes();
        $this->assertCount(0,$this->operativos($e));
        $this->comoSuper(); $this->get(route('admin.schools.edit',$e->id))->assertOk();
        $this->assertTrue($e->fresh()->estaOperativa());
        $this->travelBack();
    }

    public function test_reactivacion_no_restaura_rol_docente_revocado(): void
    {
        $this->asignarRol('Colegio',$this->membresia);
        app(InstitutionRoleService::class)->revocar($this->usuario,$this->membresia,$this->rol->id);
        $periodo = $this->membresia->rolePeriods()->where('role_id',$this->rol->id)->sole()->getRawOriginal();
        $this->transicion($this->escuela,'suspender')->assertOk(); $this->transicion($this->escuela,'activar')->assertOk();
        $this->assertSame($periodo,$this->membresia->rolePeriods()->where('role_id',$this->rol->id)->sole()->getRawOriginal());
        $this->assertDatabaseMissing('model_has_roles',['team_id'=>$this->escuela->id,'role_id'=>$this->rol->id,'model_id'=>$this->usuario->id]);
    }

    public function test_sin_cascadas_directas_y_referencia_historica_nullable(): void
    {
        $reglas = DB::select("SELECT r.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS r WHERE r.CONSTRAINT_SCHEMA=DATABASE()
            AND (r.REFERENCED_TABLE_NAME='schools' OR (r.TABLE_NAME='schools' AND r.REFERENCED_TABLE_NAME='users'))");
        $this->assertNotEmpty($reglas);
        foreach ($reglas as $regla) { $this->assertSame('RESTRICT',$regla->DELETE_RULE); }
        $this->assertSame('YES',DB::selectOne('SHOW COLUMNS FROM schools WHERE Field = ?', ['user_id'])->Null);
        $this->assertDatabaseHas('schools',['id'=>$this->escuela->id,'user_id'=>$this->usuario->id]);
    }

    public function test_error_de_auditoria_revierte_transicion_y_version(): void
    {
        $antes = $this->escuela->fresh()->getRawOriginal();
        Event::listen(\Illuminate\Database\Events\QueryExecuted::class,function ($q) {
            if (strpos($q->sql,'insert into `operaciones_instituciones`') === 0) { throw new \RuntimeException('Falla de auditoría'); }
        });
        $this->withoutExceptionHandling();
        try { $this->transicion($this->escuela,'suspender'); $this->fail('No falló'); }
        catch (\RuntimeException $e) { $this->assertSame('Falla de auditoría',$e->getMessage()); }
        $this->assertSame($antes,$this->escuela->fresh()->getRawOriginal());
    }

    public function test_error_de_aceptacion_revierte_membresia_roles_y_legacy_inicial(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u); $token = $this->preparar($d,$u);
        Event::listen(\Illuminate\Database\Events\QueryExecuted::class,function ($q) {
            if (strpos($q->sql,'insert into `operaciones_instituciones`') === 0) { throw new \RuntimeException('Falla de aceptación'); }
        });
        $this->withoutExceptionHandling();
        try { $this->aceptar($d,$token); $this->fail('No falló'); }
        catch (\RuntimeException $ex) { $this->assertSame('Falla de aceptación',$ex->getMessage()); }
        $this->assertNull($u->fresh()->school_id); $this->assertSame(0,$u->memberships()->count());
        $this->assertSame('pendiente',$d->fresh()->estado); $this->assertNotNull($d->fresh()->token_hash);
    }

    public function test_bloqueo_real_de_contexto_serializa_lectura_con_transicion(): void
    {
        $c = DB::connection()->getConfig();
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname=ave',$c['username'],$c['password'],[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $bloqueada = false;
        Event::listen(\Illuminate\Database\Events\QueryExecuted::class,function ($q) use ($pdo,&$bloqueada) {
            if (!$bloqueada && strpos($q->sql,'`schools`') !== false && strpos($q->sql,'for update') !== false) {
                $pdo->beginTransaction();
                try {
                    $consulta = $pdo->prepare('SELECT id FROM schools WHERE id = ? FOR UPDATE'); $consulta->execute([$this->escuela->id]);
                    $this->fail('El contexto no protegió la institución');
                } catch (\PDOException $e) { $this->assertSame(1205,$e->errorInfo[1]); $bloqueada = true; }
                finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
            }
        });
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->getJson('/_pruebas/contexto')->assertOk();
        $this->assertTrue($bloqueada);
        $bloqueada = false;
        $this->postJson('/_pruebas/contexto',['context_token'=>str_repeat('a',64)])->assertOk();
        $this->assertTrue($bloqueada);
    }

    public function test_invitacion_pendiente_bloqueada_y_token_anterior_no_sobrevive_reactivacion(): void
    {
        $rol = $this->asignarRol('Colegio',$this->membresia); $rol->givePermissionTo(\App\Services\InvitacionInstitucionalService::PERMISO);
        Role::firstOrCreate(['name'=>'Docente','team_id'=>0,'guard_name'=>'web']);
        $u = $this->cuenta(['fecha_nacimiento'=>'1980-01-01']);
        $this->actingAs($this->usuario)->withSession($this->contexto($rol));
        $r = $this->postJson(route('school.invitaciones.store'),['email'=>$u->email,'rol_solicitado'=>'Docente','context_token'=>str_repeat('a',64)])->assertStatus(202);
        $id = $r->json('referencia');
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('i',64)]]);
        $token = $this->post(route('invitaciones.preparar',$id),['context_token'=>str_repeat('i',64)])->assertOk()->viewData('token');
        $this->transicion($this->escuela,'suspender')->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('i',64)]]);
        $this->postJson(route('invitaciones.aceptar',$id),['token'=>$token,'context_token'=>str_repeat('i',64)])->assertForbidden();
        $this->assertSame('pendiente',\App\Models\InvitacionInstitucional::find($id)->estado);
        $this->transicion($this->escuela,'activar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('i',64)]]);
        $this->postJson(route('invitaciones.aceptar',$id),['token'=>$token,'context_token'=>str_repeat('i',64)])->assertStatus(409);
        $nuevo = $this->post(route('invitaciones.preparar',$id),['context_token'=>str_repeat('i',64)])->assertOk()->viewData('token');
        $this->postJson(route('invitaciones.aceptar',$id),['token'=>$nuevo,'context_token'=>str_repeat('i',64)])->assertOk();
    }

    public function test_responsabilidad_pendiente_no_se_completa_en_institucion_inactiva(): void
    {
        $rol = $this->asignarRol('Colegio',$this->membresia); $rol->givePermissionTo(\App\Services\ResponsabilidadAlumnoService::PERMISO);
        Role::firstOrCreate(['name'=>'Alumno','team_id'=>0,'guard_name'=>'web']);
        Role::firstOrCreate(['name'=>'Padre','team_id'=>0,'guard_name'=>'web']);
        $alumno = Students::create(['user_id'=>$this->usuario->id,'school_id'=>$this->escuela->id,'school_user_id'=>$this->membresia->id]);
        $this->usuario->update(['fecha_nacimiento'=>now()->subYears(12)->toDateString()]);
        $u = $this->cuenta(['fecha_nacimiento'=>'1980-01-01']);
        $this->actingAs($this->usuario)->withSession($this->contexto($rol));
        $r = $this->postJson(route('school.responsabilidades.solicitar'),['student_id'=>$alumno->id,'email'=>$u->email,'parentesco_declarado'=>'sin_parentesco','context_token'=>str_repeat('a',64)])->assertStatus(202);
        $responsabilidad = \App\Models\ResponsabilidadAlumno::find($r->json('referencia'));
        // La aprobación debe realizarla otro administrador, distinto del alumno.
        $otro = $this->administrador($this->escuela);
        $m = $otro->memberships()->where('school_id',$this->escuela->id)->sole(); $p = $m->rolePeriods()->whereHas('role',function ($q) { $q->where('name','Colegio'); })->sole();
        $colegio = Role::find($p->role_id); $colegio->givePermissionTo(\App\Services\ResponsabilidadAlumnoService::PERMISO);
        $this->actingAs($otro)->withSession($this->contexto($colegio,$m));
        $this->postJson(route('school.responsabilidades.operar',$responsabilidad->id),['operacion'=>'aprobar','motivo'=>'Verificación','tipo_verificacion'=>'Manual',
            'referencia_interna'=>'REF','operacion_id'=>(string) Str::uuid(),'version'=>app(\App\Services\ResponsabilidadAlumnoService::class)->version($responsabilidad),'context_token'=>str_repeat('a',64)])->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('f',64)]]);
        $token = $this->post(route('responsabilidades.preparar',$responsabilidad->id),['accion'=>'aceptar','context_token'=>str_repeat('f',64)])->assertOk()->viewData('token');
        $this->transicion($this->escuela,'cerrar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('f',64)]]);
        $this->postJson(route('responsabilidades.responder',$responsabilidad->id),['accion'=>'aceptar','token'=>$token,'context_token'=>str_repeat('f',64)])->assertForbidden();
        $this->assertNull($responsabilidad->fresh()->aceptada_at);
        $this->transicion($this->escuela,'reabrir')->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('f',64)]]);
        $this->postJson(route('responsabilidades.responder',$responsabilidad->id),['accion'=>'aceptar','token'=>$token,'context_token'=>str_repeat('f',64)])->assertStatus(409);
    }

    public function test_designacion_vencida_revocada_o_sin_autorizacion_global_no_se_acepta(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u); $token = $this->preparar($d,$u);
        $d->update(['expires_at'=>now()->subMinute()]); $this->aceptar($d,$token)->assertStatus(409);
        $d = $this->designar($e,$u); $token = $this->preparar($d,$u);
        $this->comoSuper(); $this->postJson(route('admin.schools.revocar_designacion',$d->id),['motivo'=>'Revocación','context_token'=>str_repeat('s',64)])->assertOk();
        $this->actingAs($u); $this->aceptar($d,$token)->assertStatus(409);
        $d = $this->designar($e,$u); $token = $this->preparar($d,$u);
        DB::table('model_has_roles')->where('model_id',$this->superadmin->id)->where('model_type',User::class)->where('team_id',0)->delete();
        $this->aceptar($d,$token)->assertForbidden();
        $this->assertSame(0,$u->memberships()->count());
    }

    public function test_cuenta_con_otra_pertenencia_no_habilita_modulos_legacy_alternativos(): void
    {
        $e = $this->crear(); $u = $this->cuenta(['school_id'=>$this->escuela->id]);
        $this->administrador($e,$u);
        $this->assertSame($this->escuela->id,$u->fresh()->school_id);
        $this->assertCount(0,$this->operativos($e));
        $this->transicion($e,'activar')->assertStatus(409);
    }

    public function test_cierre_y_reapertura_preservan_registros_academicos_laborales_y_familiares(): void
    {
        $colegio = $this->asignarRol('Colegio',$this->membresia);
        $alumno = Students::create(['user_id'=>$this->usuario->id,'school_id'=>$this->escuela->id,'school_user_id'=>$this->membresia->id,'alergias'=>'Dato institucional']);
        $docente = Profesors::create(['user_id'=>$this->usuario->id,'school_id'=>$this->escuela->id,'school_user_id'=>$this->membresia->id]);
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $inscripcion = $alumno->inscripciones()->create(['academic_year_course_id'=>$curso->id,'status'=>'retirado']);
        $materia = DB::table('materias')->insertGetId(['school_id'=>$this->escuela->id,'curso_id'=>$curso->course_id,'code_materia'=>'HIST','nombre'=>'Historial']);
        DB::table('notas_materias')->insert(['student_enrollment_id'=>$inscripcion->id,'subject_course_id'=>$materia,'grade'=>8,'term'=>'1']);
        DB::table('attendance_records')->insert(['student_enrollment_id'=>$inscripcion->id,'subject_course_id'=>$materia,'date'=>'2026-12-18','status'=>'presente']);
        DB::table('subject_teacher')->insert(['teacher_id'=>$docente->id,'subject_courses_id'=>$materia,'finalizada_at'=>now(),'finalizada_por'=>$this->usuario->id,'motivo_finalizacion'=>'Historial']);
        DB::table('subject_schedules')->insert(['subject_course_id'=>$materia,'day_of_week'=>1,'start_time'=>'08:00','end_time'=>'09:00']);
        $responsable = $this->cuenta();
        $parentesco = \App\Models\Parentesco::create(['padre_id'=>$responsable->id,'hijo_id'=>$this->usuario->id,'relation'=>'sin_parentesco']);
        \App\Models\ResponsabilidadAlumno::create(['id'=>(string) Str::uuid(),'school_id'=>$this->escuela->id,'student_id'=>$alumno->id,'destinatario_id'=>$responsable->id,
            'parentesco_id'=>$parentesco->id,'solicitada_por'=>$this->usuario->id,'rol_solicitante_id'=>$colegio->id,'email_hash'=>hash('sha256',$responsable->email),
            'parentesco_declarado'=>'sin_parentesco','estado'=>'revocada','expires_at'=>now()->addDay()]);
        $tablas = ['users','school_user','school_user_periods','school_user_role_periods','periodos_perfiles','students','profesors','student_enrollments',
            'notas_materias','attendance_records','subject_teacher','subject_schedules','padres_hijos','responsabilidades_alumnos'];
        $antes = [];
        foreach ($tablas as $tabla) { $antes[$tabla] = DB::table($tabla)->get()->toJson(); }
        $this->transicion($this->escuela,'suspender')->assertOk(); $this->transicion($this->escuela,'cerrar')->assertOk(); $this->transicion($this->escuela,'reabrir')->assertOk();
        foreach ($antes as $tabla=>$datos) { $this->assertSame($datos,DB::table($tabla)->get()->toJson(),$tabla); }
    }

    public function test_csrf_nonce_motivo_y_confirmacion_son_obligatorios(): void
    {
        $datos = $this->datosEstado($this->escuela,'suspender'); $datos['motivo']='   ';
        $this->postJson(route('admin.schools.destroy'),$datos)->assertStatus(422);
        $datos = $this->datosEstado($this->escuela,'suspender'); $datos['context_token']='incorrecto';
        $this->postJson(route('admin.schools.destroy'),$datos)->assertStatus(409);
        $this->withSession(['_token'=>'csrf-institucional']); $this->app['env']='local';
        try {
            $datos = $this->datosEstado($this->escuela,'suspender');
            $this->postJson(route('admin.schools.destroy'),$datos)->assertStatus(419);
            $datos['_token']='csrf-institucional'; $this->postJson(route('admin.schools.destroy'),$datos)->assertOk();
        } finally { $this->app['env']='testing'; }
    }

    public function test_solicitud_vencida_no_se_prorroga_por_reactivar_institucion(): void
    {
        $e = $this->crear(); $u = $this->administrador($e); $this->transicion($e,'activar')->assertOk();
        $otro = $this->cuenta(); $d = $this->designar($e,$otro);
        $d->update(['expires_at'=>now()->subMinute()]); $vencimiento = $d->fresh()->expires_at->toDateTimeString();
        $this->transicion($e,'suspender')->assertOk(); $this->transicion($e,'activar')->assertOk();
        $this->assertSame($vencimiento,$d->fresh()->expires_at->toDateTimeString());
        $this->actingAs($otro)->withSession(['institution_context'=>['token'=>str_repeat('v',64)]]);
        $this->postJson(route('designaciones.preparar',$d->id),['context_token'=>str_repeat('v',64)])->assertStatus(409);
        $this->assertSame(0,$otro->memberships()->count());
    }

    public function test_version_institucional_invalida_confirmacion_administrativa_previa(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u); $token = $this->preparar($d,$u);
        $this->transicion($e,'cerrar')->assertOk();
        $this->actingAs($u)->withSession(['institution_context'=>['token'=>str_repeat('v',64)]]);
        $this->aceptar($d,$token)->assertStatus(409);
        $nuevo = $this->preparar($d,$u); $this->aceptar($d,$nuevo)->assertOk();
        $this->assertSame('cerrada',$e->fresh()->estado);
        $this->transicion($e,'reabrir')->assertOk();
    }

    public function test_superadmin_global_no_cuenta_como_acceso_operativo_colegio(): void
    {
        $e = $this->crear(); $this->administrador($e,$this->superadmin);
        $this->assertCount(0,$this->operativos($e));
        $this->transicion($e,'activar')->assertStatus(409);
        $this->get(route('school.alumnos.index'))->assertForbidden();
    }

    public function test_designacion_consumida_no_reutiliza_excepcion_de_recuperacion(): void
    {
        $e = $this->crear(); $u = $this->cuenta(); $d = $this->designar($e,$u);
        $this->aceptar($d,$this->preparar($d,$u))->assertOk();
        $m = $u->memberships()->sole(); $p = $m->rolePeriods()->sole();
        app(InstitutionRoleService::class)->revocar($u,$m,$p->role_id,'Revocación independiente');
        try { app(InstitutionRoleService::class)->asignarAdministradorPorDesignacion($u,$m,$d->fresh()); $this->fail('Se reutilizó la designación consumida'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $ex) { $this->assertSame(403,$ex->getStatusCode()); }
        $this->assertSame(1,$m->rolePeriods()->count());
        $this->assertSame('revocada',$p->fresh()->status);
    }
}
