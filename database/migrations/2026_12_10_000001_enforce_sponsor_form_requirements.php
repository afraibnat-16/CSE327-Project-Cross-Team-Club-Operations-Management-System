<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep existing sponsors when required fields become non-nullable.
        DB::table('sponsors')->whereNull('contact_email')->update(['contact_email' => '']);
        DB::table('sponsors')->whereNull('agreed_amount')->update(['agreed_amount' => 0]);
        DB::table('sponsors')->whereNull('items')->update(['items' => '']);
        DB::table('sponsors')->whereNull('setup_needs')->update(['setup_needs' => '']);

        Schema::table('sponsors', function (Blueprint $table) {
            $table->string('contact_email')->nullable(false)->change();
            $table->decimal('agreed_amount', 10, 2)->nullable(false)->change();
            $table->text('items')->nullable(false)->change();
            $table->text('setup_needs')->nullable(false)->change();
        });

        // A representative can be saved with a phone and no name.
        Schema::table('representatives', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Give unnamed representatives an empty name before restoring the old rule.
        DB::table('representatives')->whereNull('name')->update(['name' => '']);

        Schema::table('representatives', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });

        Schema::table('sponsors', function (Blueprint $table) {
            $table->string('contact_email')->nullable()->change();
            $table->decimal('agreed_amount', 10, 2)->nullable()->change();
            $table->text('items')->nullable()->change();
            $table->text('setup_needs')->nullable()->change();
        });
    }
};
