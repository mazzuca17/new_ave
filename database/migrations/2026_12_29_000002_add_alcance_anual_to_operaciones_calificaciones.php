<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddAlcanceAnualToOperacionesCalificaciones extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE operaciones_calificaciones
            MODIFY periodo_id BIGINT UNSIGNED NULL,
            ADD ciclo_id BIGINT UNSIGNED NULL,
            ADD INDEX operaciones_anuales (school_id, ciclo_id, materia_ciclo, accion)');
    }

    public function down()
    {
        if (DB::table('operaciones_calificaciones')->whereNull('periodo_id')->exists()) {
            throw new RuntimeException('Hay operaciones anuales que deben conservarse.');
        }
        DB::statement('ALTER TABLE operaciones_calificaciones
            DROP INDEX operaciones_anuales, DROP ciclo_id, MODIFY periodo_id BIGINT UNSIGNED NOT NULL');
    }
}
