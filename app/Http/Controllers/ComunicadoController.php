<?php

namespace App\Http\Controllers;

use App\Models\Comunicado;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\ComunicadosInstitucionalesService;
use App\Services\NotificacionesInstitucionalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ComunicadoController extends Controller
{
    public function index(Request $request, ComunicadosInstitucionalesService $servicio)
    {
        $datos = $request->validate(['q' => 'nullable|string|max:255', 'estado' => 'nullable|in:muro,borradores,archivados']);
        $colegio = $servicio->rol() === 'Colegio';
        $estado = $datos['estado'] ?? 'muro';
        abort_unless($colegio || $estado === 'muro', 403);
        $consulta = $servicio->visibles();
        if ($estado === 'borradores') { $consulta->whereNull('publicado_at'); }
        elseif ($estado === 'archivados') { $consulta->whereNotNull('archivado_at'); }
        else { $consulta->whereNotNull('publicado_at')->whereNull('archivado_at'); }
        if (!empty($datos['q'])) {
            $consulta->where(function ($consulta) use ($datos) {
                $consulta->where('titulo', 'like', '%'.$datos['q'].'%')->orWhere('contenido', 'like', '%'.$datos['q'].'%');
            });
        }
        $comunicados = $consulta->with('autor', 'adjuntos')->withCount('comentarios')->orderByDesc('destacado')
            ->orderByDesc('publicado_at')->orderByDesc('id')->paginate(10)->withQueryString();
        return view('comunicados.index', compact('comunicados', 'colegio', 'estado'));
    }

    public function crear(ComunicadosInstitucionalesService $servicio, ?int $id = null)
    {
        $selector = $servicio->selector();
        $comunicado = $id ? $servicio->visibles()->whereNull('archivado_at')->with('adjuntos')->findOrFail($id) : null;
        return view('comunicados.formulario', $selector + compact('comunicado'));
    }

    public function guardar(Request $request, ComunicadosInstitucionalesService $servicio, ?int $id = null)
    {
        $selector = $servicio->selector();
        $borrador = $request->input('accion') === 'borrador';
        $requerido = $borrador ? 'nullable' : 'required';
        $datos = $request->validate([
            'accion' => 'required|in:borrador,publicar', 'titulo' => $requerido.'|string|max:255',
            'contenido' => $requerido.'|string|max:16000', 'to' => $requerido.'|array', 'to.*' => 'required|string|distinct',
            'destacado' => 'sometimes|boolean', 'comentarios_habilitados' => 'sometimes|boolean',
            'attachments' => 'sometimes|array|max:10', 'attachments.*' => 'file|max:2048|mimes:jpg,jpeg,png,pdf,doc,docx',
            'quitar' => 'sometimes|array', 'quitar.*' => 'integer|distinct',
        ]);
        $seleccion = $datos['to'] ?? [];
        $permitidos = $selector['gruposPersonalizados']->pluck('valor')->concat($selector['users']->pluck('id')->map(function ($id) { return (string) $id; }));
        if (array_diff($seleccion, $permitidos->all())) {
            throw ValidationException::withMessages(['to' => 'Hay destinatarios fuera de la institución activa.']);
        }
        $comunicado = app(AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($request, $servicio, $id, $datos, $seleccion, $borrador, $selector) {
            $comunicado = $id ? $servicio->visibles()->whereNull('archivado_at')->lockForUpdate()->findOrFail($id) : new Comunicado(['school_id' => $this->institucionActiva()->id, 'user_id' => auth()->id()]);
            abort_if($borrador && $comunicado->publicado_at, 422);
            $anteriores = $comunicado->publicado_at ? $comunicado->destinatarios : [];
            $comunicado->fill(['titulo' => $datos['titulo'] ?? null, 'contenido' => $datos['contenido'] ?? null,
                'destinatarios' => $seleccion, 'destacado' => $request->boolean('destacado'), 'comentarios_habilitados' => $request->boolean('comentarios_habilitados')]);
            if (!$borrador && !$comunicado->publicado_at) { $comunicado->publicado_at = now(); }
            $comunicado->save();
            $quitar = $comunicado->adjuntos()->whereIn('id', $datos['quitar'] ?? [])->get();
            if ($quitar->count() !== count($datos['quitar'] ?? []) || $comunicado->adjuntos()->count() - $quitar->count() + count($request->file('attachments', [])) > 10) {
                throw ValidationException::withMessages(['attachments' => 'Revisá los adjuntos seleccionados. Se permiten hasta 10 archivos.']);
            }
            foreach ($quitar as $adjunto) { $adjunto->delete(); }
            $archivos->eliminarAlConfirmar($quitar->pluck('file_path'), 'comunicados');
            foreach ($request->file('attachments', []) as $archivo) {
                $comunicado->adjuntos()->create(['file_path' => $archivos->guardar($archivo, 'comunicados'), 'file_name' => $archivo->getClientOriginalName(), 'mime_type' => $archivo->getMimeType()]);
            }
            if (!$borrador) {
                $resolver = function ($claves) use ($selector) {
                    return collect($claves)->flatMap(function ($clave) use ($selector) { return $selector['integrantes'][$clave] ?? []; })->unique();
                };
                $nuevos = $resolver($seleccion)->diff($resolver($anteriores));
                app(NotificacionesInstitucionalesService::class)->comunicadoPublicado($comunicado, $selector['users']->whereIn('id', $nuevos)->values());
            }
            return $comunicado;
        });
        return redirect()->route('comunicados.show', $comunicado->id)->with('status', $borrador ? 'Borrador guardado.' : 'Comunicado guardado.');
    }

    public function show(int $id, ComunicadosInstitucionalesService $servicio)
    {
        $comunicado = $servicio->visibles()->with('autor', 'adjuntos')->findOrFail($id);
        $colegio = $servicio->rol() === 'Colegio';
        $comentarios = $comunicado->comentarios()->with('autor')->oldest()->paginate(20);
        app(NotificacionesInstitucionalesService::class)->marcarComunicadoLeido(auth()->user(), $id);
        return view('comunicados.show', compact('comunicado', 'colegio', 'comentarios'));
    }

    public function comentar(Request $request, int $id, ComunicadosInstitucionalesService $servicio)
    {
        $comunicado = $servicio->visibles()->lockForUpdate()->findOrFail($id);
        abort_unless($comunicado->publicado_at && !$comunicado->archivado_at && $comunicado->comentarios_habilitados, 403);
        $datos = $request->validate(['contenido' => 'required|string|max:4000']);
        $comunicado->comentarios()->create($datos + ['user_id' => auth()->id()]);
        return redirect()->route('comunicados.show', $id);
    }

    public function archivar(Request $request, int $id, ComunicadosInstitucionalesService $servicio)
    {
        abort_unless($servicio->rol() === 'Colegio', 403);
        $comunicado = $servicio->visibles()->whereNotNull('publicado_at')->lockForUpdate()->findOrFail($id);
        $request->validate(['restaurar' => 'sometimes|boolean']);
        $comunicado->update(['archivado_at' => $request->boolean('restaurar') ? null : ($comunicado->archivado_at ?? now())]);
        return redirect()->route('comunicados.index');
    }

    public function descartar(int $id, ComunicadosInstitucionalesService $servicio)
    {
        abort_unless($servicio->rol() === 'Colegio', 403);
        $comunicado = $servicio->visibles()->whereNull('publicado_at')->lockForUpdate()->findOrFail($id);
        $rutas = $comunicado->adjuntos()->pluck('file_path');
        $comunicado->delete();
        app(AdjuntosInstitucionalesService::class)->eliminarAlConfirmar($rutas, 'comunicados');
        return redirect()->route('comunicados.index', ['estado' => 'borradores'])->with('status', 'Borrador eliminado.');
    }

    public function adjunto(int $id, int $adjunto, ComunicadosInstitucionalesService $servicio)
    {
        $archivo = $servicio->visibles()->findOrFail($id)->adjuntos()->findOrFail($adjunto);
        $ruta = $archivo->file_path;
        abort_unless(strpos($ruta, 'private/ave012/comunicados/') === 0 && strpos($ruta, '..') === false && strpos($ruta, '\\') === false, 404);
        $disco = Storage::disk('local');
        abort_unless($disco->exists($ruta), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if (request()->boolean('imagen') && in_array($archivo->mime_type, ['image/jpeg', 'image/png'], true)) {
            return $disco->response($ruta, basename($archivo->file_name), $headers + ['Content-Type' => $archivo->mime_type]);
        }
        return $disco->download($ruta, basename($archivo->file_name), $headers);
    }
}
