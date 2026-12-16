<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formal_complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reference_number', 32)->unique();
            $table->string('category', 60);
            $table->string('title', 180);
            $table->text('description');
            $table->string('status', 30)->default('submitted');
            $table->text('public_summary')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->text('escalation_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('retention_expires_at')->nullable();
            $table->timestamps();

            $table->index(['assigned_to_user_id', 'status']);
            $table->index(['student_id', 'created_at']);
            $table->index(['status', 'escalated_at']);
            $table->index('retention_expires_at');
        });

        Schema::create('formal_complaint_team_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('formal_complaint_id')->constrained('formal_complaints')->cascadeOnDelete();
            $table->foreignId('staff_profile_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['staff_profile_id', 'ended_at']);
            $table->index(['formal_complaint_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formal_complaint_team_assignments');
        Schema::dropIfExists('formal_complaints');
    }
};
