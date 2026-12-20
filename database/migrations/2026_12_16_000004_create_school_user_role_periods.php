<?php

use App\Models\SchoolUser;
use App\Models\SchoolUserRolePeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('school_user_role_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_user_id');
            $table->unsignedBigInteger('role_id');
            $table->string('status', 30)->default(SchoolUserRolePeriod::ESTADO_ACTIVA);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestamps();

            $table->index(['school_user_id', 'role_id', 'status'], 'school_user_role_periods_lookup_index');
            $table->index(['school_user_id', 'starts_at', 'ends_at'], 'school_user_role_periods_dates_index');
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('ended_by')->references('id')->on('users')->onDelete('set null');
        });

        DB::table('model_has_roles as asignacion')
            ->join('school_user', function ($join) {
                $join->on('school_user.user_id', '=', 'asignacion.model_id')
                    ->on('school_user.school_id', '=', 'asignacion.team_id');
            })
            ->where('asignacion.model_type', 'App\\Models\\User')
            ->where('asignacion.team_id', '>', 0)
            ->where('school_user.status', SchoolUser::ESTADO_ACTIVA)
            ->select(['school_user.id as school_user_id', 'asignacion.role_id'])
            ->get()
            ->each(function ($asignacion) {
                SchoolUserRolePeriod::create([
                    'school_user_id' => $asignacion->school_user_id,
                    'role_id' => $asignacion->role_id,
                    'status' => SchoolUserRolePeriod::ESTADO_ACTIVA,
                    'reason' => 'Migracion de model_has_roles',
                ]);
            });
    }

    public function down()
    {
        Schema::dropIfExists('school_user_role_periods');
    }
};
