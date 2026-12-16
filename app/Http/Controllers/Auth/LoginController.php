<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            'email'    => 'required',
            'password' => 'required',
        ]);

        $fieldType = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';
        if (auth()->attempt([$fieldType => $input['email'], 'password' => $input['password']])) {
            $request->session()->regenerate();
            return RouteServiceProvider::redireccionarSegunRol(Auth::user());
        }

        return redirect()->route('login')
            ->with('status', self::MESSAGE_ERROR_CREDENTIALS);
    }

    protected function loggedOut(Request $request)
    {
        return redirect()->route('login');
    }
}
