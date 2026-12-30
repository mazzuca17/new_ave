<?php

namespace App\Http\Controllers;

use App\Services\AccesoInstitucionalService;
use App\Services\ArchivoCalificaciones;
use App\Services\BoletinesPdfService;
use App\Services\ConsultasCalificacionesService;
use Illuminate\Http\Request;

class ConsultasCalificacionesController extends Controller
{
    public function publicar(Request $request, ConsultasCalificacionesService $servicio)
    {
        abort_unless($request->attributes->get('institution_context')['role']->name === 'Colegio', 403);
        $servicio->publicar($request->validate([
            'accion' => 'required|in:publicacion,retiro_publicacion,visibilidad_cursada',
            'grupo' => 'required_unless:accion,visibilidad_cursada|regex:/^\d+-\d+$/',
            'ultimo' => 'required_unless:accion,visibilidad_cursada|integer|min:0',
            'motivo' => 'required_if:accion,retiro_publicacion|nullable|string|max:500',
            'visible' => 'required_if:accion,visibilidad_cursada|boolean',
        ]));
        return redirect()->route('consultas.calificaciones')->with('success', 'Cambios registrados.');
    }

    public function index(Request $request, ConsultasCalificacionesService $servicio, AccesoInstitucionalService $acceso)
    {
        $institucion = $acceso->institucion();
        $rol = $request->attributes->get('institution_context')['role']->name;
        $colegio = $rol === 'Colegio';
        $personal = in_array($rol, ['Alumno', 'Padre']);
        abort_unless($personal || $rol === 'Docente' || ($colegio && $request->user()->can('administrar institución')), 403);
        $filtros = $request->validate([
            'ciclo' => 'nullable|integer', 'curso' => 'nullable|integer', 'periodo' => 'nullable|integer',
            'alumno' => 'nullable|integer', 'materia' => 'nullable|integer', 'situacion' => 'nullable|string',
            'recuperatorios' => 'nullable|boolean', 'formato' => 'nullable|in:pdf,xlsx,csv,boletin,consolidado',
            'etapa' => 'nullable|string',
            'grupo' => 'nullable|regex:/^\d+-\d+$/', 'version' => 'nullable|integer|min:0',
        ]);
        $formato = $filtros['formato'] ?? null;
        $boletin = $formato === 'boletin';
        abort_if($personal && $formato && !$boletin && $formato !== 'consolidado', 403);
        abort_if(!$personal && $formato === 'consolidado', 403);
        $historial = $servicio->historial($institucion->id);
        $visible = $historial->where('accion', 'visibilidad_cursada')->last()->datos['visible'] ?? false;
        $eventos = $historial->where('accion', '!=', 'visibilidad_cursada')->groupBy('grupo');
        $vigentes = $eventos->map->last()->where('accion', '!=', 'retiro_publicacion');
        $responsables = $rol === 'Padre' ? $servicio->alumnos($request->user(), $rol, $institucion->id, true) : collect();
        $alumnos = $rol === 'Padre' ? $responsables->keys() : ($personal ? $servicio->alumnos($request->user(), $rol, $institucion->id) : null);
        $historico = $boletin && !empty($filtros['version']);
        $grupos = $historico || $personal ? collect() : $servicio->borradores($rol, null);
        $documentos = collect();
        if ($personal) {
            foreach ($vigentes as $clave => $evento) {
                $grupo = $evento->datos;
                $grupo['filas'] = collect($grupo['filas'])->whereIn('alumno_id', $alumnos)->values()->all();
                if ($grupo['filas']) {
                    $grupos[$clave] = $grupo;
                }
            }
        } elseif ($colegio) {
            $documentos = $historial->whereIn('accion', ['publicacion', 'correccion_publicada']);
        }
        if ($boletin) {
            $clave = $filtros['grupo'] ?? '';
            $version = $filtros['version'] ?? null;
            $grupo = $grupos->get($clave);
            if ($colegio && $version) {
                $grupo = $documentos->where('grupo', $clave)->firstWhere('datos.version', $version)->datos ?? null;
            }
            abort_unless(($colegio || $personal) && $grupo && $version !== null && $grupo['version'] == $version, 403);
            abort_if($personal && (!$version || empty($filtros['alumno'])), 403);
            $grupo['estado'] = $grupo['version'] ? 'Publicado · Versión '.$grupo['version'] : 'Borrador';
            $filas = $this->filas(collect([$grupo]))->when($request->filled('alumno'), fn ($filas) => $filas->where('alumno_id', $filtros['alumno']));
            abort_if($filas->isEmpty(), 403);
            return BoletinesPdfService::descargar($institucion, $filas, true);
        }

        $grupos = $grupos->map(function ($grupo, $clave) use ($eventos) {
            return $this->conEstado($grupo, $eventos->get($clave)?->last());
        });
        $filas = $this->filas($grupos);
        $opciones = [];
        $seleccion = $filtros;
        $campos = ['ciclo', 'curso', 'periodo', 'alumno', 'materia', 'situacion'];
        if ($personal) {
            abort_if($formato && (!$request->filled('alumno') || !$request->filled('ciclo')), 403);
            $alumno = $filtros['alumno'] ?? $alumnos->first();
            abort_if($alumno !== null && !$alumnos->contains($alumno), 403);
            $filas = $filas->where('alumno_id', $alumno);
            if ($responsables->count() > 1) {
                $opciones['alumno'] = $responsables;
            }
            $opciones['ciclo'] = $filas->pluck('ciclo', 'ciclo_id')->sortKeysDesc();
            $ciclo = $filtros['ciclo'] ?? $opciones['ciclo']->keys()->first();
            $filas = $filas->where('ciclo_id', $ciclo);
            $filas = $filas->sortBy(['curso', 'materia', ['periodo_id', 'asc']])
                ->sortBy(fn ($fila) => !$fila['periodo_id'])->values();
            $opciones['etapa'] = $filas->pluck('periodo', 'periodo');
            $seleccion = ['alumno' => $alumno, 'ciclo' => $ciclo, 'etapa' => $filtros['etapa'] ?? null];
            if ($request->filled('etapa')) {
                $filas = $filas->whereStrict('periodo', $seleccion['etapa']);
            }
            $campos = [];
        }
        foreach ($campos as $campo) {
            $clave = $campo === 'situacion' ? $campo : $campo.'_id';
            $opciones[$campo] = $filas->pluck($campo, $clave)->sort();
            if ($request->filled($campo)) {
                $filas = $filas->where($clave, $filtros[$campo]);
            }
        }
        if (!$personal && !empty($filtros['recuperatorios'])) {
            $filas = $filas->filter(fn ($fila) => str_contains(implode(' ', $fila['detalle']), '· Recuperatorio ('));
        }
        if ($formato) {
            abort_if($filas->isEmpty(), 404);
            if ($formato === 'consolidado') {
                return BoletinesPdfService::descargar($institucion, $filas, true, true);
            }
            if ($formato === 'pdf') {
                return BoletinesPdfService::descargar($institucion, $filas, false);
            }
            $tabla = [['Ciclo', 'Curso', 'Período', 'Alumno', 'Materia', 'Resultado', 'Situación', 'Detalle']];
            foreach ($filas as $fila) {
                $tabla[] = [$fila['ciclo'], $fila['curso'], $fila['periodo'], $fila['alumno'], $fila['materia'],
                    $fila['nota'], $fila['situacion'], implode(' / ', $fila['detalle'])];
            }
            return ArchivoCalificaciones::descargar($tabla, $formato);
        }
        $resumen = $filas->countBy('situacion');
        return view('school.consultas-calificaciones', compact('colegio', 'personal', 'visible', 'grupos', 'eventos',
            'vigentes', 'documentos', 'filas', 'opciones', 'resumen', 'seleccion'));
    }

    private function conEstado(array $grupo, $ultimo): array
    {
        if ($grupo['version']) {
            $grupo['estado'] = 'Publicado · Versión '.$grupo['version'];
        } elseif (!$ultimo) {
            $grupo['estado'] = $grupo['cerrado'] ? 'Cerrado pendiente de publicación' : 'Borrador';
        } elseif ($ultimo->accion === 'retiro_publicacion') {
            $grupo['estado'] = 'Retirado · Versión '.$ultimo->datos['version'];
        } elseif ($grupo['cerrado'] && $grupo['cierres'] === $ultimo->datos['cierres']) {
            $grupo['version'] = $ultimo->datos['version'];
            $grupo['estado'] = 'Publicado · Versión '.$grupo['version'];
        } else {
            $grupo['estado'] = 'En revisión · Versión '.$ultimo->datos['version'].' publicada';
        }
        return $grupo;
    }

    private function filas($grupos)
    {
        return $grupos->flatMap(function ($grupo, $clave) {
            $datos = array_diff_key($grupo, ['filas' => true]) + ['grupo' => $clave];
            return collect($grupo['filas'])->map(function ($fila) use ($datos) {
                $fila['situacion'] = ucfirst(str_replace('_', ' ', $fila['situacion']));
                $fila['desglose'] = array_map(function ($texto) use ($datos) {
                    $partes = explode(' · ', $texto);
                    $conRecuperatorio = !$datos['periodo_id'] && count($partes) >= 4
                        && str_starts_with($partes[count($partes) - 2], 'Recuperatorio (')
                        && str_starts_with(end($partes), 'Resultado ');
                    $resultado = $conRecuperatorio ? array_pop($partes) : null;
                    $recuperatorio = $resultado ? array_pop($partes) : null;
                    $nota = array_pop($partes);
                    return [implode(' · ', $partes), $nota, $recuperatorio, $resultado];
                }, $fila['detalle']);
                return $fila + $datos;
            });
        });
    }
}
