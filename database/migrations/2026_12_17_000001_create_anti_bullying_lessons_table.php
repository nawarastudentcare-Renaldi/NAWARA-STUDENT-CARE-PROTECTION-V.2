<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anti_bullying_lessons', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->string('category', 60);
            $table->string('target_grade', 20)->default('all');
            $table->longText('content');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'target_grade', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anti_bullying_lessons');
    }
};
