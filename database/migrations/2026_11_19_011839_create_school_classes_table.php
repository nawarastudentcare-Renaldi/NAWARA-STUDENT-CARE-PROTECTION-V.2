<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('academic_year_id')
                ->constrained('academic_years')
                ->restrictOnDelete();

            $table->string('name', 50);
            $table->string('grade_level', 5);
            $table->string('program', 20);
            $table->unsignedSmallInteger('capacity')->default(32);
            $table->string('status', 20)->default('active');

            $table->timestamps();

            $table->unique(
                ['academic_year_id', 'name'],
                'school_classes_year_name_unique'
            );

            $table->index(['grade_level', 'program']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_classes');
    }
};
