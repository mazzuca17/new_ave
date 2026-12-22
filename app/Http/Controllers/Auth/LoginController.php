<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    protected $redirectTo = 'admin/dashboard';

    const MESSAGE_ERROR_CREDENTIALS = 'Las credenciales ingresadas no coinciden con nuestros registros.';

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function login(Request $request)
    {
        $input = $request->all();

        $this->validate($request, [
            'email'    => 'required|string',
            'password' => 'required|string',
        ]);

        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);
            return $this->sendLockoutResponse($request);
        }

        $fieldType = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';
        if (auth()->attempt([$fieldType => $input['email'], 'password' => $input['password']])) {
            $request->session()->regenerate();
            $this->clearLoginAttempts($request);
            return RouteServiceProvider::redireccionarSegunRol(Auth::user());
        }

        $this->incrementLoginAttempts($request);

        return redirect()->route('login')
            ->with('status', self::MESSAGE_ERROR_CREDENTIALS);
    }

    protected function throttleKey(Request $request)
    {
        return 'login:'.hash('sha256', Str::lower(trim($request->input('email'))).'|'.$request->ip());
    }

    protected function sendLockoutResponse(Request $request)
    {
        $segundos = $this->limiter()->availableIn($this->throttleKey($request));
        $unidad = $segundos === 1 ? 'segundo' : 'segundos';

        return redirect()->route('login')
            ->with('status', 'Demasiados intentos fallidos. Volvé a intentar en '.$segundos.' '.$unidad.'.');
    }

    protected function loggedOut(Request $request)
    {
        return redirect()->route('login');
    }
}
