<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formal_complaint_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('formal_complaint_id')->constrained('formal_complaints')->restrictOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->restrictOnDelete();
            $table->text('message');
            $table->timestamps();

            $table->index(['formal_complaint_id', 'created_at']);
            $table->index(['sender_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formal_complaint_messages');
    }
};
