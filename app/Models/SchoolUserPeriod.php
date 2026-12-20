<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SchoolUserPeriod extends Model
{
    use HasFactory;

    protected $table = 'school_user_periods';

    protected $fillable = [
        'school_user_id',
        'status',
        'starts_at',
        'ends_at',
        'reason',
        'created_by',
        'ended_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
    ];

    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_SUSPENDIDA = 'suspendida';
    public const ESTADO_FINALIZADA = 'finalizada';
    public const ESTADO_REVOCADA = 'revocada';

    protected static function booted()
    {
        static::updating(function ($periodo) {
            if ($periodo->getOriginal('status') === self::ESTADO_ACTIVA
                && ($periodo->isDirty('status') || ($periodo->isDirty('ends_at') && $periodo->ends_at && $periodo->ends_at->lte(now()))
                    || ($periodo->isDirty('starts_at') && $periodo->starts_at && $periodo->starts_at->gt(now())))) {
                app(\App\Services\CicloInstitucionalService::class)->protegerAdministrador($periodo->membership);
            }
        });
    }

    public function membership()
    {
        return $this->belongsTo(SchoolUser::class, 'school_user_id');
    }

    public static function crearVigencia(SchoolUser $membership, array $attributes): self
    {
        $startsAt = self::fecha($attributes['starts_at'] ?? null);
        $endsAt = self::fecha($attributes['ends_at'] ?? null);
        $status = $attributes['status'] ?? self::ESTADO_ACTIVA;

        self::validarEstado($status, $startsAt, $endsAt);

        return DB::transaction(function () use ($membership, $attributes, $startsAt, $endsAt, $status) {
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);

            $periods = self::query()
                ->where('school_user_id', $membership->id)
                ->lockForUpdate()
                ->get(['starts_at', 'ends_at']);

            foreach ($periods as $period) {
                if (self::seSolapan($startsAt, $endsAt, self::fecha($period->starts_at), self::fecha($period->ends_at))) {
                    throw new InvalidArgumentException('El periodo de membresia se solapa con uno existente.');
                }
            }

            $period = self::create(array_merge($attributes, [
                'school_user_id' => $membership->id,
                'status'         => $status,
                'starts_at'      => $startsAt,
                'ends_at'        => $endsAt,
            ]));

            if (self::estaVigenteAhora($startsAt, $endsAt)) {
                $membership->update(['status' => self::estadoMembresia($status)]);
            }

            return $period;
        });
    }

    public static function finalizarMembresia(
        SchoolUser $membership,
        string $status,
        ?Carbon $endsAt = null,
        ?int $endedBy = null,
        ?string $reason = null
    ): self {
        if (!in_array($status, [SchoolUser::ESTADO_FINALIZADA, SchoolUser::ESTADO_REVOCADA], true)) {
            throw new InvalidArgumentException('El estado de finalizacion de la membresia no es valido.');
        }

        $endsAt = $endsAt ?: now();

        return DB::transaction(function () use ($membership, $status, $endsAt, $endedBy, $reason) {
            app(\App\Services\CicloInstitucionalService::class)->protegerAdministrador($membership);
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
            $period = self::query()
                ->where('school_user_id', $membership->id)
                ->whereIn('status', [self::ESTADO_ACTIVA, self::ESTADO_SUSPENDIDA])
                ->where(function ($query) {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                })
                ->where(function ($query) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->lockForUpdate()
                ->latest('starts_at')
                ->firstOrFail();

            $period->update([
                'status' => $status,
                'ends_at' => $endsAt,
                'ended_by' => $endedBy,
                'reason' => $reason ?: $period->reason,
            ]);
            $membership->update(['status' => $status]);

            return $period;
        });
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
        if (!in_array($status, [self::ESTADO_ACTIVA, self::ESTADO_SUSPENDIDA, self::ESTADO_FINALIZADA, self::ESTADO_REVOCADA], true)) {
            throw new InvalidArgumentException('El estado del periodo de membresia no es valido.');
        }

        if ($startsAt && $endsAt && $endsAt->lt($startsAt)) {
            throw new InvalidArgumentException('El fin de la vigencia no puede ser anterior al inicio.');
        }

        if (in_array($status, [self::ESTADO_FINALIZADA, self::ESTADO_REVOCADA], true) && !$endsAt) {
            throw new InvalidArgumentException('Un periodo finalizado o revocado debe tener fecha de fin.');
        }
    }

    public static function estaVigenteAhora(?Carbon $startsAt, ?Carbon $endsAt): bool
    {
        return (!$startsAt || $startsAt->lte(now())) && (!$endsAt || $endsAt->gt(now()));
    }

    private static function estadoMembresia(string $status): string
    {
        return $status === self::ESTADO_SUSPENDIDA
            ? SchoolUser::ESTADO_SUSPENDIDA
            : ($status === self::ESTADO_FINALIZADA
                ? SchoolUser::ESTADO_FINALIZADA
                : ($status === self::ESTADO_REVOCADA ? SchoolUser::ESTADO_REVOCADA : SchoolUser::ESTADO_ACTIVA));
    }
}
