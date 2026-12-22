<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Emails extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'sender_id',
        'subject',
        'body',
        'has_attachments',
        'is_draft',
    ];

    protected $casts = ['is_draft' => 'boolean'];

    public function scopeEstadoBorrador($consulta, bool $borrador)
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('emails', 'is_draft')) {
            return $borrador ? $consulta->whereRaw('1 = 0') : $consulta;
        }
        return $consulta->where('is_draft', $borrador);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipients()
    {
        return $this->hasMany(EmailsRecipient::class, 'email_id');
    }

    public function attachments()
    {
        return $this->hasMany(EmailsAttachments::class, 'email_id');
    }
}
