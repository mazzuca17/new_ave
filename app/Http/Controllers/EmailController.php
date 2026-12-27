<?php

namespace App\Http\Controllers;

use App\Models\Emails;
use App\Models\EmailsAttachments;
use App\Models\EmailsRecipient;
use App\Services\AccesoInstitucionalService;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\NotificacionesInstitucionalesService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    protected function institucionActiva()
    {
        $institucion = parent::institucionActiva();
        $rol = app(\App\Services\InstitutionContextService::class)->rolActivo(auth()->user());
        abort_unless(app(AccesoInstitucionalService::class)->puedeUsarMensajeria(auth()->user(), $rol, $institucion->id), 403);
        return $institucion;
    }

    private function recibidos()
    {
        return EmailsRecipient::where('recipient_id', auth()->id())->whereNull('deleted_at')
            ->whereHas('email', function ($consulta) {
                $consulta->where('school_id', $this->institucionActiva()->id)->estadoBorrador(false);
            });
    }

    private function propios()
    {
        return Emails::where('school_id', $this->institucionActiva()->id)->where('sender_id', auth()->id());
    }

    private function enviados()
    {
        return $this->propios()->estadoBorrador(false);
    }

    private function noLeidos()
    {
        return $this->recibidos()->where('is_read', false)->count();
    }

    private function buscar($consulta, Request $request, bool $propios = false)
    {
        $consulta->when($request->filled('q'), function ($consulta) use ($request, $propios) {
            $texto = '%'.$request->q.'%';
            $consulta->where(function ($busqueda) use ($texto, $propios) {
                $busqueda->where('subject', 'like', $texto)->orWhere('body', 'like', $texto)
                    ->orWhereHas('sender', function ($autor) use ($texto) {
                        $autor->where('name', 'like', $texto)->orWhere('last_name', 'like', $texto);
                    });
                if ($propios) {
                    $busqueda->orWhereHas('recipients.recipient', function ($destino) use ($texto) {
                        $destino->where('name', 'like', $texto)->orWhere('last_name', 'like', $texto);
                    });
                }
            });
        })->when($request->boolean('attachments'), function ($consulta) {
            $consulta->whereHas('attachments');
        });
    }

    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:255', 'read' => 'nullable|in:0,1']);
        $messages = $this->recibidos()->with('email.sender', 'email.attachments')
            ->whereHas('email', function ($consulta) use ($request) { $this->buscar($consulta, $request); })
            ->when($request->filled('read'), function ($consulta) use ($request) {
                $consulta->where('is_read', $request->boolean('read'));
            })->latest()->orderByDesc('id')->paginate(10)->withQueryString();
        $count_no_read = $this->noLeidos();
        return view('messages.index', compact('messages', 'count_no_read'));
    }

    public function create()
    {
        return $this->redactar();
    }

    private function redactar(?Emails $borrador = null, ?Emails $original = null)
    {
        $users = app(AccesoInstitucionalService::class)->destinatarios()->sortBy('last_name');
        $count_no_read = $this->noLeidos();
        return view('messages.create', compact('users', 'count_no_read', 'borrador', 'original'));
    }

    public function edit(int $id)
    {
        return $this->redactar($this->propios()->estadoBorrador(true)->with('recipients', 'attachments')->findOrFail($id));
    }

    public function discardDraft(int $id)
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
            $borrador = $this->propios()->estadoBorrador(true)->lockForUpdate()->findOrFail($id);
            $rutas = $borrador->attachments()->pluck('file_path');
            $borrador->delete();
            app(AdjuntosInstitucionalesService::class)->eliminarMensajesAlConfirmar($rutas);
        });
        return redirect()->route('mensajes.drafts')->with('status', 'Borrador eliminado.');
    }

    public function forward(int $id)
    {
        $original = $this->enviados()->find($id) ?? $this->recibidos()->where('email_id', $id)->firstOrFail()->email;
        return $this->redactar(null, $original);
    }

    private function getRecipients(array $seleccion)
    {
        $usuarios = app(AccesoInstitucionalService::class)->destinatarios();
        $destinatarios = collect();
        foreach ($seleccion as $to) {
            if ($to === '0') {
                $destinatarios = $destinatarios->merge($usuarios);
            } elseif (strpos($to, 'role:') === 0) {
                $rol = substr($to, 5);
                $rol = $rol === 'Profesor' ? 'Docente' : $rol;
                $destinatarios = $destinatarios->merge($usuarios->filter(function ($usuario) use ($rol) {
                    return $usuario->roles->contains('name', $rol);
                }));
            } else {
                $usuario = $usuarios->firstWhere('id', (int) $to);
                if (!$usuario) {
                    throw ValidationException::withMessages(['to' => 'El destinatario no está autorizado en la institución activa.']);
                }
                $destinatarios->push($usuario);
            }
        }
        return $destinatarios->unique('id')->values();
    }

    private function adjuntar(Request $request, Emails $mensaje, AdjuntosInstitucionalesService $archivos): void
    {
        foreach ($request->file('attachments', []) as $archivo) {
            EmailsAttachments::create(['email_id' => $mensaje->id,
                'file_path' => $archivos->guardar($archivo, 'mensajes'),
                'file_name' => $archivo->getClientOriginalName(), 'mime_type' => $archivo->getMimeType()]);
        }
    }

    public function send(Request $request)
    {
        return $this->guardar($request, false);
    }

    public function saveDraft(Request $request)
    {
        return $this->guardar($request, true);
    }

    private function guardar(Request $request, bool $borrador)
    {
        $esquemaBorradores = \Illuminate\Support\Facades\Schema::hasColumn('emails', 'is_draft');
        abort_if(($borrador || $request->filled('draft_id')) && !$esquemaBorradores, 503, 'Los borradores requieren la migración de mensajería.');
        $seleccion = $request->input('to');
        if (is_string($seleccion) || is_int($seleccion)) {
            $seleccion = [$seleccion];
        }
        if (is_array($seleccion)) {
            $request->merge(['to' => array_map(function ($valor) {
                return is_int($valor) ? (string) $valor : $valor;
            }, $seleccion)]);
        }
        $requerido = $borrador ? 'nullable' : 'required';
        $datos = $request->validate([
            'to' => $requerido.'|array',
            'to.*' => ['required', 'string', 'regex:/^(0|[1-9][0-9]*|role:(Colegio|Docente|Profesor|Alumno|Padre))$/'],
            'subject' => $requerido.'|string|max:255', 'message' => $requerido.'|string|max:16000',
            'draft_id' => 'nullable|integer', 'forward_id' => 'nullable|integer',
            'attachments' => 'sometimes|array|max:10', 'attachments.*' => 'file|max:2048|mimes:jpg,jpeg,png,pdf,doc,docx',
        ]);
        app(AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($request, $datos, $borrador, $esquemaBorradores) {
            $destinatarios = $this->getRecipients($datos['to'] ?? []);
            if (!$borrador && $destinatarios->isEmpty()) {
                throw ValidationException::withMessages(['to' => 'No hay destinatarios autorizados.']);
            }
            $original = null;
            if (isset($datos['forward_id'])) {
                $original = $this->enviados()->find($datos['forward_id'])
                    ?? $this->recibidos()->where('email_id', $datos['forward_id'])->firstOrFail()->email;
            }
            $mensaje = isset($datos['draft_id'])
                ? $this->propios()->estadoBorrador(true)->lockForUpdate()->findOrFail($datos['draft_id'])
                : new Emails(['school_id' => $this->institucionActiva()->id, 'sender_id' => auth()->id()]);
            $mensaje->fill(['subject' => $datos['subject'] ?? '', 'body' => $datos['message'] ?? '']);
            if ($esquemaBorradores) { $mensaje->is_draft = $borrador; }
            $mensaje->save();
            $this->adjuntar($request, $mensaje, $archivos);
            if ($original) {
                foreach ($original->attachments as $adjunto) {
                    $mensaje->attachments()->create([
                        'file_path' => $archivos->copiarMensaje($adjunto->file_path),
                        'file_name' => $adjunto->file_name, 'mime_type' => $adjunto->mime_type,
                    ]);
                }
            }
            $mensaje->update(['has_attachments' => $mensaje->attachments()->exists()]);
            $mensaje->recipients()->delete();
            foreach ($destinatarios as $usuario) {
                $mensaje->recipients()->create(['recipient_id' => $usuario->id, 'is_read' => false]);
            }
            if (!$borrador) {
                app(NotificacionesInstitucionalesService::class)->mensajeEnviado($mensaje, $destinatarios);
            }
        });
        return $request->expectsJson() ? response()->json(['success' => true])
            : redirect()->route($borrador ? 'mensajes.drafts' : 'mensajes.enviados')->with('status', $borrador ? 'Borrador guardado.' : 'Mensaje enviado.');
    }

    public function show(int $message_id)
    {
        $data_message = $this->recibidos()->with('email.sender', 'email.attachments')->where('email_id', $message_id)->firstOrFail();
        if (!$data_message->is_read) { $data_message->update(['is_read' => true, 'read_at' => now()]); }
        app(NotificacionesInstitucionalesService::class)->marcarMensajeLeido(auth()->user(), $message_id);
        $count_no_read = $this->noLeidos();
        return view('messages.detail_message', compact('data_message', 'count_no_read'));
    }

    public function show_sent(int $message_id)
    {
        $data_message = $this->enviados()->with('sender', 'recipients.recipient', 'attachments')->findOrFail($message_id);
        $count_no_read = $this->noLeidos();
        return view('messages.detail_message_send', compact('data_message', 'count_no_read'));
    }

    public function reply(Request $request, $id)
    {
        $original = $this->recibidos()->where('email_id', $id)->firstOrFail()->email;
        $request->merge(['to' => [(string) $original->sender_id], 'subject' => mb_substr('Re: '.$original->subject, 0, 255),
            'message' => $request->input('body'), 'draft_id' => null, 'forward_id' => null]);
        return $this->guardar($request, false);
    }

    public function sent(Request $request)
    {
        return $this->bandejaPropia($request, false);
    }

    public function drafts(Request $request)
    {
        return $this->bandejaPropia($request, true);
    }

    private function bandejaPropia(Request $request, bool $borradores)
    {
        $request->validate(['q' => 'nullable|string|max:255']);
        $consulta = $this->propios()->estadoBorrador($borradores)->with('recipients.recipient', 'attachments');
        $this->buscar($consulta, $request, true);
        $messages = $consulta->latest('updated_at')->orderByDesc('id')->paginate(10)->withQueryString();
        $count_no_read = $this->noLeidos();
        return view('messages.sent', compact('messages', 'count_no_read', 'borradores'));
    }

    public function read(Request $request, int $id)
    {
        $request->validate(['is_read' => 'required|boolean']);
        $leido = $request->boolean('is_read');
        $this->recibidos()->where('email_id', $id)->firstOrFail()->update(['is_read' => $leido, 'read_at' => $leido ? now() : null]);
        if ($leido) {
            app(NotificacionesInstitucionalesService::class)->marcarMensajeLeido(auth()->user(), $id);
        }
        return redirect()->route('mensajes.index');
    }

    public function destroy(int $id)
    {
        $this->recibidos()->where('email_id', $id)->firstOrFail()->update(['deleted_at' => now()]);
        return request()->expectsJson() ? response()->json(['success' => true]) : redirect()->route('mensajes.index');
    }
}
