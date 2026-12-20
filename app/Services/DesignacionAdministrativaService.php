<?php

namespace App\Services;

use App\Models\DesignacionAdministrativa;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DesignacionAdministrativaService
{
    public function solicitar(Request $request, int $id): DesignacionAdministrativa
    {
        app(CicloInstitucionalService::class)->autorizar($request);
        $datos = $request->validate(['email' => 'required|email|max:255', 'motivo' => 'required|string|max:255']);
        abort_unless(trim($datos['motivo']) !== '', 422);
        return DB::transaction(function () use ($request, $id, $datos) {
            $escuela = Schools::whereKey($id)->lockForUpdate()->firstOrFail();
            $usuario = User::where('email', mb_strtolower(trim($datos['email'])))->lockForUpdate()->first();
            abort_unless($usuario && $usuario->hasVerifiedEmail(), 422, 'Se requiere una cuenta existente con correo verificado.');
            $clave = hash('sha256', $escuela->id.'|'.$usuario->id);
            $anterior = DesignacionAdministrativa::where('clave_pendiente', $clave)->lockForUpdate()->first();
            if ($anterior && $anterior->expires_at->gt(now())) { return $anterior; }
            if ($anterior) { $anterior->update(['estado' => 'vencida', 'clave_pendiente' => null, 'token_hash' => null]); }
            $designacion = DesignacionAdministrativa::create([
                'id' => (string) Str::uuid(), 'school_id' => $id, 'destinatario_id' => $usuario->id, 'solicitada_por' => $request->user()->id,
                'email_hash' => hash('sha256', mb_strtolower(trim($usuario->email))), 'motivo' => $datos['motivo'],
                'estado' => 'pendiente', 'clave_pendiente' => $clave, 'expires_at' => now()->addHours(72),
            ]);
            $this->auditar($escuela, $request->user()->id, 'designar_administrador', $designacion, $datos['motivo']);
            $usuario->notify(new \App\Notifications\DesignacionAdministrativaNotification());
            return $designacion;
        }, 3);
    }

    private function bloquear(string $id, User $usuario): array
    {
        $referencia = DesignacionAdministrativa::where('destinatario_id', $usuario->id)->findOrFail($id);
        $escuela = Schools::whereKey($referencia->school_id)->lockForUpdate()->firstOrFail();
        $usuarios = User::whereIn('id',[$referencia->solicitada_por,$usuario->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $designacion = DesignacionAdministrativa::where('destinatario_id',$usuario->id)->lockForUpdate()->findOrFail($id);
        $usuario = $usuarios->get($usuario->id);
        abort_unless($designacion->estado === 'pendiente' && $designacion->expires_at->gt(now()), 409, 'La designación no está disponible.');
        abort_unless($usuario->hasVerifiedEmail() && hash_equals($designacion->email_hash, hash('sha256',mb_strtolower(trim($usuario->email)))), 403);
        abort_unless(app(InstitutionContextService::class)->esSuperadmin($usuarios->get($designacion->solicitada_por)), 403, 'La autorización global ya no está vigente.');
        return [$escuela,$designacion,$usuario];
    }

    public function preparar(Request $request, string $id): string
    {
        app(ResponsabilidadAlumnoService::class)->contexto($request);
        return DB::transaction(function () use ($request,$id) {
            [$escuela,$d] = $this->bloquear($id,$request->user());
            $token = bin2hex(random_bytes(32));
            $d->update(['token_hash' => hash('sha256',$token), 'token_expires_at' => now()->addMinutes(15)->min($d->expires_at), 'token_version' => $escuela->version_institucional]);
            return $token;
        }, 3);
    }

    public function aceptar(Request $request, string $id, $token): DesignacionAdministrativa
    {
        app(ResponsabilidadAlumnoService::class)->contexto($request);
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token), 409);
        return DB::transaction(function () use ($request,$id,$token) {
            [$escuela,$d,$usuario] = $this->bloquear($id,$request->user());
            abort_unless($d->token_hash && $d->token_expires_at->gt(now()) && (int) $d->token_version === $escuela->version_institucional
                && hash_equals($d->token_hash,hash('sha256',$token)), 409, 'La confirmación ya no está vigente.');
            $m = SchoolUser::where('user_id',$usuario->id)->where('school_id',$escuela->id)->lockForUpdate()->first();
            if (!$m) {
                $m = SchoolUser::create(['user_id'=>$usuario->id,'school_id'=>$escuela->id,'status'=>'activa','created_by'=>$d->solicitada_por]);
                SchoolUserPeriod::crearVigencia($m,['starts_at'=>now()->startOfSecond(),'created_by'=>$d->solicitada_por,'reason'=>'Designación administrativa aceptada']);
            }
            abort_unless($m->status === 'activa' && $m->periodoActivo()->exists(), 409, 'La membresía requiere una decisión independiente; no se reactiva automáticamente.');
            if (!$usuario->school_id) { $usuario->update(['school_id' => $escuela->id]); }
            $d->update(['estado'=>'aceptada','aceptada_at'=>now(),'school_user_id'=>$m->id]);
            $vigentes = $m->rolePeriods()->with('role')->lockForUpdate()->get()->filter(function ($p) {
                return $p->role->name === 'Colegio' && $p->status === 'activa' && SchoolUserRolePeriod::estaVigenteAhora($p->starts_at,$p->ends_at);
            });
            abort_if($vigentes->count() > 1,409,'La vigencia administrativa requiere revisión.');
            if ($vigentes->isEmpty()) {
                try { app(InstitutionRoleService::class)->asignarAdministradorPorDesignacion($usuario,$m,$d); }
                catch (\InvalidArgumentException $e) { abort(409,'Los períodos administrativos requieren revisión.'); }
            }
            $rolColegio = $m->rolePeriods()->where('status','activa')->whereHas('role', function ($q) { $q->where('name','Colegio'); })->latest('id')->firstOrFail();
            abort_unless(DB::table('model_has_roles')->where('team_id',$escuela->id)->where('role_id',$rolColegio->role_id)
                ->where('model_id',$usuario->id)->where('model_type',User::class)->exists(),409,'La asignación administrativa requiere revisión.');
            $d->update(['token_hash'=>null,'token_expires_at'=>null,'clave_pendiente'=>null]);
            $this->auditar($escuela,$usuario->id,'aceptar_administrador',$d,'Aceptación explícita del titular');
            return $d;
        },3);
    }

    public function revocar(Request $request, string $id): void
    {
        app(CicloInstitucionalService::class)->autorizar($request);
        $datos = $request->validate(['motivo'=>'required|string|max:255']);
        DB::transaction(function () use ($request,$id,$datos) {
            $referencia = DesignacionAdministrativa::findOrFail($id);
            $escuela = Schools::whereKey($referencia->school_id)->lockForUpdate()->firstOrFail();
            $d = DesignacionAdministrativa::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($d->estado === 'pendiente',409,'Sólo se revocan designaciones pendientes. Para retirar un administrador utilizá su rol institucional.');
            $d->update(['estado'=>'revocada','clave_pendiente'=>null,'token_hash'=>null]);
            $this->auditar($escuela,$request->user()->id,'revocar_designacion',$d,$datos['motivo']);
        },3);
    }

    private function auditar(Schools $escuela, int $actor, string $accion, DesignacionAdministrativa $d, string $motivo): void
    {
        app(CicloInstitucionalService::class)->auditar($escuela,$actor,$accion,$escuela->estado,$motivo,(string) Str::uuid(),
            hash('sha256',$d->id.'|'.$accion),['designacion_id'=>$d->id,'destinatario_id'=>$d->destinatario_id,'membresia_id'=>$d->school_user_id]);
    }
}
