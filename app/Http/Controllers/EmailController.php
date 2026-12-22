<?php

namespace App\Http\Controllers;

use App\Models\Emails;
use App\Models\EmailsAttachments;
use App\Models\EmailsRecipient;
use App\Notifications\AnnouncementNotification;
use App\Services\AccesoInstitucionalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    private function recibidos()
    {
        $institucion = $this->institucionActiva()->id;
        return EmailsRecipient::where('recipient_id', auth()->id())->whereNull('deleted_at')
            ->whereHas('email', function ($consulta) use ($institucion) { $consulta->where('school_id', $institucion); });
    }

    private function enviados()
    {
        return Emails::where('school_id', $this->institucionActiva()->id)->where('sender_id', auth()->id());
    }

    private function noLeidos()
    {
        return $this->recibidos()->where('is_read', false)->count();
    }

    public function index(Request $request)
    {
        $messages = $this->recibidos()->with('email.sender', 'email.attachments')
            ->when($request->filled('q'), function ($consulta) use ($request) {
                $consulta->whereHas('email', function ($correo) use ($request) {
                    $correo->where(function ($busqueda) use ($request) {
                        $busqueda->where('subject', 'like', '%'.$request->q.'%')
                            ->orWhereHas('sender', function ($autor) use ($request) { $autor->where('name', 'like', '%'.$request->q.'%'); });
                    });
                });
            })->latest()->paginate(10);
        $count_no_read = $this->noLeidos();
        return view('messages.index', compact('messages', 'count_no_read'));
    }

    public function create()
    {
        $users = app(AccesoInstitucionalService::class)->destinatarios()->sortBy('last_name');
        $count_no_read = $this->noLeidos();
        return view('messages.create', compact('users', 'count_no_read'));
    }

    private function getRecipients($to)
    {
        $usuarios = app(AccesoInstitucionalService::class)->destinatarios();
        if ($to === '0') { return $usuarios; }
        if (is_string($to) && strpos($to, 'role:') === 0) {
            $rol = substr($to, 5);
            if ($rol === 'Profesor') { $rol = 'Docente'; }
            if (!in_array($rol, ['Colegio', 'Docente', 'Alumno', 'Padre'], true)) {
                throw ValidationException::withMessages(['to' => 'El perfil destinatario no es válido.']);
            }
            return $usuarios->filter(function ($usuario) use ($rol) { return $usuario->roles->contains('name', $rol); });
        }
        $usuario = $usuarios->firstWhere('id', (int) $to);
        if (!$usuario) { throw ValidationException::withMessages(['to' => 'El destinatario no está autorizado en la institución activa.']); }
        return collect([$usuario]);
    }

    private function adjuntar(Request $request, Emails $mensaje, $archivos): void
    {
        foreach ($request->file('attachments', []) as $archivo) {
            EmailsAttachments::create(['email_id' => $mensaje->id,
                'file_path' => $archivos->guardar($archivo, 'mensajes'),
                'file_name' => $archivo->getClientOriginalName(), 'mime_type' => $archivo->getMimeType()]);
        }
    }

    public function send(Request $request)
    {
        $datos = $request->validate(['to' => ['required', 'string', 'regex:/^(0|[1-9][0-9]*|role:(Colegio|Docente|Profesor|Alumno|Padre))$/'],
            'subject' => 'required|string|max:1000', 'message' => 'required|string',
            'attachments' => 'sometimes|array', 'attachments.*' => 'file|max:2048|mimes:jpg,jpeg,png,pdf,doc,docx']);
        app(\App\Services\AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($request, $datos) {
            $destinatarios = $this->getRecipients($datos['to']);
            if ($destinatarios->isEmpty()) { throw ValidationException::withMessages(['to' => 'No hay destinatarios autorizados.']); }
            $mensaje = Emails::create(['school_id' => $this->institucionActiva()->id, 'sender_id' => auth()->id(),
                'subject' => $datos['subject'], 'body' => $datos['message'], 'has_attachments' => $request->hasFile('attachments')]);
            $this->adjuntar($request, $mensaje, $archivos);
            foreach ($destinatarios as $usuario) {
                EmailsRecipient::create(['email_id' => $mensaje->id, 'recipient_id' => $usuario->id, 'is_read' => false]);
            }
            Notification::send($destinatarios, new AnnouncementNotification($mensaje));
        });
        return response()->json(['success' => true]);
    }

    public function show(int $message_id)
    {
        $data_message = $this->recibidos()->with('email.sender', 'email.attachments')->where('email_id', $message_id)->firstOrFail();
        if (!$data_message->is_read) { $data_message->update(['is_read' => true, 'read_at' => now()]); }
        $count_no_read = $this->noLeidos();
        return view('messages.detail_message', compact('data_message', 'count_no_read'));
    }

    public function show_sent(int $message_id)
    {
        $data_message = $this->enviados()->with('attachments')->findOrFail($message_id);
        $count_no_read = $this->noLeidos();
        return view('messages.detail_message_send', compact('data_message', 'count_no_read'));
    }

    public function reply(Request $request, $id)
    {
        $datos = $request->validate(['body' => 'required|string', 'attachments' => 'sometimes|array',
            'attachments.*' => 'file|max:2048|mimes:jpg,jpeg,png,pdf,doc,docx']);
        app(\App\Services\AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($id, $request, $datos) {
            $original = $this->recibidos()->where('email_id', $id)->firstOrFail()->email;
            $destinatarios = $this->getRecipients((string) $original->sender_id);
            $mensaje = Emails::create(['school_id' => $this->institucionActiva()->id, 'sender_id' => auth()->id(),
                'subject' => 'Re: '.$original->subject, 'body' => $datos['body'], 'has_attachments' => $request->hasFile('attachments')]);
            $this->adjuntar($request, $mensaje, $archivos);
            foreach ($destinatarios as $usuario) {
                EmailsRecipient::create(['email_id' => $mensaje->id, 'recipient_id' => $usuario->id, 'is_read' => false]);
            }
            Notification::send($destinatarios, new AnnouncementNotification($mensaje));
        });
        return redirect()->route('mensajes.show', $id)->with('status', 'Respuesta enviada.');
    }

    public function sent(Request $request)
    {
        $messages = $this->enviados()->with('recipients.recipient', 'attachments')
            ->when($request->filled('q'), function ($consulta) use ($request) { $consulta->where('subject', 'like', '%'.$request->q.'%'); })
            ->latest()->paginate(10);
        $count_no_read = $this->noLeidos();
        return view('messages.sent', compact('messages', 'count_no_read'));
    }

    public function destroy(int $id)
    {
        $this->recibidos()->where('email_id', $id)->firstOrFail()->update(['deleted_at' => now()]);
        return response()->json(['success' => true]);
    }
}
