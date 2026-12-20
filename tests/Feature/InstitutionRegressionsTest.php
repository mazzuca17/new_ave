<?php

namespace Tests\Feature;

use App\Models\Eventos;
use App\Models\TypeEvent;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\InstitutionTestCase;

class InstitutionRegressionsTest extends InstitutionTestCase
{
    protected $padre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->padre = $this->asignarRol('Padre', $this->membresia);
        $this->rol->givePermissionTo(Permission::firstOrCreate(['name' => 'prueba.docente', 'guard_name' => 'web']));
        $this->padre->givePermissionTo(Permission::firstOrCreate(['name' => 'prueba.padre', 'guard_name' => 'web']));
        Route::middleware(['web', 'auth', 'institution', 'context'])->group(function () {
            Route::get('/_pruebas/permiso', function () { return 'ok'; })->middleware('can:prueba.docente');
            Route::get('/_pruebas/blade', function () {
                return view()->file(base_path('tests/views/contexto-autorizacion.blade.php'));
            });
            Route::get('/_pruebas/metodos', function () {
                $usuario = auth()->user();
                return response()->json([
                    'gate' => Gate::allows('prueba.docente'),
                    'can' => $usuario->can('prueba.docente'),
                    'permiso' => $usuario->hasPermissionTo('prueba.docente'),
                    'check' => $usuario->checkPermissionTo('prueba.docente'),
                    'alguno' => $usuario->hasAnyPermission('prueba.docente'),
                    'todos' => $usuario->hasAllPermissions('prueba.docente', 'prueba.padre'),
                    'rol' => $usuario->hasRole('Docente'),
                    'algun_rol' => $usuario->hasAnyRole('Docente', 'Colegio'),
                    'todos_roles' => $usuario->hasAllRoles(['Padre', 'Docente']),
                    'exactos' => $usuario->hasExactRoles(['Padre', 'Docente']),
                    'padre' => $usuario->hasPermissionTo('prueba.padre'),
                    'permisos' => $usuario->getAllPermissions()->pluck('name')->values(),
                    'roles' => $usuario->getRoleNames()->values(),
                ]);
            });
        });
    }

    public function test_padre_no_acumula_permisos_docentes_en_gate_y_metodos_spatie(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto($this->padre));
        $this->get('/_pruebas/permiso')->assertForbidden();
        $this->getJson('/_pruebas/metodos')->assertOk()->assertExactJson([
            'gate' => false, 'can' => false, 'permiso' => false, 'check' => false,
            'alguno' => false, 'todos' => false, 'rol' => false, 'algun_rol' => false,
            'todos_roles' => false, 'exactos' => false, 'padre' => true,
            'permisos' => ['prueba.padre'], 'roles' => ['Padre'],
        ]);
        $this->assertDatabaseHas('model_has_roles', ['role_id' => $this->rol->id, 'model_id' => $this->usuario->id]);
        $this->assertDatabaseHas('model_has_roles', ['role_id' => $this->padre->id, 'model_id' => $this->usuario->id]);
    }

    public function test_blade_solo_expone_rol_y_permisos_activos(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto($this->padre));
        $this->get('/_pruebas/blade')->assertOk()->assertSee('rol-padre')->assertSee('permiso-padre')
            ->assertDontSee('permiso-docente')->assertDontSee('rol-docente')
            ->assertDontSee('rol-inactivo')->assertDontSee('roles-acumulados');
        $this->withSession($this->contexto());
        $this->get('/_pruebas/blade')->assertOk()->assertSee('permiso-docente')->assertSee('rol-docente')
            ->assertDontSee('rol-padre')->assertDontSee('permiso-padre');
    }

    public function test_cambiar_perfil_rota_token_y_no_reutiliza_permisos_cargados(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get('/_pruebas/permiso')->assertOk();
        $this->post(route('institution.context.switch'), [
            'school_id' => $this->escuela->id, 'role_id' => $this->padre->id,
            'context_token' => str_repeat('a', 64),
        ])->assertRedirect();
        $this->assertSame($this->padre->id, session(InstitutionContextService::SESSION_ROLE));
        $this->assertNotSame(str_repeat('a', 64), session(InstitutionContextService::SESSION_TOKEN));
        $this->get('/_pruebas/permiso')->assertForbidden();
        $this->postJson('/_pruebas/contexto', $this->camposContexto())->assertStatus(409);
        $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
    }

    public function test_cambiar_institucion_no_habilita_modulos_legacy(): void
    {
        $otra = $this->segundaInstitucion();
        $rol = $this->asignarRol('Docente', $otra);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->post(route('institution.context.switch'), [
            'school_id' => $otra->school_id, 'role_id' => $rol->id, 'context_token' => str_repeat('a', 64),
        ])->assertRedirect();
        $this->assertSame($otra->school_id, session(InstitutionContextService::SESSION_SCHOOL));
        $this->get('/_pruebas/contexto')->assertForbidden();
        $this->assertSame($this->escuela->id, $this->usuario->fresh()->school_id);
    }

    public function test_cambio_no_autorizado_o_token_manipulado_no_modifica_contexto(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->postJson(route('institution.context.switch'), [
            'school_id' => $this->escuela->id, 'role_id' => $this->padre->id, 'context_token' => 'falso',
        ])->assertStatus(409);
        $this->postJson(route('institution.context.switch'), [
            'school_id' => $this->escuela->id, 'role_id' => 999999999, 'context_token' => str_repeat('a', 64),
        ])->assertForbidden();
        $this->assertSame($this->rol->id, session(InstitutionContextService::SESSION_ROLE));
    }

    public function test_revocacion_con_otro_rol_vigente_no_reinterpreta_una_escritura(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get('/_pruebas/permiso')->assertOk();
        app(InstitutionRoleService::class)->revocar($this->usuario, $this->membresia, $this->rol->id);
        $this->postJson('/_pruebas/contexto', $this->camposContexto())->assertStatus(409);
        $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
        $this->assertSame($this->rol->id, session(InstitutionContextService::SESSION_ROLE));
    }

    public function test_logout_invalida_contexto_y_sesion_sin_exigir_token_institucional(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session(InstitutionContextService::SESSION_SCHOOL));
        $this->assertNull(session(InstitutionContextService::SESSION_ROLE));
        $this->assertNull(session(InstitutionContextService::SESSION_TOKEN));
        $this->get('/_pruebas/contexto')->assertRedirect(route('login'));
    }

    public function test_login_persistido_permite_elegir_perfil_y_rechaza_credenciales_invalidas(): void
    {
        $this->post(route('login'), ['email' => $this->usuario->email, 'password' => 'incorrecta'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login'), ['email' => $this->usuario->email, 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('institution.context.index'));
        $this->assertAuthenticatedAs($this->usuario);
        $this->get(route('institution.context.index'))->assertOk()->assertSee('Seleccionar contexto institucional');
    }

    public function test_superadmin_global_conserva_permisos_sin_membresia(): void
    {
        $usuario = User::create(['name' => 'Global', 'email' => uniqid('global-').'@example.test', 'password' => bcrypt('prueba')]);
        $rol = Role::firstOrCreate(['name' => 'Superadmin', 'guard_name' => 'web', 'team_id' => 0]);
        $rol->givePermissionTo('prueba.docente');
        app(PermissionRegistrar::class)->setPermissionsTeamId(0);
        $usuario->assignRole($rol);
        $this->actingAs($usuario)->get('/_pruebas/permiso')->assertOk();
        $this->get('/_pruebas/superadmin')->assertOk();
        $this->assertSame(0, $usuario->memberships()->count());
    }

    public function test_ajax_y_formulario_crean_y_editan_eventos_con_contexto_original(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $tipo = new TypeEvent();
        $tipo->name = uniqid('prueba-evento-');
        $tipo->code_color = '#000000';
        $tipo->save();
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $datos = ['title' => 'Evento de prueba', 'description' => 'Inicial', 'fecha' => '2026-12-16', 'tipo_evento' => $tipo->name];
        $cabeceras = ['X-Requested-With' => 'XMLHttpRequest', 'X-Context-Token' => str_repeat('a', 64),
            'X-Context-School' => (string) $this->escuela->id, 'X-Context-Role' => (string) $colegio->id];
        $this->post(route('school.events.store'), $datos, $cabeceras)->assertRedirect(route('school.events.view'));
        $evento = Eventos::where('user_id', $this->usuario->id)->sole();
        $this->assertSame('Inicial', $evento->description);
        $this->post(route('school.events.update'), array_merge($datos, ['event_id' => $evento->id, 'description' => 'AJAX']), $cabeceras)->assertRedirect();
        $this->assertSame('AJAX', $evento->fresh()->description);
        $campos = ['context_school_id' => $this->escuela->id, 'context_role_id' => $colegio->id, 'context_token' => str_repeat('a', 64)];
        $this->post(route('school.events.update'), array_merge($datos, $campos, ['event_id' => $evento->id, 'description' => 'Formulario']))->assertRedirect();
        $this->assertSame('Formulario', $evento->fresh()->description);
        $this->assertSame(1, Eventos::where('user_id', $this->usuario->id)->count());
    }

    public function test_eventos_rechazan_contexto_ausente_manipulado_y_obsoleto_sin_escrituras(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $evento = Eventos::create([
            'school_id' => $this->escuela->id, 'user_id' => $this->usuario->id,
            'title' => 'Conservar', 'description' => 'Sin cambios', 'fecha' => '2026-12-16', 'type_event' => 1,
        ]);
        $cantidad = Eventos::count();
        foreach ([[], ['context_token' => 'obsoleto'], ['context_token' => ['invalido']],
            ['context_token' => str_repeat('a', 64), 'context_school_id' => $this->escuela->id.'x'],
            ['context_token' => str_repeat('a', 64), 'context_role_id' => [$colegio->id]],
        ] as $contexto) {
            $this->postJson(route('school.events.store'), $contexto)->assertStatus(409);
            $this->postJson(route('school.events.update'), array_merge($contexto, [
                'event_id' => $evento->id, 'title' => 'Manipulado', 'description' => 'No guardar', 'fecha' => '2026-12-17',
            ]))->assertStatus(409);
        }
        $this->assertSame($cantidad, Eventos::count());
        $this->assertSame('Conservar', $evento->fresh()->title);
        $this->assertSame('Sin cambios', $evento->fresh()->description);
        $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
    }

    public function test_csrf_real_y_token_institucional_se_validan_independientemente(): void
    {
        $this->actingAs($this->usuario)->withSession(array_merge($this->contexto(), ['_token' => 'csrf-original']));
        $this->app['env'] = 'local';
        try {
            $this->postJson('/_pruebas/contexto', $this->camposContexto())->assertStatus(419);
            $this->postJson('/_pruebas/contexto', ['_token' => 'csrf-original'])->assertStatus(409);
            $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
            $this->post('/_pruebas/contexto', array_merge($this->camposContexto(), ['_token' => 'csrf-original']))->assertOk();
            $this->assertSame('Escritura autorizada', $this->escuela->fresh()->description);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_el_layout_renderiza_contexto_fijo_antes_de_scripts_de_la_pantalla(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        $respuesta = $this->get(route('school.events.view'))->assertOk()
            ->assertSee('js/contexto-institucional.js')->assertSee('data-token="'.str_repeat('a', 64).'"', false);
        $this->assertLessThan(strpos($respuesta->getContent(), '</head>'), strpos($respuesta->getContent(), 'js/contexto-institucional.js'));
    }
}
