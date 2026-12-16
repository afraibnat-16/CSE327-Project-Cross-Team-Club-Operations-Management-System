<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Day 5: Provision marks each event day as "set up" once the booth is ready.
    public function up(): void
    {
        Schema::table('event_days', function (Blueprint $table) {
            $table->boolean('setup_done')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('event_days', function (Blueprint $table) {
            $table->dropColumn('setup_done');
        });
    }
};
