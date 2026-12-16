<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_class_histories', function (Blueprint $table) {
            $table->text('reason')->nullable()->after('placement_method');
        });
    }

    public function down(): void
    {
        Schema::table('student_class_histories', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
    }
};
