<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->unsignedSmallInteger('capacity')->default(40)->change();
        });

        // Apply the revised school-wide capacity to classes already created.
        DB::table('school_classes')->update(['capacity' => 40]);
    }

    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->unsignedSmallInteger('capacity')->default(35)->change();
        });

        DB::table('school_classes')->where('capacity', 40)->update(['capacity' => 35]);
    }
};
