<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_identity_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_conversation_id')->constrained('story_conversations')->restrictOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('case_reference', 80);
            $table->string('violation_type', 160);
            $table->text('incident_summary');
            $table->text('justification');
            $table->string('document_path');
            $table->string('document_original_name', 255);
            $table->string('status', 30)->default('pending');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['story_conversation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_identity_requests');
    }
};
