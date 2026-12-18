<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_parent_summons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->date('summons_date');
            $table->string('purpose', 500);
            $table->text('meeting_outcome')->nullable();
            $table->text('follow_up')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'summons_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_parent_summons');
    }
};
