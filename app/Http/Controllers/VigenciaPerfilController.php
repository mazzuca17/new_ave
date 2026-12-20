<?php

namespace App\Http\Controllers;

use App\Services\VigenciaPerfilService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VigenciaPerfilController extends Controller
{
    public function show(Request $request, string $tipo, int $id, VigenciaPerfilService $servicio)
    {
        $contexto = $request->attributes->get('institution_context');
        $perfil = $servicio->perfil($tipo, $id, $contexto['school_id']);
        $periodos = $perfil->periodos()->orderByDesc('id')->get();
        $operaciones = DB::table('operaciones_perfiles')->whereIn('periodo_id', $periodos->modelKeys())->orderByDesc('fecha')->get();
        return view('school.perfiles.vigencia', compact('perfil', 'tipo', 'periodos', 'operaciones'));
    }

    public function store(Request $request, string $tipo, int $id, VigenciaPerfilService $servicio)
    {
        $resultado = $servicio->operar($request, $tipo, $id);
        return $request->expectsJson() ? response()->json($resultado) : back()->with('success', $resultado['message']);
    }
}
