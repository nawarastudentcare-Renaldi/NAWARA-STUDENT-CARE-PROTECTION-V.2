<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('story_conversation_id')
                ->constrained('story_conversations')
                ->restrictOnDelete();

            $table->foreignId('sender_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('message');

            $table->timestamp('read_at')->nullable();

            $table->timestamps();

            $table->index(['story_conversation_id', 'created_at']);
            $table->index(['sender_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_messages');
    }
};
