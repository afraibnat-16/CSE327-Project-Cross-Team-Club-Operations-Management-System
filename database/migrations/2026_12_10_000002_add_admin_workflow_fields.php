<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Add the database fields needed to manage sponsor approvals and ownership.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->timestamp('finalized_at')->nullable();
        });

        Schema::table('approvals', function (Blueprint $table) {
            $table->enum('status', ['pending', 'submitted', 'approved', 'rejected'])
                ->default('pending')
                ->change();
            $table->string('reference')->nullable();
            $table->text('remarks')->nullable();
            $table->date('decided_on')->nullable();
        });

        // Task assignments keep their task; sponsor-owner rows do not need one.
        Schema::table('assignments', function (Blueprint $table) {
            $table->string('task')->nullable()->change();
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->string('team')->nullable();
            $table->string('duty')->nullable();
            $table->string('how')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Keep rejected applications usable if this migration is rolled back.
        DB::table('approvals')->where('status', 'rejected')->update(['status' => 'submitted']);

        Schema::table('approvals', function (Blueprint $table) {
            $table->enum('status', ['pending', 'submitted', 'approved'])
                ->default('pending')
                ->change();
            $table->dropColumn(['reference', 'remarks', 'decided_on']);
        });

        // Preserve owner rows as task rows before restoring the old requirement.
        DB::table('assignments')->whereNull('task')->update(['task' => 'Admin sponsor owner']);
        Schema::table('assignments', function (Blueprint $table) {
            $table->string('task')->nullable(false)->change();
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn(['team', 'duty', 'how', 'claimed_at']);
        });

        Schema::table('sponsors', function (Blueprint $table) {
            $table->dropColumn('finalized_at');
        });
    }
};
