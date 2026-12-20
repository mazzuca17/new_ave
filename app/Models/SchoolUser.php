<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchoolUser extends Model
{
    use HasFactory;

    protected $table = 'school_user';

    protected $fillable = [
        'user_id',
        'school_id',
        'status',
        'created_by',
        'updated_by',
    ];

    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_SUSPENDIDA = 'suspendida';
    public const ESTADO_FINALIZADA = 'finalizada';
    public const ESTADO_REVOCADA = 'revocada';

    protected static function booted()
    {
        static::updating(function ($membresia) {
            if ($membresia->isDirty('status') && $membresia->getOriginal('status') === self::ESTADO_ACTIVA
                && $membresia->status !== self::ESTADO_ACTIVA) {
                app(\App\Services\CicloInstitucionalService::class)->protegerAdministrador($membresia);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function school()
    {
        return $this->belongsTo(Schools::class);
    }

    public function periods()
    {
        return $this->hasMany(SchoolUserPeriod::class);
    }

    public function student()
    {
        return $this->hasOne(Students::class, 'school_user_id');
    }

    public function docente()
    {
        return $this->hasOne(Profesors::class, 'school_user_id');
    }

    public function rolePeriods()
    {
        return $this->hasMany(SchoolUserRolePeriod::class, 'school_user_id');
    }

    public function periodoActivo()
    {
        return $this->hasOne(SchoolUserPeriod::class)
            ->where('status', SchoolUserPeriod::ESTADO_ACTIVA)
            ->where(function ($query) {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->latest('starts_at');
    }
}
