<?php

namespace App\Http\Controllers;

use App\Models\Forum;
use App\Models\ForumComment;
use App\Models\ForumMessage;
use App\Models\ForumMessageAttachment;
use App\Models\Materias;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Notifications\ForumMessageNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ForumController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $subjectIds = $this->getUserSubjectIds($user);

        $materias = Materias::query()
            ->where('school_id', $this->institucionActiva()->id)
            ->whereIn('id', $subjectIds)
            ->with(['cursos', 'forums' => function ($query) {
                $query->where('school_id', $this->institucionActiva()->id)->withCount('messages')->orderByDesc('updated_at');
            }])
            ->orderBy('nombre')
            ->get();

        return view('forums.index', compact('materias'));
    }

    public function create()
    {
        abort_unless(app(InstitutionContextService::class)->rolActivo(Auth::user()) === 'Docente', 403);

        $materias = Materias::query()
            ->where('school_id', $this->institucionActiva()->id)
            ->whereIn('id', $this->getUserSubjectIds(Auth::user()))
            ->orderBy('nombre')
            ->get();

        return view('forums.form', [
            'forum' => new Forum(),
            'materias' => $materias,
            'isEdit' => false,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(app(InstitutionContextService::class)->rolActivo(Auth::user()) === 'Docente', 403);

        $validated = $request->validate([
            'materia_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($this->getUserSubjectIds(Auth::user())->all())],
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
        ]);

        Forum::create([
            'school_id' => $this->institucionActiva()->id,
            'materia_id' => $validated['materia_id'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
            'is_active' => true,
        ]);

        return redirect()->route('forums.index')->with('success', 'Foro creado correctamente.');
    }

    public function show($id)
    {
        $forum = Forum::with(['materia.cursos', 'messages.user', 'messages.attachments', 'messages.comments.user'])
            ->where('school_id', $this->institucionActiva()->id)->findOrFail($id);

        $this->authorizeForumAccess($forum);

        return view('forums.show', compact('forum'));
    }

    public function edit($id)
    {
        $this->authorizeManagement();
        $forum = $this->foros()->findOrFail($id);
        $this->authorizeForumAccess($forum);

        $materias = Materias::query()
            ->where('school_id', $this->institucionActiva()->id)
            ->whereIn('id', $this->getUserSubjectIds(Auth::user()))
            ->orderBy('nombre')
            ->get();

        return view('forums.form', [
            'forum' => $forum,
            'materias' => $materias,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeManagement();
        $forum = $this->foros()->findOrFail($id);
        $this->authorizeForumAccess($forum);

        $validated = $request->validate([
            'materia_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($this->getUserSubjectIds(Auth::user())->all())],
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
        ]);

        $forum->update([
            'materia_id' => $validated['materia_id'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'updated_by' => Auth::id(),
        ]);

        return redirect()->route('forums.show', $forum->id)->with('success', 'Foro actualizado correctamente.');
    }

    public function toggleStatus($id)
    {
        $this->authorizeManagement();
        $forum = $this->foros()->findOrFail($id);
        $this->authorizeForumAccess($forum);

        $forum->is_active = !$forum->is_active;
        $forum->disabled_at = $forum->is_active ? null : now();
        $forum->updated_by = Auth::id();
        $forum->save();

        return redirect()->route('forums.show', $forum->id)->with('success', 'Estado del foro actualizado.');
    }

    public function storeMessage(Request $request, $forumId)
    {
        $forum = $this->foros()->findOrFail($forumId);
        $this->authorizeForumAccess($forum);

        if (!$forum->is_active) {
            return back()->with('error', 'No se pueden publicar mensajes en foros inactivos.');
        }

        $validated = $request->validate([
            'body' => 'required|string|max:5000',
            'attachments.*' => 'file|max:5120|mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx,zip',
        ]);

        app(\App\Services\AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($validated, $request, $forum) {
            $message = ForumMessage::create([
                'forum_id' => $forum->id,
                'user_id' => Auth::id(),
                'body' => $validated['body'],
            ]);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $archivos->guardar($file, 'foros');
                    ForumMessageAttachment::create([
                        'forum_message_id' => $message->id,
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }
            }

            $recipients = $this->getForumUsers($forum)->where('id', '!=', Auth::id());
            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new ForumMessageNotification($forum, $message));
            }
        });

        return redirect()->route('forums.show', $forum->id)->with('success', 'Mensaje publicado correctamente.');
    }

    public function storeComment(Request $request, $forumId, $messageId)
    {
        $forum = $this->foros()->findOrFail($forumId);
        $this->authorizeForumAccess($forum);

        if (!$forum->is_active) {
            return back()->with('error', 'No se pueden comentar foros inactivos.');
        }

        $request->validate([
            'body' => 'required|string|max:1500',
        ]);

        $message = ForumMessage::where('forum_id', $forum->id)->findOrFail($messageId);

        ForumComment::create([
            'forum_message_id' => $message->id,
            'user_id' => Auth::id(),
            'body' => $request->input('body'),
        ]);

        return redirect()->route('forums.show', $forum->id)->with('success', 'Comentario agregado correctamente.');
    }

    private function authorizeManagement()
    {
        if (!in_array(app(InstitutionContextService::class)->rolActivo(Auth::user()), ['Colegio', 'Docente'], true)) {
            abort(403);
        }
    }

    private function authorizeForumAccess(Forum $forum)
    {
        $user = Auth::user();
        if ((int) $forum->school_id !== (int) $this->institucionActiva()->id) {
            abort(403);
        }

        abort_unless($forum->materia && (int) $forum->materia->school_id === (int) $forum->school_id, 403);
        $subjectIds = $this->getUserSubjectIds($user);
        if (!$subjectIds->contains((int) $forum->materia_id)) {
            abort(403);
        }
    }

    private function foros()
    {
        return Forum::where('school_id', $this->institucionActiva()->id);
    }

    private function getUserSubjectIds(User $user)
    {
        return app(\App\Services\AccesoInstitucionalService::class)->materias($user);
    }

    private function getForumUsers(Forum $forum)
    {
        $acceso = app(\App\Services\AccesoInstitucionalService::class);
        return $acceso->usuarios()->filter(function ($usuario) use ($acceso, $forum) {
            return $usuario->roles->contains(function ($rol) use ($usuario, $acceso, $forum) {
                return $acceso->materias($usuario, $rol->name)->contains((int) $forum->materia_id);
            });
        });
    }
}
