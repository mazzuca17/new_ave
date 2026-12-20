<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SchoolUserRolePeriod extends Model
{
    use HasFactory;

    protected $table = 'school_user_role_periods';

    protected $fillable = [
        'school_user_id',
        'role_id',
        'status',
        'starts_at',
        'ends_at',
        'reason',
        'created_by',
        'ended_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_REVOCADA = 'revocada';
    public const ESTADO_FINALIZADA = 'finalizada';

    protected static function booted()
    {
        static::updating(function ($periodo) {
            if ($periodo->getOriginal('status') === self::ESTADO_ACTIVA
                && ($periodo->isDirty('status') || ($periodo->isDirty('ends_at') && $periodo->ends_at && $periodo->ends_at->lte(now()))
                    || ($periodo->isDirty('starts_at') && $periodo->starts_at && $periodo->starts_at->gt(now())))) {
                app(\App\Services\CicloInstitucionalService::class)->protegerAdministrador($periodo->membership, $periodo->role_id);
            }
        });
    }

    public function membership()
    {
        return $this->belongsTo(SchoolUser::class, 'school_user_id');
    }

    public function role()
    {
        return $this->belongsTo(\Spatie\Permission\Models\Role::class, 'role_id');
    }

    public static function crearVigencia(SchoolUser $membership, int $roleId, array $attributes = []): self
    {
        $startsAt = self::fecha($attributes['starts_at'] ?? null);
        $endsAt = self::fecha($attributes['ends_at'] ?? null);
        $status = $attributes['status'] ?? self::ESTADO_ACTIVA;

        self::validarEstado($status, $startsAt, $endsAt);

        return DB::transaction(function () use ($membership, $roleId, $attributes, $startsAt, $endsAt, $status) {
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
            $periodos = self::query()
                ->where('school_user_id', $membership->id)
                ->where('role_id', $roleId)
                ->lockForUpdate()
                ->get(['starts_at', 'ends_at']);

            foreach ($periodos as $periodo) {
                if (self::seSolapan($startsAt, $endsAt, self::fecha($periodo->starts_at), self::fecha($periodo->ends_at))) {
                    throw new InvalidArgumentException('El periodo del rol se solapa con uno existente.');
                }
            }

            return self::create(array_merge($attributes, [
                'school_user_id' => $membership->id,
                'role_id' => $roleId,
                'status' => $status,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]));
        });
    }

    public static function estaVigenteAhora(?Carbon $startsAt, ?Carbon $endsAt): bool
    {
        return (!$startsAt || $startsAt->lte(now())) && (!$endsAt || $endsAt->gt(now()));
    }

    public static function seSolapan(?Carbon $inicioA, ?Carbon $finA, ?Carbon $inicioB, ?Carbon $finB): bool
    {
        $inicioA = $inicioA ?: Carbon::create(1, 1, 1);
        $inicioB = $inicioB ?: Carbon::create(1, 1, 1);
        $finA = $finA ?: Carbon::create(9999, 12, 31);
        $finB = $finB ?: Carbon::create(9999, 12, 31);

        return $inicioA->lt($finB) && $inicioB->lt($finA);
    }

    private static function fecha($value): ?Carbon
    {
        return $value ? Carbon::parse($value) : null;
    }

    private static function validarEstado(string $status, ?Carbon $startsAt, ?Carbon $endsAt): void
    {
        if (!in_array($status, [self::ESTADO_ACTIVA, self::ESTADO_REVOCADA, self::ESTADO_FINALIZADA], true)) {
            throw new InvalidArgumentException('El estado del periodo del rol no es valido.');
        }

        if ($startsAt && $endsAt && $endsAt->lt($startsAt)) {
            throw new InvalidArgumentException('El fin de la vigencia del rol no puede ser anterior al inicio.');
        }

        if (in_array($status, [self::ESTADO_REVOCADA, self::ESTADO_FINALIZADA], true) && !$endsAt) {
            throw new InvalidArgumentException('Un periodo finalizado o revocado debe tener fecha de fin.');
        }
    }
}
