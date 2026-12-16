<?php

namespace Tests\Unit;

use App\Http\Middleware\CheckRole;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CheckRoleTest extends TestCase
{
    public function test_permite_colegio_en_una_ruta_compartida(): void
    {
        $response = $this->ejecutarMiddleware(
            $this->usuarioConRoles('Colegio'),
            'Colegio|Docente'
        );

        $this->assertSame('ok', $response->getContent());
    }

    public function test_permite_docente_en_una_ruta_compartida(): void
    {
        $response = $this->ejecutarMiddleware(
            $this->usuarioConRoles('Docente'),
            'Colegio|Docente'
        );

        $this->assertSame('ok', $response->getContent());
    }

    public function test_permite_cualquiera_de_los_roles_de_un_usuario_con_multiples_roles(): void
    {
        $response = $this->ejecutarMiddleware(
            $this->usuarioConRoles('Alumno', 'Docente'),
            'Colegio|Docente'
        );

        $this->assertSame('ok', $response->getContent());
    }

    public function test_deniega_usuario_sin_roles_con_http_403(): void
    {
        $this->assertDenegadoConHttp403($this->usuarioConRoles(), 'Colegio');
    }

    public function test_deniega_rol_inexistente_con_http_403(): void
    {
        $this->assertDenegadoConHttp403($this->usuarioConRoles('Colegio'), 'RolInexistente');
    }

    public function test_deniega_capitalizacion_incorrecta_con_http_403(): void
    {
        $this->assertDenegadoConHttp403($this->usuarioConRoles('Colegio'), 'colegio');
    }

    public function test_deniega_parametros_vacios_con_http_403(): void
    {
        $this->assertDenegadoConHttp403($this->usuarioConRoles());
    }

    public function test_deniega_separadores_vacios_con_http_403(): void
    {
        $this->assertDenegadoConHttp403($this->usuarioConRoles(), '||');
    }

    public function test_ignora_separadores_vacios_entre_roles_validos(): void
    {
        $response = $this->ejecutarMiddleware(
            $this->usuarioConRoles('Docente'),
            '|Colegio||Docente|'
        );

        $this->assertSame('ok', $response->getContent());
    }

    public function test_redirige_al_login_si_no_hay_usuario_autenticado(): void
    {
        $request = Request::create('/admin/dashboard');
        $request->setUserResolver(static function () {
            return null;
        });

        $response = (new CheckRole())->handle($request, static function () {
            return response('ok');
        }, 'Superadmin');

        $this->assertTrue($response->isRedirection());
        $this->assertSame(route('login'), $response->getTargetUrl());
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

    private function ejecutarMiddleware(User $usuario, ...$roles)
    {
        $request = Request::create('/restringida');
        $request->setUserResolver(static function () use ($usuario) {
            return $usuario;
        });

        return (new CheckRole())->handle($request, static function () {
            return response('ok');
        }, ...$roles);
    }

    private function assertDenegadoConHttp403(User $usuario, ...$roles): void
    {
        try {
            $this->ejecutarMiddleware($usuario, ...$roles);
            $this->fail('Se esperaba una respuesta HTTP 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }
}
