<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        if (!$request->user()) {
            return redirect()->route('login');
        }

        $rolesRequeridos = [];
        foreach ($roles as $role) {
            $rolesRequeridos = array_merge($rolesRequeridos, explode('|', $role));
        }

        $roles = array_values(array_filter(array_map('trim', $rolesRequeridos), static function ($role) {
            return $role !== '';
        }));

        if (empty($roles) || !$request->user()->hasAnyRole($roles)) {
            abort(403);
        }

        return $next($request);
    }
}
