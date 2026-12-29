<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ResultadosAcademicos extends Migration
{
    public function up()
    {
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->unsignedTinyInteger('decimales')->default(2);
            $table->string('redondeo', 16)->default('convencional');
        });
        Schema::table('grading_schema_details', function (Blueprint $table) {
            $table->boolean('aprueba')->nullable();
        });
        Schema::table('grades', function (Blueprint $table) {
            $table->string('estado', 16)->nullable();
        });
        Schema::create('resultados_conceptuales', function (Blueprint $table) {
            $table->unsignedBigInteger('evaluacion_id');
            $table->unsignedBigInteger('student_id');
            $table->string('concepto');
            $table->char('revision', 64);
            $table->primary(['evaluacion_id', 'student_id']);
            $table->foreign('evaluacion_id')->references('id')->on('evaluaciones')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
        });

        Schema::create('regularizaciones_escalas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('subject_academic_course_id');
            $table->unsignedBigInteger('academic_period_id');
            $table->string('motivo', 500);
            $table->json('antes');
            $table->json('despues');
            $table->timestamp('created_at');
        });
    }

    public function down()
    {
        if (DB::table('evaluaciones')->exists() || DB::table('grades')->whereNotNull('estado')->exists()) {
            throw new RuntimeException('Hay evaluaciones o estados registrados.');
        }
        Schema::drop('regularizaciones_escalas');
        Schema::drop('resultados_conceptuales');
        Schema::table('grades', function (Blueprint $table) {
            $table->dropColumn('estado');
        });
        Schema::table('grading_schema_details', function (Blueprint $table) {
            $table->dropColumn('aprueba');
        });
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->dropColumn(['decimales', 'redondeo']);
        });
    }
}
