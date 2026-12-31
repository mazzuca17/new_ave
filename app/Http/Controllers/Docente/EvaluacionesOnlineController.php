<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Services\AccesoInstitucionalService;
use App\Services\CierresCalificacionesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EvaluacionesOnlineController extends Controller
{
    private $acceso;
    private $cursos;

    public function __construct(AccesoInstitucionalService $acceso, CierresCalificacionesService $cursos)
    {
        $this->acceso = $acceso;
        $this->cursos = $cursos;
    }

    private function evaluaciones()
    {
        return DB::table('evaluaciones_online')
            ->where('school_id', $this->acceso->institucion()->id)
            ->where('usuario_id', auth()->id());
    }

    public function index()
    {
        $contextos = $this->cursos->contextos('Docente')->get()->keyBy(fn ($c) => $c->materia_ciclo.'-'.$c->periodo_id);
        $evaluaciones = $this->evaluaciones()->orderByDesc('id')->get()->filter(function ($evaluacion) use ($contextos) {
            $evaluacion->contexto = $contextos->get($evaluacion->materia_ciclo.'-'.$evaluacion->periodo);
            return $evaluacion->contexto;
        });
        $versiones = DB::table('versiones_evaluaciones_online')
            ->whereIn('evaluacion_id', $evaluaciones->pluck('id'))->orderByDesc('version')->get()
            ->groupBy('evaluacion_id');
        foreach ($evaluaciones as $evaluacion) {
            $evaluacion->versiones = $versiones[$evaluacion->id]->where('version', '<=', $evaluacion->version)
                ->mapWithKeys(fn ($fila) => [$fila->version => json_decode($fila->contenido)]);
            $evaluacion->contenido = $evaluacion->versiones[$evaluacion->version];
        }
        return view('docente.evaluaciones-online', compact('contextos', 'evaluaciones'));
    }

    private function contenido(array $datos, bool $publicar)
    {
        $obligatorio = $publicar ? 'required' : 'nullable';
        $datos = Validator::make($datos, [
            'titulo' => 'required|string|max:120',
            'instrucciones' => 'nullable|string|max:5000',
            'apertura' => $obligatorio.'|date_format:Y-m-d\TH:i',
            'cierre' => $obligatorio.'|date_format:Y-m-d\TH:i|after:apertura',
            'duracion' => 'nullable|integer|min:1|max:525600',
            'intentos' => 'required|integer|min:1|max:100',
            'mezclar_preguntas' => 'required|boolean',
            'mezclar_opciones' => 'required|boolean',
            'resultados' => 'required|boolean',
            'correctas' => 'required|boolean',
            'preguntas' => $obligatorio.'|array|max:100',
            'preguntas.*' => 'array:enunciado,puntaje,opciones,correcta',
            'preguntas.*.enunciado' => $obligatorio.'|string|max:2000',
            'preguntas.*.puntaje' => $obligatorio.'|numeric|min:0.01|max:9999.99|regex:/^\d+(\.\d{1,2})?$/',
            'preguntas.*.opciones' => $obligatorio.'|array|max:20'.($publicar ? '|min:2' : ''),
            'preguntas.*.opciones.*' => $obligatorio.'|string|max:1000',
            'preguntas.*.correcta' => $obligatorio.'|integer|min:0',
        ], [
            'required' => 'Completá el campo :attribute.',
            'preguntas.required' => 'Agregá al menos una pregunta.',
            'preguntas.*.enunciado.required' => 'Completá el enunciado.',
            'preguntas.*.puntaje.required' => 'Ingresá el puntaje.',
            'preguntas.*.opciones.required' => 'Agregá al menos dos opciones.',
            'preguntas.*.opciones.*.required' => 'Completá el texto de cada opción.',
            'preguntas.*.correcta.required' => 'Marcá una respuesta correcta por pregunta.',
            'preguntas.*.opciones.min' => 'Agregá al menos dos opciones por pregunta.',
            'cierre.after' => 'El cierre debe ser posterior a la apertura.',
            'regex' => 'Ingresá un puntaje con hasta dos decimales.',
        ])->validate();

        $datos['preguntas'] = array_values($datos['preguntas'] ?? []);
        foreach ($datos['preguntas'] as $indice => &$pregunta) {
            $pregunta['opciones'] = array_values($pregunta['opciones'] ?? []);
            if (isset($pregunta['correcta']) && !array_key_exists($pregunta['correcta'], $pregunta['opciones'])) {
                throw ValidationException::withMessages(['correcta' => 'Pregunta '.($indice + 1).'. La respuesta correcta debe pertenecer a la pregunta.']);
            }
            if ($publicar && count(array_unique($pregunta['opciones'])) !== count($pregunta['opciones'])) {
                throw ValidationException::withMessages(['opciones' => 'Pregunta '.($indice + 1).'. Usá opciones diferentes en cada pregunta.']);
            }
        }
        return $datos;
    }

    private function bloquear(Request $request, int $id)
    {
        $evaluacion = $this->evaluaciones()->lockForUpdate()->find($id) ?? abort(404);
        $contexto = $this->cursos->contexto(new Request([
            'materia_ciclo' => $evaluacion->materia_ciclo, 'periodo' => $evaluacion->periodo,
        ]));
        abort_unless((int) $request->input('version') === (int) $evaluacion->version, 409);
        return [$evaluacion, $contexto];
    }

    public function guardar(Request $request)
    {
        $request->validate(['id' => 'nullable|integer|min:1', 'version' => 'nullable|required_with:id|integer|min:1']);
        $datos = $request->all();
        if ($request->has('cuestionario')) {
            $request->validate(['cuestionario' => 'required|json']);
            $datos['preguntas'] = json_decode($request->cuestionario, true);
            if (!is_array($datos['preguntas'])) {
                throw ValidationException::withMessages(['preguntas' => 'El cuestionario debe contener una lista de preguntas.']);
            }
            array_walk_recursive($datos['preguntas'], function (&$valor) {
                if (is_string($valor)) {
                    $valor = trim($valor);
                    $valor = $valor === '' ? null : $valor;
                }
            });
        }
        $contenido = $this->contenido($datos, false);
        DB::transaction(function () use ($request, $contenido) {
            $contexto = $this->cursos->contexto($request);
            $datos = ['materia_ciclo' => $contexto->materia_ciclo, 'periodo' => $contexto->periodo_id, 'updated_at' => now()];
            if ($request->filled('id')) {
                [$evaluacion] = $this->bloquear($request, $request->id);
                abort_unless($evaluacion->estado === 'Borrador', 409);
                $id = $evaluacion->id;
                $version = $evaluacion->version + 1;
                $this->evaluaciones()->where('id', $id)->update($datos + compact('version'));
            } else {
                $version = 1;
                $id = DB::table('evaluaciones_online')->insertGetId($datos + compact('version') + [
                    'school_id' => $this->acceso->institucion()->id, 'usuario_id' => auth()->id(),
                    'estado' => 'Borrador', 'created_at' => now(),
                ]);
            }
            DB::table('versiones_evaluaciones_online')->insert([
                'evaluacion_id' => $id, 'version' => $version, 'created_at' => now(),
                'contenido' => json_encode($contenido + $datos, JSON_THROW_ON_ERROR),
            ]);
        }, 3);
        return back()->with('success', 'Borrador guardado correctamente');
    }

    public function estado(Request $request, int $id)
    {
        $request->validate(['version' => 'required|integer|min:1', 'estado' => 'required|string']);
        DB::transaction(function () use ($request, $id) {
            [$evaluacion, $contexto] = $this->bloquear($request, $id);
            $transiciones = ['Borrador' => ['Publicada', 'Archivada'], 'Publicada' => ['Cerrada'], 'Cerrada' => ['Archivada']];
            abort_unless(in_array($request->estado, $transiciones[$evaluacion->estado] ?? [], true), 409);
            if ($request->estado === 'Publicada') {
                $contenido = DB::table('versiones_evaluaciones_online')->where('evaluacion_id', $id)
                    ->where('version', $evaluacion->version)->value('contenido');
                $datos = $this->contenido(json_decode($contenido, true), true);
                if ($datos['cierre'] <= now('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i')) {
                    throw ValidationException::withMessages(['cierre' => 'El cierre debe ser futuro.']);
                }
                if (!$this->cursos->alumnos($contexto)->exists()) {
                    throw ValidationException::withMessages(['matricula' => 'El curso debe tener estudiantes con matrícula vigente.']);
                }
            }
            $this->evaluaciones()->where('id', $id)->update(['estado' => $request->estado, 'updated_at' => now()]);
        }, 3);
        return back()->with('success', [
            'Publicada' => 'Evaluación publicada correctamente',
            'Cerrada' => 'Evaluación cerrada correctamente',
            'Archivada' => 'Evaluación archivada correctamente',
        ][$request->estado]);
    }
}