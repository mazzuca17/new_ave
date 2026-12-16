<?php

namespace Tests\Unit;

use App\Http\Middleware\RedirectIfAuthenticated;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RedirectIfAuthenticatedTest extends TestCase
{
    public function test_redirige_una_sesion_activa_al_dashboard_disponible(): void
    {
        $guard = Mockery::mock();
        $guard->shouldReceive('check')->once()->andReturnTrue();

        Auth::shouldReceive('guard')->once()->with(null)->andReturn($guard);
        Auth::shouldReceive('user')->once()->andReturn($this->usuarioConRoles('Colegio'));

        $respuesta = (new RedirectIfAuthenticated())->handle(
            Request::create('/login'),
            static function () {
                return response('ok');
            }
        );

        $this->assertTrue($respuesta->isRedirection());
        $this->assertSame(route('school.dashboard'), $respuesta->getTargetUrl());
    }

    private function usuarioConRoles(string ...$nombres): User
    {
        $roles = [];

        foreach ($nombres as $nombre) {
            $rol = new Role();
            $rol->name = $nombre;
            $rol->guard_name = 'web';
            $roles[] = $rol;
        }

        $usuario = new User();
        $usuario->setRelation('roles', collect($roles));

        return $usuario;
    }
}
