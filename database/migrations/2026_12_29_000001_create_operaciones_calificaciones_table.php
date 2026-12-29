<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOperacionesCalificacionesTable extends Migration
{
    public function up()
    {
        Schema::table('academic_periods', function (Blueprint $table) {
            $table->date('inicio_carga')->nullable();
            $table->date('limite_carga')->nullable();
            $table->string('politica', 20)->default('flexible');
            $table->boolean('permitir_pendientes')->default(false);
            $table->timestamp('cerrado_at')->nullable();
        });

        Schema::create('operaciones_calificaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('periodo_id');
            $table->unsignedBigInteger('materia_ciclo')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('accion', 30);
            $table->string('motivo', 500)->nullable();
            $table->date('fecha_limite')->nullable();
            $table->unsignedBigInteger('solicitud_id')->nullable()->unique();
            $table->json('datos')->nullable();
            $table->timestamp('created_at');
            $table->index(['school_id', 'periodo_id', 'materia_ciclo', 'accion'], 'operaciones_por_alcance');
        });
    }

    public function down()
    {
        Schema::dropIfExists('operaciones_calificaciones');
        Schema::table('academic_periods', function (Blueprint $table) {
            $table->dropColumn(['inicio_carga', 'limite_carga', 'politica', 'permitir_pendientes', 'cerrado_at']);
        });
    }
}