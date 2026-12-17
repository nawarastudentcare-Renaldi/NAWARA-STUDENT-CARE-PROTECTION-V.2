<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_identity_disclosure_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_conversation_id')->constrained('story_conversations')->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('pending');
            $table->text('reason');
            $table->string('document_path');
            $table->string('document_original_name', 255);
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['story_conversation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_identity_disclosure_requests');
    }
};
