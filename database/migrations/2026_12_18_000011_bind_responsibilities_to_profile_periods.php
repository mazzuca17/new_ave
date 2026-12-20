<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('periodos_responsabilidades', function (Blueprint $table) {
            $table->unsignedBigInteger('perfil_periodo_id')->nullable();
            $table->foreign('perfil_periodo_id')->references('id')->on('periodos_perfiles')->onDelete('restrict');
        });
    }

    public function down()
    {
        throw new RuntimeException('La autorización ligada al período académico requiere una reversión específica.');
    }
};
