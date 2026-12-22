<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDraftToEmails extends Migration
{
    public function up()
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->boolean('is_draft')->default(false);
            $table->index(['school_id', 'sender_id', 'is_draft']);
        });
    }

    public function down()
    {
        Schema::table('emails', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'sender_id', 'is_draft']);
            $table->dropColumn('is_draft');
        });
    }
}
