<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formal_complaints', function (Blueprint $table) {
            $table->timestamp('retention_reminder_sent_at')->nullable()->after('retention_expires_at');
        });

        Schema::table('formal_complaint_team_assignments', function (Blueprint $table) {
            $table->string('status', 30)->default('assigned')->after('assigned_at');
            $table->text('progress_note')->nullable()->after('status');
            $table->timestamp('last_updated_at')->nullable()->after('progress_note');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('formal_complaint_team_assignments', function (Blueprint $table) {
            $table->dropColumn(['status', 'progress_note', 'last_updated_at']);
        });

        Schema::table('formal_complaints', function (Blueprint $table) {
            $table->dropColumn('retention_reminder_sent_at');
        });
    }
};
