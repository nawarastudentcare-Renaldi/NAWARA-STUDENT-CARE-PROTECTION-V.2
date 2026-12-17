<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anti_bullying_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('declaration_version', 30);
            $table->longText('declaration_text');
            $table->string('class_name', 100)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->unique(['user_id', 'declaration_version']);
            $table->index(['declaration_version', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anti_bullying_declarations');
    }
};
