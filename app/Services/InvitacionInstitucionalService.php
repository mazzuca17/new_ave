<?php

namespace App\Services;

use App\Models\AcademicYearCourses;
use App\Models\InvitacionInstitucional;
use App\Models\Profesors;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\Students;
use App\Models\User;
use App\Notifications\InvitacionInstitucionalNotification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class InvitacionInstitucionalService
{
    public const PERMISO = 'invitar perfiles institucionales';
    public const MENSAJE = 'La solicitud fue registrada. Si corresponde, el titular podrá revisarla desde su cuenta.';

    public function contextoAdministrador(Request $request): array
    {
        $contexto = $request->attributes->get('institution_context');
        abort_unless($contexto && $contexto['role']->name === 'Colegio', 403);
        return $contexto;
    }

    private function escuela(int $id): Schools
    {
        $escuela = Schools::lockForUpdate()->findOrFail($id);
        abort_unless($escuela->estaOperativa(), 403, 'La institución no está habilitada.');
        return $escuela;
    }

    private function vigentes($query)
    {
        return $query->where('status', 'activa')
            ->where(function ($q) { $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()); })
            ->where(function ($q) { $q->whereNull('ends_at')->orWhere('ends_at', '>', now()); });
    }

    public function autorizarSolicitante(int $usuarioId, int $schoolId, int $rolId, string $permisoNombre = self::PERMISO): void
    {
        $membresia = SchoolUser::where('user_id', $usuarioId)->where('school_id', $schoolId)->lockForUpdate()->first();
        abort_unless($membresia && $membresia->status === 'activa', 403, 'El solicitante ya no está autorizado.');
        $periodos = $this->vigentes($membresia->periods())->lockForUpdate()->get();
        $roles = $this->vigentes($membresia->rolePeriods()->where('role_id', $rolId))->lockForUpdate()->get();
        $rol = Role::where('id', $rolId)->where('team_id', $schoolId)->where('guard_name', 'web')->where('name', 'Colegio')->lockForUpdate()->first();
        $asignacion = DB::table('model_has_roles')->where('model_id', $usuarioId)->where('model_type', User::class)
            ->where('team_id', $schoolId)->where('role_id', $rolId)->lockForUpdate()->first();
        $permisoId = DB::table('permissions')->where('name', $permisoNombre)->where('guard_name', 'web')->value('id');
        $permiso = DB::table('role_has_permissions')->where('role_id', $rolId)->where('permission_id', $permisoId)->lockForUpdate()->first();
        abort_unless($periodos->count() === 1 && $roles->count() === 1 && $rol && $asignacion && $permiso, 403, 'El solicitante ya no tiene las atribuciones necesarias.');
    }

    public function autorizarAdministrador(Request $request, string $permiso = self::PERMISO): array
    {
        $contexto = $this->contextoAdministrador($request);
        $this->escuela($contexto['school_id']);
        $this->autorizarSolicitante($request->user()->id, $contexto['school_id'], $contexto['role_id'], $permiso);
        return $contexto;
    }

    private function cursoCiclo(?int $id, int $schoolId): AcademicYearCourses
    {
        $curso = AcademicYearCourses::whereHas('Cursos', function ($q) use ($schoolId) { $q->where('school_id', $schoolId); })
            ->whereHas('AcademicYear', function ($q) use ($schoolId) { $q->where('school_id', $schoolId); })
            ->lockForUpdate()->find($id);
        abort_unless($curso, 409, 'La referencia de curso y ciclo lectivo ya no es válida para la institución.');
        return $curso;
    }

    private function hashEmail(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function solicitar(Request $request, string $rol): InvitacionInstitucional
    {
        abort_unless(in_array($rol, ['Alumno', 'Docente'], true), 403);
        if ($request->exists('rol_solicitado')) { abort_unless($request->input('rol_solicitado') === $rol, 403); }
        $datos = $request->validate([
            'email' => 'required|email|max:255',
            'academic_year_course_id' => $rol === 'Alumno' ? 'required|integer' : 'prohibited',
            'user_id' => 'prohibited', 'destinatario_id' => 'prohibited', 'school_id' => 'prohibited', 'school_user_id' => 'prohibited',
            'numero_documento' => 'prohibited', 'dni' => 'prohibited', 'tipo_documento' => 'prohibited', 'pais_documento' => 'prohibited',
            'name' => 'prohibited', 'last_name' => 'prohibited', 'password' => 'prohibited', 'fecha_nacimiento' => 'prohibited',
            'genero' => 'prohibited', 'direccion' => 'prohibited', 'telefono' => 'prohibited', 'nacionalidad' => 'prohibited',
            'image_profile' => 'prohibited', 'profile_photo' => 'prohibited', 'email_verified_at' => 'prohibited', 'remember_token' => 'prohibited',
            'role_id' => 'prohibited', 'rol_solicitante_id' => 'prohibited', 'solicitada_por' => 'prohibited',
            'estado' => 'prohibited', 'expires_at' => 'prohibited', 'token_hash' => 'prohibited',
        ]);
        return DB::transaction(function () use ($request, $rol, $datos) {
            $contexto = $this->autorizarAdministrador($request);
            $curso = $rol === 'Alumno' ? $this->cursoCiclo($datos['academic_year_course_id'], $contexto['school_id']) : null;
            $emailHash = $this->hashEmail($datos['email']);
            $clave = hash('sha256', $contexto['school_id'].'|'.$emailHash.'|'.$rol.'|'.optional($curso)->id);
            $anterior = InvitacionInstitucional::where('clave_pendiente', $clave)->lockForUpdate()->first();
            if ($anterior && $anterior->expires_at->gt(now())) { return $anterior; }
            if ($anterior) {
                $anterior->update(['estado' => 'vencida', 'clave_pendiente' => null, 'token_hash' => null, 'token_expires_at' => null]);
            }
            $destinatario = User::where('email', mb_strtolower(trim($datos['email'])))->first(['id', 'email']);
            $invitacion = InvitacionInstitucional::create([
                'id' => (string) Str::uuid(), 'school_id' => $contexto['school_id'], 'destinatario_id' => optional($destinatario)->id,
                'solicitada_por' => $request->user()->id, 'rol_solicitante_id' => $contexto['role_id'], 'rol_solicitado' => $rol,
                'academic_year_course_id' => optional($curso)->id, 'email_hash' => $emailHash, 'clave_pendiente' => $clave,
                'estado' => 'pendiente', 'expires_at' => now()->addHours(config('invitaciones.vigencia_horas')),
            ]);
            if ($destinatario) { $destinatario->notify(new InvitacionInstitucionalNotification($invitacion)); }
            return $invitacion;
        }, 3);
    }

    private function bloquearParaTitular(string $id, User $titular): array
    {
        $referencia = InvitacionInstitucional::where('destinatario_id', $titular->id)->findOrFail($id);
        $this->escuela($referencia->school_id);
        $usuarios = User::whereIn('id', [$referencia->solicitada_por, $titular->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $invitacion = InvitacionInstitucional::where('destinatario_id', $titular->id)->lockForUpdate()->findOrFail($id);
        $titular = $usuarios->get($titular->id);
        abort_unless($titular && $invitacion->estado === 'pendiente' && $invitacion->expires_at->gt(now())
            && $invitacion->school_id === $referencia->school_id && $invitacion->solicitada_por === $referencia->solicitada_por,
            409, 'La invitación no está disponible.');
        abort_unless($titular->hasVerifiedEmail(), 403, 'Debés verificar el correo de tu cuenta antes de aceptar.');
        abort_unless(hash_equals($invitacion->email_hash, $this->hashEmail($titular->email)), 409, 'La identidad destinataria requiere una nueva solicitud.');
        $nacimiento = $titular->fecha_nacimiento ? Carbon::parse($titular->fecha_nacimiento) : null;
        abort_unless($nacimiento && !$nacimiento->isFuture() && $nacimiento->age >= config('invitaciones.edad_minima', 18), 409,
            'La aceptación automática no está habilitada para menores o cuentas sin edad registrada.');
        $this->autorizarSolicitante($invitacion->solicitada_por, $invitacion->school_id, $invitacion->rol_solicitante_id);
        abort_unless(in_array($invitacion->rol_solicitado, ['Alumno', 'Docente'], true), 403);
        if ($invitacion->rol_solicitado === 'Alumno') { $this->cursoCiclo($invitacion->academic_year_course_id, $invitacion->school_id); }
        if ($titular->numero_documento) {
            $otros = User::where('numero_documento', $titular->numero_documento)->where('id', '<>', $titular->id)->lockForUpdate()->get();
            foreach ($otros as $otro) {
                abort_if(!$titular->tipo_documento || !$titular->pais_documento || !$otro->tipo_documento || !$otro->pais_documento
                    || ($titular->tipo_documento === $otro->tipo_documento && $titular->pais_documento === $otro->pais_documento),
                    409, 'Existen datos de identidad que requieren revisión.');
            }
        }
        return [$invitacion, $titular];
    }

    public function preparar(string $id, User $titular): string
    {
        return DB::transaction(function () use ($id, $titular) {
            [$invitacion] = $this->bloquearParaTitular($id, $titular);
            $token = bin2hex(random_bytes(32));
            $invitacion->update([
                'token_hash' => hash('sha256', $token),
                'token_expires_at' => now()->addMinutes(config('invitaciones.token_minutos'))->min($invitacion->expires_at),
                'token_version_institucional' => Schools::findOrFail($invitacion->school_id)->version_institucional,
            ]);
            return $token;
        }, 3);
    }

    public function aceptar(string $id, User $titular, $token): InvitacionInstitucional
    {
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token), 409, 'El token de aceptación no es válido.');
        return DB::transaction(function () use ($id, $titular, $token) {
            [$invitacion, $titular] = $this->bloquearParaTitular($id, $titular);
            abort_unless((int) $invitacion->token_version_institucional === Schools::findOrFail($invitacion->school_id)->version_institucional
                && $invitacion->token_hash && $invitacion->token_expires_at && $invitacion->token_expires_at->gt(now())
                && hash_equals($invitacion->token_hash, hash('sha256', $token)), 409, 'El token de aceptación no está vigente.');
            $membresia = SchoolUser::where('user_id', $titular->id)->where('school_id', $invitacion->school_id)->lockForUpdate()->first();
            if (!$membresia) {
                $membresia = SchoolUser::create([
                    'user_id' => $titular->id, 'school_id' => $invitacion->school_id, 'status' => 'activa', 'created_by' => $invitacion->solicitada_por,
                ]);
                SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now(), 'created_by' => $invitacion->solicitada_por, 'reason' => 'Aceptación de invitación institucional']);
            } else {
                abort_unless($membresia->status === 'activa' && $this->vigentes($membresia->periods())->lockForUpdate()->get()->count() === 1,
                    409, 'No se reactivan membresías mediante invitaciones.');
            }
            $clase = $invitacion->rol_solicitado === 'Alumno' ? Students::class : Profesors::class;
            $perfil = $clase::where('school_user_id', $membresia->id)->lockForUpdate()->first();
            if ($perfil) {
                abort_unless($perfil->periodoAbierto()->where('estado', 'activa')->exists(), 409,
                    'El perfil requiere una reincorporación institucional explícita.');
            }
            $rol = Role::where('team_id', $invitacion->school_id)->where('name', $invitacion->rol_solicitado)->where('guard_name', 'web')->lockForUpdate()->first();
            $historial = $rol ? $membresia->rolePeriods()->where('role_id', $rol->id)->lockForUpdate()->get() : collect();
            $activos = $historial->filter(function ($periodo) {
                return $periodo->status === 'activa' && SchoolUserRolePeriod::estaVigenteAhora($periodo->starts_at, $periodo->ends_at);
            });
            $asignacion = $rol ? DB::table('model_has_roles')->where('model_id', $titular->id)->where('model_type', User::class)
                ->where('team_id', $invitacion->school_id)->where('role_id', $rol->id)->lockForUpdate()->first() : null;
            if ($historial->isNotEmpty() || $asignacion || $perfil) {
                abort_unless($activos->count() === 1 && $asignacion, 409, 'El perfil o rol previo requiere revisión; no se realiza una reincorporación.');
            } else {
                app(InstitutionRoleService::class)->asignar($titular, $membresia, $invitacion->rol_solicitado, [
                    'created_by' => $invitacion->solicitada_por, 'reason' => 'Aceptación de invitación institucional',
                ]);
            }
            if (!$perfil) {
                $perfil = $clase::create(['school_user_id' => $membresia->id, 'user_id' => $titular->id, 'school_id' => $invitacion->school_id]);
            }
            if ($invitacion->rol_solicitado === 'Alumno') {
                $inscripciones = $perfil->inscripciones()->where('academic_year_course_id', $invitacion->academic_year_course_id)->lockForUpdate()->get();
                abort_if($inscripciones->count() > 1 || ($inscripciones->count() === 1 && $inscripciones->first()->status !== 'cursando'),
                    409, 'La inscripción previa no se modifica ni reactiva mediante invitaciones.');
                if ($inscripciones->isEmpty()) {
                    $perfil->inscripciones()->create(['academic_year_course_id' => $invitacion->academic_year_course_id, 'status' => 'cursando']);
                }
            }
            $invitacion->update([
                'estado' => 'aceptada', 'aceptada_at' => now(), 'aceptada_por' => $titular->id, 'school_user_id' => $membresia->id,
                'token_hash' => null, 'token_expires_at' => null, 'clave_pendiente' => null,
            ]);
            return $invitacion;
        }, 3);
    }

    public function revocar(Request $request, string $id): InvitacionInstitucional
    {
        return DB::transaction(function () use ($request, $id) {
            $contexto = $this->autorizarAdministrador($request);
            $invitacion = InvitacionInstitucional::where('school_id', $contexto['school_id'])->lockForUpdate()->findOrFail($id);
            abort_unless($invitacion->estado === 'pendiente', 409, 'Sólo se revocan invitaciones pendientes; no se modifican vínculos aceptados.');
            $invitacion->update([
                'estado' => 'revocada', 'revocada_por' => $request->user()->id, 'revocada_at' => now(),
                'token_hash' => null, 'token_expires_at' => null, 'clave_pendiente' => null,
            ]);
            return $invitacion;
        }, 3);
    }
}
