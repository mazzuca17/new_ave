<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatAdjunto extends Model
{
    public const EXTENSIONES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'zip'];

    protected $table = 'chat_adjuntos';
    protected $fillable = ['mensaje_id', 'file_path', 'file_name', 'mime_type'];

    public function esImagen(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
    }
}
