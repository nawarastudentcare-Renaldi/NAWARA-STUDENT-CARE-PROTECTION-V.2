<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_conversations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_id')
                ->constrained('students')
                ->restrictOnDelete();

            $table->foreignId('counselor_staff_profile_id')
                ->constrained('staff_profiles')
                ->restrictOnDelete();

            $table->boolean('is_anonymous')->default(false);

            $table->string('status', 30)->default('waiting_response');

            $table->timestamp('closed_at')->nullable();

            $table->text('closing_note')->nullable();

            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index(['counselor_staff_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_conversations');
    }
};
