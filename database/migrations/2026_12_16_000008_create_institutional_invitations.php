<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('invitaciones_institucionales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('destinatario_id')->nullable();
            $table->unsignedBigInteger('solicitada_por');
            $table->unsignedBigInteger('rol_solicitante_id');
            $table->enum('rol_solicitado', ['Alumno', 'Docente']);
            $table->unsignedBigInteger('academic_year_course_id')->nullable();
            $table->char('email_hash', 64);
            $table->enum('estado', ['pendiente', 'aceptada', 'revocada', 'vencida'])->default('pendiente');
            $table->char('clave_pendiente', 64)->nullable()->unique();
            $table->char('token_hash', 64)->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('aceptada_at')->nullable();
            $table->unsignedBigInteger('aceptada_por')->nullable();
            $table->dateTime('revocada_at')->nullable();
            $table->unsignedBigInteger('revocada_por')->nullable();
            $table->unsignedBigInteger('school_user_id')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'estado']);
            $table->index(['destinatario_id', 'estado']);
            $table->foreign('school_id')->references('id')->on('schools')->onDelete('restrict');
            foreach (['destinatario_id', 'solicitada_por', 'aceptada_por', 'revocada_por'] as $campo) {
                $table->foreign($campo)->references('id')->on('users')->onDelete('restrict');
            }
            $table->foreign('rol_solicitante_id')->references('id')->on('roles')->onDelete('restrict');
            $table->foreign('academic_year_course_id')->references('id')->on('academic_year_courses')->onDelete('restrict');
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
        });
        DB::statement("ALTER TABLE invitaciones_institucionales ADD CONSTRAINT invitaciones_curso_check CHECK (
            (rol_solicitado = 'Alumno' AND academic_year_course_id IS NOT NULL)
            OR (rol_solicitado = 'Docente' AND academic_year_course_id IS NULL)
        )");
        $permiso = DB::table('permissions')->where('name', 'invitar perfiles institucionales')->where('guard_name', 'web')->value('id');
        if (!$permiso) {
            $permiso = DB::table('permissions')->insertGetId([
                'name' => 'invitar perfiles institucionales', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (DB::table('roles')->where('name', 'Colegio')->where('guard_name', 'web')->pluck('id') as $rol) {
            DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $rol, 'permission_id' => $permiso]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        throw new RuntimeException('Las invitaciones conservan evidencia de consentimiento y requieren una reversion especifica.');
    }
};
