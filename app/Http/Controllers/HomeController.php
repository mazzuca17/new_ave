<?php

namespace App\Http\Controllers;

use App\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::check()) {
            return RouteServiceProvider::redireccionarSegunRol(Auth::user(), !$request->boolean('continuar'));
        }

        return view('auth.login');
    }
}
