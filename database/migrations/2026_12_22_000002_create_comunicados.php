<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateComunicados extends Migration
{
    public function up()
    {
        Schema::create('comunicados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('titulo')->nullable();
            $table->text('contenido')->nullable();
            $table->json('destinatarios');
            $table->boolean('destacado')->default(false);
            $table->boolean('comentarios_habilitados')->default(false);
            $table->timestamp('publicado_at')->nullable();
            $table->timestamp('archivado_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'archivado_at', 'publicado_at']);
        });
        Schema::create('comunicados_adjuntos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comunicado_id')->constrained('comunicados')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type');
            $table->timestamps();
        });
        Schema::create('comunicados_comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comunicado_id')->constrained('comunicados')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('contenido');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('comunicados_comentarios');
        Schema::dropIfExists('comunicados_adjuntos');
        Schema::dropIfExists('comunicados');
    }
}
