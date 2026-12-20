<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DesignacionAdministrativa;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Services\CicloInstitucionalService;
use App\Services\DesignacionAdministrativaService;
use App\Services\InstitutionRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchoolsController extends Controller
{
    private function iniciarToken(): void
    {
        if (!session(\App\Services\InstitutionContextService::SESSION_TOKEN)) {
            session([\App\Services\InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
        }
    }

    public function create()
    {
        $this->iniciarToken();
        return view('superadmin.create');
    }

    public function store(Request $request, CicloInstitucionalService $servicio)
    {
        $escuela = $servicio->crear($request);
        return $request->expectsJson() ? response()->json(['id' => $escuela->id, 'estado' => $escuela->estado], 201)
            : redirect()->route('admin.schools.edit', $escuela->id)->with('status', 'Institución creada en suspensión, pendiente de configuración y designación administrativa.');
    }

    public function edit(int $id)
    {
        $this->iniciarToken();
        $school = Schools::findOrFail($id);
        $historial = DB::table('operaciones_instituciones')->where('school_id', $id)->orderByDesc('secuencia')->get();
        $designaciones = DesignacionAdministrativa::where('school_id', $id)->latest()->get();
        $administradores = app(CicloInstitucionalService::class)->administradores($school);
        return view('superadmin.edit', compact('school', 'historial', 'designaciones', 'administradores'));
    }

    public function update(Request $request, CicloInstitucionalService $servicio)
    {
        $servicio->autorizar($request);
        $datos = $request->validate(['school_id' => 'required|integer', 'name_school' => 'required|string|max:255',
            'description' => 'required|string|max:10000', 'email' => 'prohibited', 'user_id' => 'prohibited', 'estado' => 'prohibited']);
        DB::transaction(function () use ($request, $datos, $servicio) {
            $school = Schools::whereKey($datos['school_id'])->lockForUpdate()->firstOrFail();
            $school->update(['name' => $datos['name_school'], 'description' => $datos['description']]);
            $servicio->auditar($school, $request->user()->id, 'editar', $school->estado, 'Edición de datos institucionales',
                (string) Str::uuid(), hash('sha256', json_encode($datos)), ['name' => $school->name, 'description' => $school->description]);
        });
        return $request->expectsJson() ? response()->json(['message' => 'Institución actualizada.'])
            : redirect()->route('admin.schools.edit', $datos['school_id'])->with('status', 'Datos institucionales actualizados sin modificar identidades personales.');
    }

    public function destroy(Request $request, CicloInstitucionalService $servicio)
    {
        $request->validate(['school_id' => 'required|integer']);
        $escuela = $servicio->cambiarEstado($request, (int) $request->school_id);
        return $request->expectsJson() ? response()->json(['estado' => $escuela->estado, 'version' => $escuela->version_institucional])
            : redirect()->route('admin.schools.edit', $escuela->id)->with('status', 'Transición institucional registrada.');
    }

    public function designar(Request $request, int $id, DesignacionAdministrativaService $servicio)
    {
        $d = $servicio->solicitar($request, $id);
        return $request->expectsJson() ? response()->json(['referencia' => $d->id], 202) : back()->with('status', 'Designación registrada; requiere aceptación del titular.');
    }

    public function revocarDesignacion(Request $request, string $id, DesignacionAdministrativaService $servicio)
    {
        $servicio->revocar($request, $id);
        return $request->expectsJson() ? response()->json(['message' => 'Designación revocada.']) : back()->with('status', 'Designación revocada.');
    }

    public function retirarAdministrador(Request $request, int $id, int $membresia, CicloInstitucionalService $servicio)
    {
        $servicio->autorizar($request);
        $datos = $request->validate(['motivo' => 'required|string|max:255']);
        abort_unless(trim($datos['motivo']) !== '', 422);
        DB::transaction(function () use ($request, $id, $membresia, $servicio, $datos) {
            $escuela = Schools::whereKey($id)->lockForUpdate()->firstOrFail();
            $m = SchoolUser::where('school_id', $id)->lockForUpdate()->findOrFail($membresia);
            $p = $m->rolePeriods()->where('status', 'activa')->whereHas('role', function ($q) { $q->where('name', 'Colegio'); })->firstOrFail();
            app(InstitutionRoleService::class)->revocar($m->user, $m, $p->role_id, $datos['motivo']);
            $servicio->auditar($escuela, $request->user()->id, 'retirar_administrador', $escuela->estado, $datos['motivo'],
                (string) Str::uuid(), hash('sha256', $m->id.'|retirar'), ['membresia_id' => $m->id, 'periodo_rol_id' => $p->id]);
        }, 3);
        return $request->expectsJson() ? response()->json(['message' => 'Rol administrativo retirado.']) : back()->with('status', 'Rol administrativo retirado sin modificar otros roles.');
    }

    public function recuperarPermiso(Request $request, int $id, CicloInstitucionalService $servicio)
    {
        $servicio->restaurarPermiso($request,$id);
        return $request->expectsJson() ? response()->json(['message'=>'Permiso administrativo recuperado.']) : back()->with('status','Permiso administrativo recuperado expresamente.');
    }
}
