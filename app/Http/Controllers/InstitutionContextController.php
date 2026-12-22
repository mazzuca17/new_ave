<?php

namespace App\Http\Controllers;

use App\Services\InstitutionContextService;
use Illuminate\Http\Request;

class InstitutionContextController extends Controller
{
    public function index(InstitutionContextService $service)
    {
        $contextos = $service->contextosValidos(request()->user());

        if ($contextos->count() === 1 && $contextos->first()['role']->name !== 'Padre') {
            $service->establecer($contextos->first());

            return redirect()->intended(route('home'));
        }

        if ($contextos->isEmpty()) {
            abort_if($service->esSuperadmin(request()->user()), 403, 'No hay contextos institucionales vigentes.');
            $service->limpiar();
            return redirect()->route('responsabilidades.index')->with('info', 'No hay contextos institucionales vigentes. Revisá tus responsabilidades para continuar.');
        }

        session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);

        return view('context.institution', compact('contextos'));
    }

    public function switch(Request $request, InstitutionContextService $service)
    {
        $data = $request->validate([
            'school_id' => 'required|integer',
            'role_id' => 'required|integer',
            'context_token' => 'required|string',
        ]);

        if (!hash_equals((string) session(InstitutionContextService::SESSION_TOKEN), $data['context_token'])) {
            abort(409, 'El formulario de contexto esta desactualizado.');
        }

        $contexto = $service->contextosValidos($request->user())
            ->first(function (array $contexto) use ($data) {
                return $contexto['school_id'] === (int) $data['school_id']
                    && $contexto['role_id'] === (int) $data['role_id'];
            });

        if (!$contexto) {
            abort(403, 'El contexto institucional solicitado no esta autorizado.');
        }

        $service->establecer($contexto);

        return redirect()->intended(route('home'));
    }
}
