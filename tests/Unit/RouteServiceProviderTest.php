<?php

namespace Tests\Unit;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RouteServiceProviderTest extends TestCase
{
    /**
     * @dataProvider destinosDisponibles
     */
    public function test_redirecciona_a_un_dashboard_disponible(string $rol, string $destino): void
    {
        $respuesta = RouteServiceProvider::redireccionarSegunRol($this->usuarioConRoles($rol));

        $this->assertSame(route($destino), $respuesta->getTargetUrl());
    }

    public function test_prioriza_superadmin_colegio_y_docente(): void
    {
        $respuesta = RouteServiceProvider::redireccionarSegunRol(
            $this->usuarioConRoles('Docente', 'Colegio', 'Superadmin')
        );

        $this->assertSame(route('admin.dashboard'), $respuesta->getTargetUrl());
    }

    public function test_devuelve_403_si_no_hay_destino_disponible(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('El usuario no tiene un destino disponible para su rol.');

        RouteServiceProvider::redireccionarSegunRol($this->usuarioConRoles('Padre'));
    }

    public static function destinosDisponibles(): array
    {
        return [
            'superadmin' => ['Superadmin', 'admin.dashboard'],
            'colegio'    => ['Colegio', 'school.dashboard'],
            'docente'    => ['Docente', 'docente.dashboard'],
        ];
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
