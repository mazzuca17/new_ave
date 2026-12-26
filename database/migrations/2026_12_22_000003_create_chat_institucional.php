<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateChatInstitucional extends Migration
{
    public function up()
    {
        Schema::create('chat_conversaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('participante_a')->constrained('school_user_role_periods')->restrictOnDelete();
            $table->foreignId('participante_b')->constrained('school_user_role_periods')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'participante_a', 'participante_b'], 'chat_pareja_unica');
            $table->index(['school_id', 'participante_b']);
        });
        Schema::create('chat_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversacion_id')->constrained('chat_conversaciones')->restrictOnDelete();
            $table->foreignId('remitente')->constrained('school_user_role_periods')->restrictOnDelete();
            $table->text('contenido')->nullable();
            $table->uuid('envio_id');
            $table->timestamp('leido_at')->nullable();
            $table->timestamps();
            $table->unique(['remitente', 'envio_id']);
            $table->index(['conversacion_id', 'id']);
            $table->index(['conversacion_id', 'remitente', 'leido_at']);
        });
        Schema::create('chat_adjuntos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mensaje_id')->constrained('chat_mensajes')->restrictOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('chat_adjuntos');
        Schema::dropIfExists('chat_mensajes');
        Schema::dropIfExists('chat_conversaciones');
    }
}
