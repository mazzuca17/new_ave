<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AmpliarConfiguracionCalificaciones extends Migration
{
    public function up()
    {
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->boolean('activo')->default(true);
            $table->string('modalidad')->default('simple');
            $table->json('ponderaciones')->nullable();
            $table->index('school_id');
        });
        DB::statement('ALTER TABLE grading_schemes
            MODIFY min_grade DECIMAL(8,2) NULL, MODIFY max_grade DECIMAL(8,2) NULL,
            MODIFY passing_grade DECIMAL(8,2) NULL, MODIFY period_type VARCHAR(255) NULL');

        Schema::table('grading_schema_details', function (Blueprint $table) {
            $table->string('valor')->nullable();
            $table->index('id_grading_schemes');
        });
        DB::statement('ALTER TABLE grading_schema_details MODIFY `from` INT NULL, MODIFY `to` INT NULL');

        Schema::table('academic_periods', function (Blueprint $table) {
            $table->unsignedInteger('orden')->nullable();
            $table->unique(['academic_years_id', 'orden']);
        });
    }

    public function down()
    {
        if (DB::table('grading_schemes')->whereNull('min_grade')->orWhereNull('max_grade')
            ->orWhereNull('passing_grade')->orWhereNull('period_type')->orWhere('activo', false)
            ->orWhere('modalidad', '!=', 'simple')->orWhereNotNull('ponderaciones')->exists()
            || DB::table('grading_schema_details')->whereNull('from')->orWhereNull('to')->orWhereNotNull('valor')->exists()
            || DB::table('academic_periods')->whereNotNull('orden')->exists()) {
            throw new RuntimeException('La reversión eliminaría configuración de calificaciones.');
        }

        Schema::table('academic_periods', function (Blueprint $table) {
            $table->dropUnique(['academic_years_id', 'orden']);
            $table->dropColumn('orden');
        });
        Schema::table('grading_schema_details', function (Blueprint $table) {
            $table->dropIndex(['id_grading_schemes']);
            $table->dropColumn('valor');
        });
        DB::statement('ALTER TABLE grading_schema_details MODIFY `from` INT NOT NULL, MODIFY `to` INT NOT NULL');
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->dropIndex(['school_id']);
            $table->dropColumn(['activo', 'modalidad', 'ponderaciones']);
        });
        DB::statement('ALTER TABLE grading_schemes
            MODIFY min_grade DECIMAL(8,2) NOT NULL, MODIFY max_grade DECIMAL(8,2) NOT NULL,
            MODIFY passing_grade DECIMAL(8,2) NOT NULL, MODIFY period_type VARCHAR(255) NOT NULL');
    }
}
