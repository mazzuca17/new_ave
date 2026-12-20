<?php

use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $usuariosSinInstitucion = DB::table('users')
            ->leftJoin('schools', 'schools.id', '=', 'users.school_id')
            ->whereNotNull('users.school_id')
            ->whereNull('schools.id')
            ->count();

        if ($usuariosSinInstitucion > 0) {
            throw new RuntimeException('No se pueden migrar las membresías: existen usuarios con una institución inexistente.');
        }

        Schema::create('school_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('school_id');
            $table->string('status', 30)->default(SchoolUser::ESTADO_ACTIVA);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'school_id'], 'school_user_user_school_unique');
            $table->index(['user_id', 'status'], 'school_user_user_status_index');
            $table->index(['school_id', 'status'], 'school_user_school_status_index');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('school_id')->references('id')->on('schools')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
        });

        Schema::create('school_user_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_user_id');
            $table->string('status', 30)->default('activa');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestamps();

            $table->index(['school_user_id', 'status'], 'school_user_periods_membership_status_index');
            $table->index(['school_user_id', 'starts_at', 'ends_at'], 'school_user_periods_dates_index');
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('ended_by')->references('id')->on('users')->onDelete('set null');
        });

        DB::table('users')
            ->whereNotNull('school_id')
            ->orderBy('id')
            ->eachById(function ($user) {
                $membership = SchoolUser::create([
                    'user_id'    => $user->id,
                    'school_id'  => $user->school_id,
                    'status'     => SchoolUser::ESTADO_ACTIVA,
                ]);

                SchoolUserPeriod::crearVigencia($membership, [
                    'status'         => SchoolUserPeriod::ESTADO_ACTIVA,
                    'reason'         => 'Migración de users.school_id',
                ]);
            });
    }

    public function down()
    {
        Schema::dropIfExists('school_user_periods');
        Schema::dropIfExists('school_user');
    }
};
