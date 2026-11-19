<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('staff_profile_id')
                ->constrained('staff_profiles')
                ->restrictOnDelete();

            $table->foreignId('staff_position_id')
                ->constrained('staff_positions')
                ->restrictOnDelete();

            $table->foreignId('assigned_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['staff_profile_id', 'end_date']);
            $table->index(['staff_position_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_assignments');
    }
};
