<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('nis', 30)->unique();
            $table->string('gender', 20);
            $table->date('date_of_birth')->nullable();
            $table->string('program', 20);
            $table->string('enrollment_status', 20)->default('active');

            $table->timestamps();

            $table->index(['program', 'enrollment_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
