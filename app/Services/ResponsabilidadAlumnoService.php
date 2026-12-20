<?php

namespace App\Services;

use App\Models\Parentesco;
use App\Models\ResponsabilidadAlumno;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\Students;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResponsabilidadAlumnoService
{
    public const PERMISO = 'gestionar responsabilidades de alumnos';
    public const PARENTESCOS = ['padre', 'madre', 'tutor', 'abuelo', 'abuela', 'hermano', 'hermana', 'otro', 'sin_parentesco'];
    public const MENSAJE = 'La solicitud quedó registrada. Si corresponde, la cuenta destinataria podrá revisarla.';

    public function contexto(Request $request): void
    {
        app(InstitutionContextService::class)->validarSolicitud($request->user(),
            $request->input('context_school_id', $request->header('X-Context-School')),
            $request->input('context_role_id', $request->header('X-Context-Role')),
            $request->input('context_token') ?: $request->header('X-Context-Token'), true);
    }

    public function solicitar(Request $request): ResponsabilidadAlumno
    {
        $this->contexto($request);
        $datos = $request->validate([
            'student_id' => 'required|integer', 'email' => 'required|email|max:255',
            'parentesco_declarado' => 'required|in:'.implode(',', self::PARENTESCOS),
            'user_id' => 'prohibited', 'destinatario_id' => 'prohibited', 'school_id' => 'prohibited',
            'school_user_id' => 'prohibited', 'parentesco_id' => 'prohibited',
        ]);
        return DB::transaction(function () use ($request, $datos) {
            $ctx = app(InvitacionInstitucionalService::class)->autorizarAdministrador($request, self::PERMISO);
            $alumno = Students::where('school_id', $ctx['school_id'])->lockForUpdate()->findOrFail($datos['student_id']);
            $email = mb_strtolower(trim($datos['email']));
            $hash = hash('sha256', $email);
            $clave = hash('sha256', $alumno->id.'|'.$hash);
            $anterior = ResponsabilidadAlumno::where('clave_pendiente', $clave)->lockForUpdate()->first();
            if ($anterior && ($anterior->destinatario_id || $anterior->expires_at->gt(now()))) { return $anterior; }
            if ($anterior) { $anterior->update(['clave_pendiente' => null, 'estado' => 'vencida']); }
            $destinatario = User::where('email', $email)->first();
            $previa = $destinatario ? ResponsabilidadAlumno::where('student_id', $alumno->id)->where('destinatario_id', $destinatario->id)->first() : null;
            if ($previa) { return $previa; }
            $solicitud = ResponsabilidadAlumno::create([
                'id' => (string) Str::uuid(), 'school_id' => $ctx['school_id'], 'student_id' => $alumno->id,
                'destinatario_id' => optional($destinatario)->id, 'solicitada_por' => $request->user()->id,
                'rol_solicitante_id' => $ctx['role_id'], 'parentesco_declarado' => $datos['parentesco_declarado'],
                'email_hash' => $hash, 'clave_pendiente' => $clave, 'estado' => 'pendiente',
                'expires_at' => now()->addHours(config('responsabilidades.vigencia_solicitud_horas')),
            ]);
            $this->auditar($solicitud, $request->user()->id, 'solicitar', 'Solicitud institucional', (string) Str::uuid(), $clave);
            return $solicitud;
        }, 3);
    }

    private function bloquear(string $id, bool $retiro = false): ResponsabilidadAlumno
    {
        $referencia = ResponsabilidadAlumno::findOrFail($id);
        $escuela = Schools::whereKey($referencia->school_id)->lockForUpdate()->firstOrFail();
        abort_unless($retiro || $escuela->estaOperativa(), 403);
        $alumno = Students::findOrFail($referencia->student_id);
        User::whereIn('id', array_filter([$referencia->destinatario_id, $alumno->user_id, $referencia->aprobada_por]))
            ->orderBy('id')->lockForUpdate()->get();
        return ResponsabilidadAlumno::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function administrar(Request $request, string $id): ResponsabilidadAlumno
    {
        $this->contexto($request);
        $datos = $request->validate([
            'operacion' => 'required|in:aprobar,suspender,revocar,revision,renovar',
            'motivo' => 'required|string|max:255', 'operacion_id' => 'required|uuid',
            'version' => 'required|uuid', 'tipo_verificacion' => 'required_if:operacion,aprobar|nullable|string|max:255',
            'referencia_interna' => 'required_if:operacion,aprobar|nullable|string|max:255',
            'nuevo_parentesco' => 'nullable|in:'.implode(',', self::PARENTESCOS),
        ]);
        abort_unless(trim($datos['motivo']) !== '', 422, 'Indicá un motivo.');
        abort_if(!empty($datos['nuevo_parentesco']) && $datos['operacion'] !== 'renovar', 422,
            'Cambiar el parentesco declarado requiere una nueva verificación y aceptación.');
        return DB::transaction(function () use ($request, $id, $datos) {
            $ctx = app(InvitacionInstitucionalService::class)->autorizarAdministrador($request, self::PERMISO);
            ResponsabilidadAlumno::where('school_id', $ctx['school_id'])->findOrFail($id);
            $r = $this->bloquear($id);
            abort_if((int) $r->destinatario_id === (int) $request->user()->id || $r->alumno->user_id === $request->user()->id,
                403, 'No podés aprobar o administrar tu propia autorización.');
            $huella = hash('sha256', json_encode([$id, $request->user()->id, $datos]));
            $anterior = DB::table('operaciones_responsabilidades')->where('id', $datos['operacion_id'])->first();
            if ($anterior) {
                abort_unless(hash_equals($anterior->huella, $huella), 409);
                return $r;
            }
            abort_unless($this->version($r) === $datos['version'], 409, 'La responsabilidad cambió; actualizá la pantalla.');
            switch ($datos['operacion']) {
                case 'aprobar':
                    abort_unless($r->estado === 'pendiente' && $r->expires_at->gt(now()), 409, 'La solicitud no está pendiente o venció.');
                    abort_unless(trim($datos['tipo_verificacion']) !== '' && trim($datos['referencia_interna']) !== '', 422);
                    abort_if($r->destinatario_id === $r->alumno->user_id, 409, 'No se permiten autorrelaciones.');
                    $r->fill([
                        'estado' => 'aprobada', 'aprobada_por' => $request->user()->id, 'rol_aprobador_id' => $ctx['role_id'],
                        'aprobada_at' => now(), 'tipo_verificacion' => $datos['tipo_verificacion'], 'referencia_interna' => $datos['referencia_interna'],
                    ])->save();
                    foreach (array_filter([$r->destinatario, $r->alumno->user]) as $participante) {
                        $participante->notify(new \App\Notifications\ResponsabilidadAlumnoNotification($r));
                    }
                    break;
                case 'renovar':
                    abort_unless(in_array($r->estado, ['suspendida', 'revocada', 'revision'], true)
                        || ($r->estado === 'aceptada' && !$this->efectiva($r)) || (!$r->aceptada_at && $r->expires_at->lte(now())), 409);
                    $this->cerrar($r, $request->user()->id, $datos['motivo']);
                    $r->fill([
                        'estado' => 'pendiente', 'aprobada_por' => null, 'rol_aprobador_id' => null, 'aprobada_at' => null,
                        'tipo_verificacion' => null, 'referencia_interna' => null, 'aceptada_at' => null,
                        'parentesco_declarado' => $datos['nuevo_parentesco'] ?? $r->parentesco_declarado,
                        'consentimiento_at' => null, 'consentimiento_retirado_at' => null,
                        'token_hash' => null, 'expires_at' => now()->addHours(config('responsabilidades.vigencia_solicitud_horas')),
                    ])->save();
                    break;
                default:
                    abort_if($r->estado === 'revocada', 409, 'La responsabilidad ya fue revocada.');
                    $this->cerrar($r, $request->user()->id, $datos['motivo']);
                    $r->update(['estado' => ['suspender' => 'suspendida', 'revocar' => 'revocada', 'revision' => 'revision'][$datos['operacion']], 'token_hash' => null]);
            }
            $this->auditar($r, $request->user()->id, $datos['operacion'], $datos['motivo'], $datos['operacion_id'], $huella);
            $this->depurarRol($r, $request->user()->id);
            return $r;
        }, 3);
    }

    public function version(ResponsabilidadAlumno $r): string
    {
        return DB::table('operaciones_responsabilidades')->where('responsabilidad_id', $r->id)->orderByDesc('secuencia')->value('id');
    }

    private function titular(ResponsabilidadAlumno $r, User $usuario, string $accion): void
    {
        abort_unless($usuario->hasVerifiedEmail(), 403, 'Debés verificar tu correo.');
        if ($accion === 'aceptar') {
            abort_unless($r->destinatario_id === $usuario->id, 404);
            abort_unless(hash_equals($r->email_hash, hash('sha256', mb_strtolower(trim($usuario->email)))), 409, 'Se requiere una solicitud nueva.');
            $nacimiento = $usuario->fecha_nacimiento ? Carbon::parse($usuario->fecha_nacimiento) : null;
            abort_unless($nacimiento && !$nacimiento->isFuture() && $nacimiento->age >= config('responsabilidades.umbral_adulto'),
                409, 'El responsable debe tener edad adulta conocida.');
            abort_unless($r->estado === 'aprobada' && $r->expires_at->gt(now()), 409, 'La solicitud no está aprobada o venció.');
            app(InvitacionInstitucionalService::class)->autorizarSolicitante($r->aprobada_por, $r->school_id, $r->rol_aprobador_id, self::PERMISO);
        } else {
            abort_unless($r->alumno->user_id === $usuario->id, 404);
            abort_unless($this->edad($r) === 'adulto', 409, 'El consentimiento requiere edad adulta conocida.');
            abort_unless(in_array($r->estado, ['aprobada', 'aceptada'], true), 409);
        }
    }

    public function preparar(Request $request, string $id, string $accion): string
    {
        $this->contexto($request);
        abort_unless(in_array($accion, ['aceptar', 'consentir', 'retirar'], true), 422);
        return DB::transaction(function () use ($request, $id, $accion) {
            $r = $this->bloquearParticipante($id, $request->user(), $accion === 'retirar');
            $this->titular($r, $request->user()->fresh(), $accion);
            $token = bin2hex(random_bytes(32));
            $r->update([
                'token_hash' => hash('sha256', $token), 'token_usuario_id' => $request->user()->id, 'token_proposito' => $accion,
                'token_expires_at' => now()->addMinutes(config('responsabilidades.token_minutos')),
                'token_version_institucional' => Schools::findOrFail($r->school_id)->version_institucional,
            ]);
            return $token;
        }, 3);
    }

    private function bloquearParticipante(string $id, User $usuario, bool $retiro = false): ResponsabilidadAlumno
    {
        ResponsabilidadAlumno::where(function ($q) use ($usuario) {
            $q->where('destinatario_id', $usuario->id)->orWhereHas('alumno', function ($q) use ($usuario) { $q->where('user_id', $usuario->id); });
        })->findOrFail($id);
        return $this->bloquear($id, $retiro);
    }

    public function responder(Request $request, string $id, string $accion, $token): ResponsabilidadAlumno
    {
        $this->contexto($request);
        abort_unless(in_array($accion, ['aceptar', 'consentir', 'retirar'], true), 422);
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token), 409);
        return DB::transaction(function () use ($request, $id, $accion, $token) {
            $r = $this->bloquearParticipante($id, $request->user(), $accion === 'retirar');
            $this->titular($r, $request->user()->fresh(), $accion);
            abort_unless((int) $r->token_version_institucional === Schools::findOrFail($r->school_id)->version_institucional
                && $r->token_hash && $r->token_usuario_id === $request->user()->id && $r->token_proposito === $accion
                && $r->token_expires_at->gt(now()) && hash_equals($r->token_hash, hash('sha256', $token)), 409, 'La confirmación ya no está vigente.');
            if ($accion === 'aceptar') {
                abort_if($r->destinatario_id === $r->alumno->user_id, 409, 'No se permiten autorrelaciones.');
                $parentesco = Parentesco::firstOrCreate(['padre_id' => $r->destinatario_id, 'hijo_id' => $r->alumno->user_id], ['relation' => $r->parentesco_declarado]);
                $r->fill(['aceptada_at' => now(), 'estado' => 'aceptada', 'parentesco_id' => $parentesco->id]);
            } elseif ($accion === 'consentir') {
                $this->cerrar($r, $request->user()->id, 'Nuevo consentimiento del alumno adulto');
                $r->fill(['consentimiento_at' => now(), 'consentimiento_retirado_at' => null]);
            } else {
                $this->cerrar($r, $request->user()->id, 'Retiro de consentimiento del alumno adulto');
                $r->fill(['consentimiento_retirado_at' => now()]);
            }
            $r->fill(['token_hash' => null, 'token_expires_at' => null, 'token_usuario_id' => null, 'token_proposito' => null])->save();
            if ($accion !== 'retirar') { $this->activar($r, $request->user()->id); }
            $this->auditar($r, $request->user()->id, $accion, 'Decisión explícita del titular', (string) Str::uuid(), hash('sha256', $token));
            if ($r->institucion->estaOperativa()) { $this->depurarRol($r, $request->user()->id); }
            return $r;
        }, 3);
    }

    public function edad(ResponsabilidadAlumno $r): string
    {
        $fecha = $r->alumno->user->fecha_nacimiento;
        if (!$fecha || Carbon::parse($fecha)->isFuture()) { return 'desconocida'; }
        return Carbon::parse($fecha)->age >= config('responsabilidades.umbral_adulto') ? 'adulto' : 'menor';
    }

    private function requisitos(ResponsabilidadAlumno $r): bool
    {
        if ($r->estado !== 'aceptada' || !$r->aprobada_at || !$r->aceptada_at || !$r->destinatario_id
            || !$r->destinatario->hasVerifiedEmail()) { return false; }
        $edad = $this->edad($r);
        if ($edad === 'desconocida' || $r->consentimiento_retirado_at) { return false; }
        if ($edad === 'adulto') {
            if (!$r->alumno->user->hasVerifiedEmail()) { return false; }
            $umbral = Carbon::parse($r->alumno->user->fecha_nacimiento)->addYears(config('responsabilidades.umbral_adulto'))->startOfDay();
            if (!$r->consentimiento_at || $r->consentimiento_at->lt($umbral)) { return false; }
        }
        $alumno = $r->alumno;
        return $alumno->school_id === $r->school_id && $alumno->user_id !== $r->destinatario_id
            && $r->institucion->estaOperativa() && $alumno->membership->status === 'activa' && $alumno->membership->periodoActivo()->exists()
            && $alumno->periodoAbierto()->where('estado', 'activa')->where('inicio', '<=', now())->exists();
    }

    public function efectiva(ResponsabilidadAlumno $r, bool $comprobarRol = true): bool
    {
        if (!$this->requisitos($r) || !$r->school_user_id) { return false; }
        $m = SchoolUser::find($r->school_user_id);
        if (!$m || $m->user_id !== $r->destinatario_id || $m->school_id !== $r->school_id || $m->status !== 'activa' || !$m->periodoActivo()->exists()) { return false; }
        if (!DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->where('inicio', '<=', now())
            ->where('perfil_periodo_id', $r->alumno->periodoAbierto()->value('id'))->whereNull('fin')->exists()) { return false; }
        return !$comprobarRol || $m->rolePeriods()->where('status', 'activa')->with('role')->get()->contains(function ($p) use ($r) {
            return $p->role->name === 'Padre' && $p->role->team_id === $r->school_id && SchoolUserRolePeriod::estaVigenteAhora($p->starts_at, $p->ends_at)
                && DB::table('model_has_roles')->where('team_id', $r->school_id)->where('role_id', $p->role_id)
                    ->where('model_type', User::class)->where('model_id', $r->destinatario_id)->exists();
        });
    }

    private function activar(ResponsabilidadAlumno $r, int $actor): void
    {
        if (!$this->requisitos($r)) { return; }
        $aprobacion = DB::table('operaciones_responsabilidades')->where('responsabilidad_id', $r->id)
            ->where('operacion', 'aprobar')->orderByDesc('secuencia')->first();
        $datos = $aprobacion ? json_decode($aprobacion->datos, true) : [];
        abort_unless(($datos['perfil_periodo_id'] ?? null) === $r->alumno->periodoAbierto()->value('id'), 409,
            'El período del alumno cambió; la institución debe renovar y verificar la responsabilidad.');
        $m = SchoolUser::where('user_id', $r->destinatario_id)->where('school_id', $r->school_id)->lockForUpdate()->first();
        if (!$m) {
            $m = SchoolUser::create(['user_id' => $r->destinatario_id, 'school_id' => $r->school_id, 'status' => 'activa', 'created_by' => $actor]);
            SchoolUserPeriod::crearVigencia($m, ['starts_at' => now()->startOfSecond(), 'created_by' => $actor, 'reason' => 'Responsabilidad institucional aceptada']);
        }
        abort_unless($m->status === 'activa' && $m->periodoActivo()->exists(), 409, 'La membresía requiere una decisión independiente.');
        $parentesco = Parentesco::firstOrCreate(['padre_id' => $r->destinatario_id, 'hijo_id' => $r->alumno->user_id], ['relation' => $r->parentesco_declarado]);
        $r->update(['school_user_id' => $m->id, 'parentesco_id' => $parentesco->id]);
        $periodos = $m->rolePeriods()->with('role')->lockForUpdate()->get();
        $padre = $periodos->filter(function ($p) { return $p->role->name === 'Padre' && $p->status === 'activa' && SchoolUserRolePeriod::estaVigenteAhora($p->starts_at, $p->ends_at); });
        abort_if($padre->count() > 1, 409, 'La vigencia del rol requiere revisión.');
        if ($padre->isEmpty()) {
            $anterior = $periodos->filter(function ($p) { return $p->role->name === 'Padre'; })->sortByDesc('id')->first();
            if ($anterior) {
                abort_unless($anterior->status === 'finalizada' && DB::table('roles_responsabilidades')->where('role_period_id', $anterior->id)->exists(),
                    409, 'El rol Padre requiere una decisión institucional independiente.');
            }
            try {
                $periodo = app(InstitutionRoleService::class)->asignar($r->destinatario, $m, 'Padre', [
                    'starts_at' => now()->startOfSecond(), 'created_by' => $actor, 'reason' => 'Responsabilidad institucional aceptada',
                ]);
            } catch (\InvalidArgumentException $e) { abort(409, 'La vigencia del rol requiere revisión.'); }
            DB::table('roles_responsabilidades')->insert(['school_user_id' => $m->id, 'role_period_id' => $periodo->id]);
        } else {
            $p = $padre->first();
            abort_unless(DB::table('model_has_roles')->where('model_id', $r->destinatario_id)->where('model_type', User::class)
                ->where('role_id', $p->role_id)->where('team_id', $r->school_id)->exists(), 409, 'La asignación del rol requiere revisión.');
        }
        if (!DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->whereNull('fin')->exists()) {
            DB::table('periodos_responsabilidades')->insert([
                'responsabilidad_id' => $r->id, 'inicio' => now()->startOfSecond(), 'motivo' => 'Aprobación y aceptación completas', 'created_by' => $actor,
                'perfil_periodo_id' => $r->alumno->periodoAbierto()->value('id'),
            ]);
        }
    }

    private function cerrar(ResponsabilidadAlumno $r, int $actor, string $motivo): void
    {
        DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->whereNull('fin')->update([
            'fin' => now()->startOfSecond(), 'motivo_cierre' => $motivo, 'ended_by' => $actor,
        ]);
    }

    private function depurarRol(ResponsabilidadAlumno $r, int $actor): void
    {
        if (!$r->school_user_id) { return; }
        $otras = ResponsabilidadAlumno::where('school_user_id', $r->school_user_id)->get();
        if ($otras->contains(function ($otra) { return $this->efectiva($otra, false); })) { return; }
        $m = SchoolUser::whereKey($r->school_user_id)->lockForUpdate()->firstOrFail();
        $propios = DB::table('roles_responsabilidades')->where('school_user_id', $m->id)->pluck('role_period_id');
        foreach ($m->rolePeriods()->whereIn('id', $propios)->where('status', 'activa')->lockForUpdate()->get() as $p) {
            if (SchoolUserRolePeriod::estaVigenteAhora($p->starts_at, $p->ends_at)) {
                app(InstitutionRoleService::class)->revocar($m->user, $m, $p->role_id, 'Sin responsabilidades efectivas', 'finalizada');
            }
        }
    }

    public function autorizarAlumno(Request $request, int $alumnoId): ResponsabilidadAlumno
    {
        $ctx = $request->attributes->get('institution_context');
        abort_unless($ctx && $ctx['role']->name === 'Padre', 403);
        $responsabilidades = ResponsabilidadAlumno::where('destinatario_id', $request->user()->id)
            ->where('school_id', $ctx['school_id'])->where('student_id', $alumnoId)->get();
        $r = $responsabilidades->first(function ($r) { return $this->efectiva($r); });
        abort_unless($r, 403, 'No tenés una responsabilidad vigente sobre este alumno.');
        return $r;
    }

    public function finalizarPorPerfil(Students $alumno, int $actor, string $motivo): void
    {
        $responsabilidades = ResponsabilidadAlumno::where('student_id', $alumno->id)->where('school_id', $alumno->school_id)->lockForUpdate()->get();
        foreach ($responsabilidades as $r) {
            if (DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->whereNull('fin')->exists()) {
                $this->cerrar($r, $actor, $motivo);
                $this->auditar($r, $actor, 'finalizar_por_perfil', $motivo, (string) Str::uuid(), hash('sha256', $r->id.'|'.$motivo));
                $this->depurarRol($r, $actor);
            }
        }
    }

    private function auditar(ResponsabilidadAlumno $r, int $actor, string $accion, string $motivo, string $id, string $huella): void
    {
        $datos = $r->getAttributes();
        $datos['perfil_periodo_id'] = $r->alumno->periodoAbierto()->value('id');
        unset($datos['token_hash'], $datos['email_hash'], $datos['clave_pendiente']);
        DB::table('operaciones_responsabilidades')->insert([
            'id' => $id, 'responsabilidad_id' => $r->id, 'responsable_id' => $actor,
            'operacion' => $accion, 'motivo' => $motivo, 'fecha' => now(), 'huella' => $huella, 'datos' => json_encode($datos),
        ]);
    }
}
