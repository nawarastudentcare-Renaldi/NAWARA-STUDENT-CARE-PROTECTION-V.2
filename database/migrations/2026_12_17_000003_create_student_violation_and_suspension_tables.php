<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->date('incident_date');
            $table->string('category', 80);
            $table->text('description');
            $table->unsignedSmallInteger('points');
            $table->string('status', 20)->default('pending_verification');
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status', 'incident_date']);
        });

        Schema::create('student_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('internal_reason');
            $table->string('status', 20)->default('active');
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status', 'starts_on', 'ends_on']);
        });

        Schema::create('suspension_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_suspension_id')->constrained('student_suspensions')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->text('instructions');
            $table->date('due_date')->nullable();
            $table->longText('student_response')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('status', 20)->default('assigned');
            $table->timestamps();
            $table->index(['student_suspension_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suspension_tasks');
        Schema::dropIfExists('student_suspensions');
        Schema::dropIfExists('student_violations');
    }
};
