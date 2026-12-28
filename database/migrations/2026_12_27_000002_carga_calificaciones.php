<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CargaCalificaciones extends Migration
{
    public function up()
    {
        Schema::create('evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_academic_course_id')->constrained('subject_academic_courses');
            $table->foreignId('academic_period_id')->constrained('academic_periods');
            $table->foreignId('grading_scheme_id')->constrained('grading_schemes');
            $table->string('nombre', 120);
            $table->string('criterio')->nullable();
            $table->json('escala');
            $table->timestamps();
            $table->unique(['subject_academic_course_id', 'academic_period_id', 'nombre'], 'evaluaciones_materia_periodo_nombre');
        });

        Schema::table('grades', function (Blueprint $table) {
            $table->foreignId('evaluacion_id')->nullable()->constrained('evaluaciones');
            $table->string('concepto')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->unique(['evaluacion_id', 'student_id']);
        });
        DB::statement('ALTER TABLE grades MODIFY grade_value DECIMAL(8,2) NULL');
    }

    public function down()
    {
        if (DB::table('evaluaciones')->exists() || DB::table('grades')->whereNull('grade_value')->exists()) {
            throw new RuntimeException('Hay calificaciones o evaluaciones que deben conservarse.');
        }
        DB::statement('ALTER TABLE grades MODIFY grade_value DECIMAL(8,2) NOT NULL');
        Schema::table('grades', function (Blueprint $table) {
            $table->dropForeign(['evaluacion_id']);
            $table->dropUnique(['evaluacion_id', 'student_id']);
            $table->dropColumn(['evaluacion_id', 'concepto', 'version']);
        });
        Schema::drop('evaluaciones');
    }
}
