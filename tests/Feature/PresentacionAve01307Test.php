<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PresentacionAve01307Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->get('/_pruebas/presentacion/{codigo}', function (int $codigo) {
            abort($codigo, 'La solicitud no puede completarse.');
        })->where('codigo', '403|409');
    }

    public static function errores(): array
    {
        return [[403], [409]];
    }

    /** @dataProvider errores */
    public function test_error_html_conserva_codigo_y_renderiza_sin_sesion(int $codigo): void
    {
        $this->get('/_pruebas/presentacion/'.$codigo)->assertStatus($codigo)
            ->assertSee('La solicitud no puede completarse.')
            ->assertSee('Volver al inicio de sesión')->assertSee('css/atlantis.min.css')
            ->assertDontSee('css/app.css')->assertDontSee('wrapper-login');
    }

    /** @dataProvider errores */
    public function test_error_renderiza_con_usuario_sin_roles_y_contexto_invalido(int $codigo): void
    {
        $usuario = User::create(['name' => 'Prueba de presentación', 'email' => uniqid('vista-').'@example.test',
            'password' => bcrypt(bin2hex(random_bytes(32)))]);
        $this->actingAs($usuario)->withSession(['institution_context' => ['school_id' => 999999999, 'role_id' => 999999999]])
            ->get('/_pruebas/presentacion/'.$codigo)->assertStatus($codigo)
            ->assertSee('Seleccionar contexto institucional')->assertSee('Cerrar sesión');
    }

    /** @dataProvider errores */
    public function test_error_ajax_conserva_json_y_codigo_http(int $codigo): void
    {
        $this->getJson('/_pruebas/presentacion/'.$codigo)->assertStatus($codigo)
            ->assertJsonPath('message', 'La solicitud no puede completarse.')
            ->assertDontSee('<html', false);
    }
}
