<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('counselor_staff_profile_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->string('topic', 150);
            $table->text('details');
            $table->dateTime('preferred_at')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('response_note')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
            $table->index(['counselor_staff_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_requests');
    }
};