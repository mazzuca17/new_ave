<?php

namespace App\Http\Controllers;

use App\Models\DesignacionAdministrativa;
use App\Services\DesignacionAdministrativaService;
use App\Services\InstitutionContextService;
use Illuminate\Http\Request;

class DesignacionAdministrativaController extends Controller
{
    private function pagina(array $datos = [])
    {
        if (!session(InstitutionContextService::SESSION_TOKEN)) {
            session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
        }
        return response()->view('superadmin.designaciones', $datos)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(Request $request)
    {
        $designaciones = DesignacionAdministrativa::where('destinatario_id', $request->user()->id)->with('institucion')->latest()->get();
        return $this->pagina(compact('designaciones'));
    }

    public function preparar(Request $request, string $id, DesignacionAdministrativaService $servicio)
    {
        $token = $servicio->preparar($request, $id);
        $designacion = DesignacionAdministrativa::where('destinatario_id', $request->user()->id)->findOrFail($id);
        return $this->pagina(compact('designacion', 'token'));
    }

    public function aceptar(Request $request, string $id, DesignacionAdministrativaService $servicio)
    {
        $token = $request->input('token');
        $request->replace($request->except('token'));
        $request->query->remove('token');
        abort_if(count(array_diff(array_keys($request->all()), ['_token','context_token','context_school_id','context_role_id'])) > 0, 422);
        $servicio->aceptar($request, $id, $token);
        return $request->expectsJson() ? response()->json(['message' => 'Designación aceptada sin activar la institución.'])
            : redirect()->route('designaciones.index')->with('status', 'Designación aceptada. La activación institucional corresponde al Superadmin.');
    }
}
