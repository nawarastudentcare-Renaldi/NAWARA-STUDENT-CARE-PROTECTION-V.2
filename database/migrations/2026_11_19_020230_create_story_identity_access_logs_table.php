<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('story_identity_access_logs')) {
            Schema::table('story_identity_access_logs', function (Blueprint $table) {
                $table->index(
                    ['story_conversation_id', 'accessed_at'],
                    'story_identity_access_logs_conv_accessed_idx'
                );

                $table->index(
                    ['accessed_by_user_id', 'accessed_at'],
                    'story_identity_access_logs_user_accessed_idx'
                );
            });

            return;
        }

        Schema::create('story_identity_access_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('story_conversation_id')
                ->constrained('story_conversations')
                ->restrictOnDelete();

            $table->foreignId('accessed_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('reason');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accessed_at');
            $table->timestamps();

            $table->index(
                ['story_conversation_id', 'accessed_at'],
                'story_identity_access_logs_conv_accessed_idx'
            );

            $table->index(
                ['accessed_by_user_id', 'accessed_at'],
                'story_identity_access_logs_user_accessed_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_identity_access_logs');
    }
};
