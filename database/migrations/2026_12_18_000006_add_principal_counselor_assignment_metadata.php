<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('formal_complaints', function (Blueprint $table) {
            $table->foreignId('assigned_by_user_id')->nullable()->after('assigned_to_user_id')
                ->constrained('users')->nullOnDelete();
            $table->text('assignment_reason')->nullable()->after('assigned_at');
        });
    }

    public function down(): void
    {
        Schema::table('formal_complaints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_by_user_id');
            $table->dropColumn('assignment_reason');
        });
    }
};
