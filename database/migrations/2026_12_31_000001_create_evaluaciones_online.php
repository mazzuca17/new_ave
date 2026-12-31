<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEvaluacionesOnline extends Migration
{
    public function up()
    {
        Schema::create('evaluaciones_online', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->onDelete('restrict');
            $table->foreignId('usuario_id')->constrained('users');
            $table->foreignId('materia_ciclo')->constrained('subject_academic_courses');
            $table->foreignId('periodo')->constrained('academic_periods');
            $table->enum('estado', ['Borrador', 'Publicada', 'Cerrada', 'Archivada']);
            $table->unsignedInteger('version');
            $table->timestamps();
        });

        Schema::create('versiones_evaluaciones_online', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluacion_id')->constrained('evaluaciones_online');
            $table->unsignedInteger('version');
            $table->json('contenido');
            $table->timestamp('created_at');
            $table->unique(['evaluacion_id', 'version']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('versiones_evaluaciones_online');
        Schema::dropIfExists('evaluaciones_online');
    }
}
