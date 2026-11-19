<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('employee_number', 30)->nullable()->unique();
            $table->string('gender', 20)->nullable();
            $table->string('phone', 25)->nullable();
            $table->date('join_date')->nullable();
            $table->string('employment_status', 20)->default('active');

            $table->timestamps();

            $table->index('employment_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_profiles');
    }
};
