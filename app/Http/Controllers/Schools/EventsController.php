<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\Cursos;
use App\Models\Eventos;
use App\Models\Materias;
use App\Models\TypeEvent;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EventsController extends Controller
{
    private function eventos()
    {
        return Eventos::consistentes()->where('school_id', $this->institucionActiva()->id);
    }

    public function create()
    {
        $this->institucionActiva();
        return view('school.eventos.create');
    }

    private function datos(Request $request, bool $ajax = false): array
    {
        $datos = $request->validate([
            'title' => 'required|string|max:255',
            'description' => $ajax ? 'nullable|string' : 'required|string',
            $ajax ? 'date' : 'fecha' => 'required|date',
            $ajax ? 'id_curso' : 'curso_id' => 'nullable|integer',
            $ajax ? 'id_materia' : 'materia_id' => 'nullable|integer',
            $ajax ? 'type' : 'tipo_evento' => 'nullable|string|max:100',
        ]);
        $institucion = $this->institucionActiva()->id;
        $campoCurso = $ajax ? 'id_curso' : 'curso_id';
        $campoMateria = $ajax ? 'id_materia' : 'materia_id';
        $tipo = $request->input($ajax ? 'type' : 'tipo_evento');
        $curso = null;
        if ($request->filled($campoCurso)) {
            $curso = Cursos::consistentes()->where('school_id', $institucion)->find($request->input($campoCurso));
            if (!$curso) { throw ValidationException::withMessages([$campoCurso => 'El curso no pertenece a la institución activa.']); }
        }
        if ($request->filled($campoMateria)) {
            $materia = Materias::consistentes()->where('school_id', $institucion)->find($request->input($campoMateria));
            if (!$materia || !$curso || (int) $materia->curso_id !== $curso->id) {
                throw ValidationException::withMessages([$campoMateria => 'La materia debe pertenecer al curso y a la institución activa.']);
            }
        }
        if (in_array($tipo, ['evaluacion', 'entrega_tp'], true) && (!$curso || !$request->filled($campoMateria))) {
            throw ValidationException::withMessages([$campoMateria => 'Debe seleccionar un curso y una materia para este tipo de evento.']);
        }
        $resultado = ['title' => $datos['title'], 'description' => $datos['description'] ?? '',
            'fecha' => $datos[$ajax ? 'date' : 'fecha']];
        if ($request->has($campoCurso)) { $resultado['curso_id'] = $request->input($campoCurso); }
        if ($request->has($campoMateria)) { $resultado['materia_id'] = $request->input($campoMateria); }
        if ($tipo !== null) {
            $tipoEvento = TypeEvent::where('name', $tipo)->first();
            if (!$tipoEvento) { throw ValidationException::withMessages(['tipo_evento' => 'El tipo de evento no es válido.']); }
            $resultado['type_event'] = $tipoEvento->id;
        }
        return $resultado;
    }

    public function store(Request $request)
    {
        $datos = $this->datos($request);
        if (!isset($datos['type_event'])) { throw ValidationException::withMessages(['tipo_evento' => 'El tipo de evento es obligatorio.']); }
        Eventos::create($datos + ['school_id' => $this->institucionActiva()->id, 'user_id' => auth()->id()]);
        return redirect()->route('school.events.view')->with('status', 'Evento registrado satisfactoriamente.');
    }

    public function edit(int $event_id)
    {
        $event = $this->eventos()->findOrFail($event_id);
        return view('school.eventos.edit', compact('event'));
    }

    public function update(Request $request)
    {
        $request->validate(['event_id' => 'required|integer']);
        $evento = $this->eventos()->findOrFail($request->event_id);
        $evento->update($this->datos($request));
        return redirect()->route('school.events.edit', ['event_id' => $evento->id])->with('status', 'Evento actualizado satisfactoriamente.');
    }

    public function viewAll()
    {
        $curso = null;
        $events = $this->eventos()->with(['materia', 'schools', 'author', 'curso', 'TypeEvent'])->get();
        return view('school.eventos.listado', compact('events', 'curso'));
    }

    public function getCursos()
    {
        return response()->json(Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->get(['id', 'name']));
    }

    public function getMaterias(Request $request)
    {
        $request->validate(['curso_id' => 'required|integer']);
        $curso = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($request->curso_id);
        return response()->json(Materias::consistentes()->where('school_id', $curso->school_id)->where('curso_id', $curso->id)->get(['id', 'nombre']));
    }

    public function getEventByID(int $id_event)
    {
        return response()->json($this->eventos()->with('materia', 'curso', 'TypeEvent')->findOrFail($id_event));
    }

    public function updateEventByID(Request $request, int $event_id)
    {
        $evento = $this->eventos()->findOrFail($event_id);
        $evento->update($this->datos($request, true));
        return response()->json(['success' => true, 'message' => 'Evento actualizado correctamente', 'data' => $evento]);
    }

    public function deleteEventByID(Request $request, int $event_id)
    {
        $this->eventos()->findOrFail($event_id)->delete();
        return response()->json(['success' => true, 'message' => 'Evento eliminado correctamente']);
    }
}
