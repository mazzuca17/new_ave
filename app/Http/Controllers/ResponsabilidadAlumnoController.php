<?php

namespace App\Http\Controllers;

use App\Models\ResponsabilidadAlumno;
use App\Models\Students;
use App\Services\InstitutionContextService;
use App\Services\ResponsabilidadAlumnoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResponsabilidadAlumnoController extends Controller
{
    public function administrar(Request $request)
    {
        $ctx = $request->attributes->get('institution_context');
        $responsabilidades = ResponsabilidadAlumno::where('school_id', $ctx['school_id'])->latest()->paginate(20);
        $alumnos = Students::with('user')->where('school_id', $ctx['school_id'])->get();
        return view('responsabilidades.administrar', compact('responsabilidades', 'alumnos'));
    }

    public function solicitar(Request $request, ResponsabilidadAlumnoService $servicio)
    {
        $r = $servicio->solicitar($request);
        return $request->expectsJson() ? response()->json(['message' => $servicio::MENSAJE, 'referencia' => $r->id], 202)
            : back()->with('status', $servicio::MENSAJE);
    }

    public function detalleInstitucional(Request $request, string $id)
    {
        $r = ResponsabilidadAlumno::where('school_id', $request->attributes->get('institution_context')['school_id'])->findOrFail($id);
        $operaciones = DB::table('operaciones_responsabilidades')->where('responsabilidad_id', $r->id)->orderByDesc('secuencia')->get();
        return view('responsabilidades.institucional', compact('r', 'operaciones'));
    }

    public function operar(Request $request, string $id, ResponsabilidadAlumnoService $servicio)
    {
        $servicio->administrar($request, $id);
        return $request->expectsJson() ? response()->json(['message' => 'La operación quedó registrada.']) : back()->with('status', 'La operación quedó registrada.');
    }

    private function participantes(Request $request)
    {
        return ResponsabilidadAlumno::where(function ($q) use ($request) {
            $q->where('destinatario_id', $request->user()->id)->orWhereHas('alumno', function ($q) use ($request) { $q->where('user_id', $request->user()->id); });
        })->whereNotNull('aprobada_at');
    }

    private function pagina(string $vista, array $datos = [])
    {
        if (!session(InstitutionContextService::SESSION_TOKEN)) {
            session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
        }
        return response()->view($vista, $datos)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function index(Request $request)
    {
        $responsabilidades = $this->participantes($request)->with('institucion')->latest()->paginate(20);
        return $this->pagina('responsabilidades.index', compact('responsabilidades'));
    }

    public function show(Request $request, string $id)
    {
        $r = $this->participantes($request)->findOrFail($id);
        return $this->pagina('responsabilidades.show', compact('r'));
    }

    public function preparar(Request $request, string $id, ResponsabilidadAlumnoService $servicio)
    {
        $accion = $request->validate(['accion' => 'required|in:aceptar,consentir,retirar'])['accion'];
        $token = $servicio->preparar($request, $id, $accion);
        $r = $this->participantes($request)->findOrFail($id);
        return $this->pagina('responsabilidades.confirmar', compact('r', 'token', 'accion'));
    }

    public function responder(Request $request, string $id, ResponsabilidadAlumnoService $servicio)
    {
        $token = $request->input('token');
        $request->replace($request->except('token'));
        $request->query->remove('token');
        $datos = $request->validate(['accion' => 'required|in:aceptar,consentir,retirar']);
        $extras = array_diff(array_keys($request->all()), ['_token', 'context_token', 'context_school_id', 'context_role_id', 'accion']);
        abort_if(count($extras) > 0, 422, 'La confirmación no admite cambios de identidad o autorización.');
        $servicio->responder($request, $id, $datos['accion'], $token);
        return $request->expectsJson() ? response()->json(['message' => 'Tu decisión quedó registrada.'])
            : redirect()->route('responsabilidades.index')->with('status', 'Tu decisión quedó registrada.');
    }

    public function alumno(Request $request, int $id, ResponsabilidadAlumnoService $servicio)
    {
        $r = $servicio->autorizarAlumno($request, $id);
        return response()->view('responsabilidades.autorizacion', compact('r'))->header('Cache-Control', 'no-store, private');
    }
}
