<?php

namespace Tests\Feature;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class EncabezadoComunTest extends InstitutionTestCase
{
    private function comprobarEncabezado(string $html): string
    {
        $this->assertSame(1, substr_count($html, 'class="main-header"'));
        $this->assertSame(1, substr_count($html, 'class="logo-header"'));
        $this->assertStringContainsString('class="navbar-brand logo_navbar"', $html);
        $this->assertStringContainsString('class="topbar-toggler more"', $html);
        $this->assertSame(1, substr_count($html, 'class="navbar-toggler sidenav-toggler ml-auto"'));
        $this->assertSame(1, substr_count($html, 'class="btn btn-toggle sidenav-overlay-toggler"'));
        $this->assertSame(1, substr_count($html, 'class="sidebar sidebar-style-2"'));
        $this->assertStringContainsString('class="sidebar-wrapper scrollbar scrollbar-inner"', $html);
        $this->assertSame(1, substr_count($html, 'js/atlantis.min.js'));
        $this->assertStringContainsString('dropdown-toggle profile-pic', $html);
        $this->assertStringContainsString('dropdown-menu dropdown-user animated fadeIn', $html);
        $this->assertStringContainsString('js/atlantis.min.js', $html);
        $this->assertStringContainsString('css/login.css', $html);
        $this->assertStringNotContainsString('navegacion-global', $html);
        preg_match('/<div class="main-header">.*?<!-- End Sidebar -->/s', $html, $coincidencias);
        $this->assertNotEmpty($coincidencias);

        return $coincidencias[0];
    }

    public function test_destino_poslogin_y_paginas_globales_comparten_la_misma_barra(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->withSession($this->contexto($colegio));
        $this->post(route('login'), ['email' => $this->usuario->email, 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('school.dashboard'));
        $inicio = $this->get(route('school.dashboard'))->assertOk();
        $barraOriginal = $this->comprobarEncabezado($inicio->getContent());

        foreach (['invitaciones.index', 'responsabilidades.index', 'designaciones.index', 'institution.context.index'] as $ruta) {
            $respuesta = $this->get(route($ruta))->assertOk();
            $this->assertSame($barraOriginal, $this->comprobarEncabezado($respuesta->getContent()));
            $respuesta->assertSee(route('school.alumnos.index'))->assertSee(route('school.docentes.index'));
        }
    }

    public function test_usuario_sin_roles_o_institucion_conserva_menu_sin_acciones_institucionales(): void
    {
        $usuario = User::create(['name' => 'Titular sin contexto', 'email' => uniqid('encabezado-').'@example.test',
            'password' => bcrypt('prueba')]);
        $this->actingAs($usuario)->withSession(['institution_context' => []]);

        foreach (['invitaciones.index', 'responsabilidades.index', 'designaciones.index'] as $ruta) {
            $respuesta = $this->get(route($ruta))->assertOk()
                ->assertSee('Seleccionar contexto institucional')->assertSee('Cerrar sesión')
                ->assertDontSee('Crear establecimiento')->assertDontSee('Ver todas las notificaciones')
                ->assertDontSee('Nueva entrega')->assertDontSee(route('school.alumnos.index'))
                ->assertSee('class="nav nav-primary"', false)->assertSee('Mis perfiles');
            $this->comprobarEncabezado($respuesta->getContent());
        }
        $this->get(route('institution.context.index'))->assertRedirect(route('responsabilidades.index'));
        $contexto = $this->get(route('responsabilidades.index'))->assertOk()->assertSee('No hay contextos institucionales vigentes.');
        $this->comprobarEncabezado($contexto->getContent());
        $this->get(route('school.dashboard'))->assertForbidden();
    }

    public function test_contexto_invalido_no_ofrece_acciones_de_un_rol_anterior(): void
    {
        $this->actingAs($this->usuario)->withSession(['institution_context' => [
            'school_id' => $this->escuela->id, 'role_id' => $this->rol->id,
            'role_period_id' => 999999999, 'institution_version' => 999999999,
        ]]);
        foreach (['invitaciones.index', 'responsabilidades.index', 'designaciones.index'] as $ruta) {
            $respuesta = $this->get(route($ruta))->assertOk()
                ->assertSee('Seleccionar contexto institucional')->assertDontSee('Nueva entrega')
                ->assertDontSee(route('school.alumnos.index'));
            $this->comprobarEncabezado($respuesta->getContent());
        }
    }

    public function test_superadmin_sin_institucion_conserva_sus_acciones_globales(): void
    {
        $rol = Role::firstOrCreate(['name' => 'Superadmin', 'team_id' => 0, 'guard_name' => 'web']);
        setPermissionsTeamId(0);
        $this->usuario->assignRole($rol);
        $this->actingAs($this->usuario)->withSession(['institution_context' => []]);
        $inicio = $this->get(route('admin.dashboard'))->assertOk()->assertSee('Crear establecimiento');
        $barraOriginal = $this->comprobarEncabezado($inicio->getContent());
        $global = $this->get(route('designaciones.index'))->assertOk()->assertSee('Crear establecimiento');
        $this->assertSame($barraOriginal, $this->comprobarEncabezado($global->getContent()));
    }

    public function test_cambio_de_rol_actualiza_el_sidebar_de_las_paginas_globales(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get(route('invitaciones.index'))->assertOk()->assertSee('Inicio docente')
            ->assertDontSee(route('school.alumnos.index'));

        $this->post(route('institution.context.switch'), [
            'school_id' => $this->escuela->id, 'role_id' => $colegio->id,
            'context_token' => session(\App\Services\InstitutionContextService::SESSION_TOKEN),
        ])->assertRedirect(route('home'));

        foreach (['invitaciones.index', 'responsabilidades.index', 'designaciones.index'] as $ruta) {
            $respuesta = $this->get(route($ruta))->assertOk()
                ->assertSee(route('school.alumnos.index'))->assertDontSee('Inicio docente');
            $this->comprobarEncabezado($respuesta->getContent());
        }
    }

    public function test_pantallas_de_cuenta_autenticadas_incluyen_navegacion_completa(): void
    {
        $this->actingAs($this->usuario)->withSession(['institution_context' => []]);
        foreach (['verification.notice', 'password.confirm', 'password.request'] as $ruta) {
            $respuesta = $this->get(route($ruta))->assertOk();
            $this->comprobarEncabezado($respuesta->getContent());
        }
        $restablecer = $this->get(route('password.reset', ['token' => 'prueba-no-utilizable']))->assertOk();
        $this->comprobarEncabezado($restablecer->getContent());
    }

    public function test_contexto_de_otra_institucion_permite_modulos_aislados(): void
    {
        $otra = $this->segundaInstitucion();
        $colegio = $this->asignarRol('Colegio', $otra);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio, $otra));
        $respuesta = $this->get(route('invitaciones.index'))->assertOk()
            ->assertSee('Mis perfiles')->assertSee(route('school.alumnos.index'))
            ->assertSee('Ver todas las notificaciones');
        $this->comprobarEncabezado($respuesta->getContent());
        $this->get(route('school.dashboard'))->assertOk();
    }
}
