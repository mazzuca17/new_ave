<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

class LoginThrottleTest extends TestCase
{
    use CreatesApplication;

    protected $directorioCache;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->directorioCache = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ave-login-'.bin2hex(random_bytes(12));
        $this->app->instance(RateLimiter::class, new RateLimiter(new Repository(new FileStore(new Filesystem(), $this->directorioCache))));

        $usuario = new User(['email' => 'docente@example.test']);
        $usuario->setRelation('roles', collect([new Role(['name' => 'Docente', 'guard_name' => 'web'])]));
        $otroUsuario = new User(['email' => 'otro@example.test']);
        $usuarios = collect([$usuario, $otroUsuario])->keyBy('email');

        $proveedor = Mockery::mock(UserProvider::class);
        $proveedor->shouldReceive('retrieveByCredentials')->andReturnUsing(function ($credenciales) use ($usuarios) {
            return $usuarios->get(strtolower($credenciales['email']));
        });
        $proveedor->shouldReceive('validateCredentials')->andReturnUsing(function ($usuario, $credenciales) {
            return $credenciales['password'] === 'clave-de-prueba';
        });
        Auth::guard()->setProvider($proveedor);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        (new Filesystem())->deleteDirectory($this->directorioCache);
        parent::tearDown();
    }

    public function test_bloquea_el_sexto_intento_con_email_normalizado_incluso_con_clave_correcta(): void
    {
        $this->fallarIntentos('docente@example.test', 4);
        $this->fallarIntentos(' DOCENTE@EXAMPLE.TEST ', 1);

        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Demasiados intentos fallidos. Volvé a intentar en 60 segundos.');
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('Demasiados intentos fallidos.');
    }

    public function test_el_bloqueo_vence_a_los_60_segundos_sin_extenderse(): void
    {
        $inicio = now()->startOfSecond();
        $this->travelTo($inicio);
        $this->fallarIntentos('docente@example.test', 5);

        $this->travelTo($inicio->copy()->addSeconds(59));
        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'incorrecta'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Demasiados intentos fallidos. Volvé a intentar en 1 segundo.');

        $this->travelTo($inicio->copy()->addSeconds(60));
        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('docente.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_autenticacion_exitosa_restablece_el_contador(): void
    {
        $this->fallarIntentos('docente@example.test', 4);
        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'clave-de-prueba'])
            ->assertRedirect(route('docente.dashboard'));
        $this->assertAuthenticated();
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->fallarIntentos('docente@example.test', 5);
        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'incorrecta'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Demasiados intentos fallidos. Volvé a intentar en 60 segundos.');
    }

    public function test_separa_los_intentos_por_email_e_ip_sin_revelar_si_existe_el_usuario(): void
    {
        $this->fallarIntentos('inexistente@example.test', 5);
        $this->post(route('login'), ['email' => 'inexistente@example.test', 'password' => 'incorrecta'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Demasiados intentos fallidos. Volvé a intentar en 60 segundos.');

        $this->fallarIntentos('docente@example.test', 5);
        $this->post(route('login'), ['email' => 'docente@example.test', 'password' => 'incorrecta'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Demasiados intentos fallidos. Volvé a intentar en 60 segundos.');
        $this->fallarIntentos('otro@example.test', 1);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->fallarIntentos('docente@example.test', 1);
    }

    private function fallarIntentos(string $email, int $cantidad): void
    {
        for ($intento = 0; $intento < $cantidad; $intento++) {
            $this->post(route('login'), ['email' => $email, 'password' => 'incorrecta'])
                ->assertRedirect(route('login'))
                ->assertSessionHas('status', LoginController::MESSAGE_ERROR_CREDENTIALS);
            $this->assertGuest();
        }
    }
}
