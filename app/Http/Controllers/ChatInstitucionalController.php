<?php

namespace App\Http\Controllers;

use App\Models\ChatAdjunto;
use App\Models\ChatMensaje;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\ChatInstitucionalService;
use App\Services\NotificacionesInstitucionalesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatInstitucionalController extends Controller
{
    private $chat;

    public function __construct(ChatInstitucionalService $chat)
    {
        $this->chat = $chat;
    }

    public function index(Request $request)
    {
        $this->chat->contexto();
        $datos = $request->validate(['conversacion' => 'nullable|integer|min:1']);
        return response()->view('chat.index', [
            'conversacion' => $datos['conversacion'] ?? null,
            'extensiones' => ChatAdjunto::EXTENSIONES,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function respuesta($datos)
    {
        return response()->json($datos)->header('Cache-Control', 'private, no-store');
    }

    private function busqueda(Request $request): string
    {
        $datos = $request->validate(['q' => 'nullable|string|max:100']);
        return trim($datos['q'] ?? '');
    }

    private function coincide(string $texto, string $busqueda): bool
    {
        $acentos = ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u'];
        return Str::contains(strtr(Str::lower($texto), $acentos), strtr(Str::lower($busqueda), $acentos));
    }

    public function conversaciones(Request $request)
    {
        $contexto = $this->chat->contexto();
        $busqueda = $this->busqueda($request);
        $consulta = $this->chat->conversaciones($contexto)
            ->with(['participanteA.membership.user', 'participanteA.role', 'participanteB.membership.user',
                'participanteB.role', 'ultimoMensaje'])
            ->withCount(['mensajes as pendientes' => function ($mensajes) use ($contexto) {
                $mensajes->where('remitente', '!=', $contexto['role_period_id'])->whereNull('leido_at');
            }]);
        if ($busqueda !== '') {
            $consulta->withExists(['mensajes as coincide' => function ($mensajes) use ($busqueda) {
                $mensajes->where('contenido', 'like', '%'.addcslashes($busqueda, '\\%_').'%');
            }]);
        }
        $conversaciones = [];
        foreach ($consulta->latest('updated_at')->orderByDesc('id')->get() as $conversacion) {
            if (!$this->chat->visible($conversacion, auth()->user(), $contexto)) {
                continue;
            }
            $persona = $this->chat->persona($this->chat->contraparte($conversacion, $contexto));
            if ($busqueda !== '' && !$conversacion->coincide
                && !$this->coincide($persona['nombre'], $busqueda)) {
                continue;
            }
            $ultimo = $conversacion->ultimoMensaje;
            $conversaciones[] = [
                'id' => $conversacion->id,
                'persona' => $persona,
                'ultimo' => $ultimo ? mb_substr($ultimo->contenido ?? 'Adjunto', 0, 100) : '',
                'fecha' => $ultimo ? $ultimo->created_at->toIso8601String() : null,
                'pendientes' => $conversacion->pendientes,
            ];
        }
        $respuesta = $this->respuesta($conversaciones);
        $respuesta->setEtag(hash('sha256', $respuesta->getContent()));
        $respuesta->isNotModified($request);
        return $respuesta;
    }

    public function destinatarios(Request $request)
    {
        $contexto = $this->chat->contexto();
        $busqueda = $this->busqueda($request);
        return $this->respuesta($this->chat->destinatarios($contexto)->map(function ($periodo) {
            return $this->chat->persona($periodo);
        })->filter(function ($persona) use ($busqueda) {
            return $busqueda === '' || $this->coincide($persona['nombre'].' '.$persona['rol'], $busqueda);
        })->values());
    }

    public function crear(Request $request)
    {
        $datos = $request->validate(['destinatario' => 'required|integer|min:1']);
        return $this->respuesta(['id' => $this->chat->crear($datos['destinatario'])->id]);
    }

    public function historial(Request $request, int $id)
    {
        $datos = $request->validate(['antes' => 'nullable|integer|min:1|prohibits:despues', 'despues' => 'nullable|integer|min:0']);
        $contexto = $this->chat->contexto();
        $conversacion = $this->chat->obtener($id, $contexto);
        $consulta = $conversacion->mensajes()->with('adjuntos');
        $incremental = isset($datos['despues']);
        if ($incremental) {
            $consulta->where('id', '>', $datos['despues'])->orderBy('id');
        } else {
            if (isset($datos['antes'])) {
                $consulta->where('id', '<', $datos['antes']);
            }
            $consulta->orderByDesc('id');
        }
        $mensajes = $consulta->limit(31)->get();
        return $this->respuesta([
            'persona' => $this->chat->persona($this->chat->contraparte($conversacion, $contexto)),
            'mas' => $mensajes->count() > 30,
            'mensajes' => $mensajes->take(30)->sortBy('id')->values()->map(function ($mensaje) use ($contexto, $id) {
                return [
                    'id' => $mensaje->id, 'contenido' => $mensaje->contenido,
                    'propio' => $mensaje->remitente === $contexto['role_period_id'],
                    'fecha' => $mensaje->created_at->toIso8601String(), 'leido' => $mensaje->leido_at !== null,
                    'adjuntos' => $mensaje->adjuntos->map(function ($adjunto) use ($id) {
                        return ['nombre' => $adjunto->file_name, 'imagen' => $adjunto->esImagen(),
                            'url' => route('chat.adjunto', [$id, $adjunto->id])];
                    }),
                ];
            }),
            'leido_hasta' => $conversacion->mensajes()->where('remitente', $contexto['role_period_id'])->whereNotNull('leido_at')->max('id'),
        ]);
    }

    public function enviar(Request $request, int $id, AdjuntosInstitucionalesService $archivos, NotificacionesInstitucionalesService $notificaciones)
    {
        if (is_string($request->input('contenido'))) {
            $request->merge(['contenido' => str_replace(["\r\n", "\r"], "\n", $request->input('contenido'))]);
        }
        $datos = $request->validate([
            'contenido' => 'nullable|string|max:5000|required_without:adjuntos',
            'envio_id' => 'required|uuid',
            'adjuntos' => 'nullable|array|max:5|required_without:contenido',
            'adjuntos.*' => [
                'bail', 'required', 'file', 'max:10240', 'mimes:'.implode(',', ChatAdjunto::EXTENSIONES),
                function ($atributo, $archivo, $fallar) {
                    $nombre = $archivo->getClientOriginalName();
                    if (mb_strlen($nombre) > 255 || preg_match('/[\x00-\x1f\x7f]/', $nombre)
                        || !in_array(strtolower($archivo->getClientOriginalExtension()), ChatAdjunto::EXTENSIONES, true)) {
                        $fallar('El nombre o la extensión del adjunto no son válidos.');
                    }
                },
            ],
        ]);
        $contexto = $this->chat->contexto();
        $conversacion = $this->chat->obtener($id, $contexto);
        $remitente = $contexto['role_period_id'];
        $previo = ChatMensaje::where('remitente', $remitente)->where('envio_id', $datos['envio_id'])->first();
        if ($previo) {
            abort_unless($previo->conversacion_id === $id, 409);
            return $this->respuesta(['id' => $previo->id]);
        }
        abort_if(ChatMensaje::where('remitente', $remitente)->where('created_at', '>=', now()->subMinute())->count() >= 20, 429, 'Esperá un momento antes de enviar más mensajes.');
        $contenido = trim($datos['contenido'] ?? '');
        abort_if($contenido === '' && empty($datos['adjuntos']), 422, 'Ingresá un mensaje o un adjunto.');
        $claveAdjuntos = null;
        if (empty($datos['adjuntos'])) {
            abort_if($conversacion->mensajes()->where('remitente', $remitente)->where('contenido', $contenido)
                ->where('created_at', '>=', now()->subSeconds(5))->exists(), 429, 'El mensaje ya fue enviado recientemente.');
        } else {
            $huellas = array_map(function ($archivo) {
                return hash_file('sha256', $archivo->getRealPath());
            }, $datos['adjuntos']);
            sort($huellas);
            $claveAdjuntos = 'chat:'.$id.':'.$remitente.':'.hash('sha256', $contenido.implode('', $huellas));
            abort_if(RateLimiter::tooManyAttempts($claveAdjuntos, 1), 429, 'El mensaje ya fue enviado recientemente.');
        }
        $mensaje = $archivos->transaccion(function ($archivos) use ($datos, $conversacion, $remitente, $contenido, $contexto, $notificaciones) {
            $mensaje = $conversacion->mensajes()->create(['remitente' => $remitente, 'contenido' => ($contenido === '' ? null : $contenido), 'envio_id' => $datos['envio_id']]);
            foreach ($datos['adjuntos'] ?? [] as $archivo) {
                $mensaje->adjuntos()->create([
                    'file_path' => $archivos->guardar($archivo, 'chat'),
                    'file_name' => basename($archivo->getClientOriginalName()),
                    'mime_type' => $archivo->getMimeType(),
                ]);
            }
            $conversacion->touch();
            $notificaciones->chatEnviado($conversacion, $mensaje, $this->chat->contraparte($conversacion, $contexto)->membership->user);
            return $mensaje;
        });
        if ($claveAdjuntos) {
            RateLimiter::hit($claveAdjuntos, 5);
        }
        return $this->respuesta(['id' => $mensaje->id]);
    }

    public function lectura(Request $request, int $id, NotificacionesInstitucionalesService $notificaciones)
    {
        $datos = $request->validate(['hasta' => 'required|integer|min:1']);
        $contexto = $this->chat->contexto();
        $conversacion = $this->chat->obtener($id, $contexto);
        $hasta = $conversacion->mensajes()->findOrFail($datos['hasta'])->id;
        $conversacion->mensajes()->where('remitente', '!=', $contexto['role_period_id'])
            ->where('id', '<=', $hasta)->whereNull('leido_at')->update(['leido_at' => now()]);
        $notificaciones->marcarChatLeido(auth()->user(), $id, $hasta);
        return $this->respuesta(['ok' => true]);
    }

    public function adjunto(Request $request, int $id, int $adjunto)
    {
        $conversacion = $this->chat->obtener($id, $this->chat->contexto());
        $archivo = ChatAdjunto::whereIn('mensaje_id', $conversacion->mensajes()->select('id'))->findOrFail($adjunto);
        $ruta = $archivo->file_path;
        $disco = Storage::disk('local');
        abort_unless(strpos($ruta, 'private/ave012/chat/') === 0 && strpos($ruta, '..') === false
            && strpos($ruta, '\\') === false && $disco->exists($ruta), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('imagen') && $archivo->esImagen() && $disco->mimeType($ruta) === $archivo->mime_type) {
            return $disco->response($ruta, basename($archivo->file_name), $headers + ['Content-Type' => $archivo->mime_type]);
        }
        return $disco->download($ruta, basename($archivo->file_name), $headers);
    }
}
