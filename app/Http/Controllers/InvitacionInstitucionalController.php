<?php

namespace App\Http\Controllers;

use App\Models\InvitacionInstitucional;
use App\Services\InstitutionContextService;
use App\Services\InvitacionInstitucionalService;
use Illuminate\Http\Request;

class InvitacionInstitucionalController extends Controller
{
    private function contextoTitular(Request $request): void
    {
        app(InstitutionContextService::class)->validarSolicitud(
            $request->user(), $request->input('context_school_id'), $request->input('context_role_id'),
            $request->input('context_token'), true
        );
    }

    private function pagina(string $vista, array $datos = [])
    {
        if (!session(InstitutionContextService::SESSION_TOKEN)) {
            session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
        }
        return response()->view($vista, $datos)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function invitacionDelTitular(Request $request, string $id): InvitacionInstitucional
    {
        return InvitacionInstitucional::with(['school', 'cursoCiclo.Cursos', 'cursoCiclo.AcademicYear'])
            ->where('destinatario_id', $request->user()->id)->findOrFail($id);
    }

    public function index(Request $request)
    {
        $invitaciones = InvitacionInstitucional::with('school')->where('destinatario_id', $request->user()->id)->latest()->paginate(20);
        return $this->pagina('invitaciones.index', compact('invitaciones'));
    }

    public function show(Request $request, string $id)
    {
        $invitacion = $this->invitacionDelTitular($request, $id);
        return $this->pagina('invitaciones.show', compact('invitacion'));
    }

    public function preparar(Request $request, string $id)
    {
        $this->contextoTitular($request);
        $token = app(InvitacionInstitucionalService::class)->preparar($id, $request->user());
        $invitacion = $this->invitacionDelTitular($request, $id);
        return $this->pagina('invitaciones.confirmar', compact('invitacion', 'token'));
    }

    public function aceptar(Request $request, string $id)
    {
        $token = $request->input('token');
        $request->replace($request->except('token'));
        $request->query->remove('token');
        $this->contextoTitular($request);
        $extras = array_diff(array_keys($request->all()), ['_token', 'context_token', 'context_school_id', 'context_role_id']);
        abort_if(count($extras) > 0, 422, 'La aceptación no admite cambios de identidad ni parámetros institucionales.');
        app(InvitacionInstitucionalService::class)->aceptar($id, $request->user(), $token);
        if ($request->expectsJson()) { return response()->json(['message' => 'La vinculación fue aceptada.']); }
        return redirect()->route('invitaciones.index')->with('status', 'La vinculación fue aceptada sin modificar tu identidad ni tus otros vínculos.');
    }

    public function administrar(Request $request)
    {
        $contexto = app(InvitacionInstitucionalService::class)->autorizarAdministrador($request);
        $invitaciones = InvitacionInstitucional::where('school_id', $contexto['school_id'])
            ->select(['id', 'rol_solicitado', 'estado', 'expires_at', 'aceptada_at', 'revocada_at'])->latest()->paginate(20);
        return view('invitaciones.administrar', compact('invitaciones'));
    }

    public function solicitar(Request $request)
    {
        $rol = $request->input('rol_solicitado');
        abort_unless(is_string($rol), 403);
        return $this->solicitarPerfil($request, $rol);
    }

    public function solicitarPerfil(Request $request, string $rol)
    {
        $invitacion = app(InvitacionInstitucionalService::class)->solicitar($request, $rol);
        if ($request->expectsJson()) {
            return response()->json(['message' => InvitacionInstitucionalService::MENSAJE, 'referencia' => $invitacion->id], 202);
        }
        return redirect()->back()->with('status', InvitacionInstitucionalService::MENSAJE)->with('referencia', $invitacion->id);
    }

    public function revocar(Request $request, string $id)
    {
        app(InvitacionInstitucionalService::class)->revocar($request, $id);
        if ($request->expectsJson()) { return response()->json(['message' => 'La invitación fue revocada.']); }
        return redirect()->route('school.invitaciones.index')->with('status', 'La invitación fue revocada.');
    }
}
