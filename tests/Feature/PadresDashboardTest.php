<?php

namespace Tests\Feature;

use App\Http\Controllers\Teachers\HomeController;
use App\Models\User;
use Tests\TestCase;

class PadresDashboardTest extends TestCase
{
    public function test_visitante_es_redirigido_al_login(): void
    {
        $respuesta = $this->get(route('padres.dashboard'));

        $respuesta->assertRedirect(route('login'));
    }

    public function test_usuario_padre_autenticado_recibe_403_sin_ejecutar_el_controlador_docente(): void
    {
        $ruta = $this->app->make('router')->getRoutes()->getByName('padres.dashboard');

        $this->assertSame('padres/dashboard', $ruta->uri());
        $this->assertContains('role:Padre', $ruta->gatherMiddleware());
        $this->assertNotSame([HomeController::class, 'index'], $ruta->getAction('uses'));

        $respuesta = $this->actingAs($this->usuarioConRoles('Padre'))
            ->get(route('padres.dashboard'));

        $respuesta->assertForbidden();
        $respuesta->assertSee('El dashboard del rol Padre aún no está disponible.');
    }

    public function test_pagina_403_ofrece_cerrar_sesion_a_usuarios_autenticados(): void
    {
        $respuesta = $this->actingAs(new User())
            ->get(route('padres.dashboard'));

        $respuesta->assertForbidden();
        $respuesta->assertSee(route('logout'));
        $respuesta->assertSee('Cerrar sesión');
    }

    private function usuarioConRoles(string ...$nombres): User
    {
        $roles = [];

        foreach ($nombres as $nombre) {
            $rol = new \Spatie\Permission\Models\Role();
            $rol->name = $nombre;
            $rol->guard_name = 'web';
            $roles[] = $rol;
        }

        $usuario = new User();
        $usuario->setRelation('roles', collect($roles));

        return $usuario;
    }
}
