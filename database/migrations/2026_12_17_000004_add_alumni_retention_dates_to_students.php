<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->timestamp('alumni_at')->nullable()->index();
            $table->timestamp('alumni_retention_expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['alumni_at']);
            $table->dropIndex(['alumni_retention_expires_at']);
            $table->dropColumn(['alumni_at', 'alumni_retention_expires_at']);
        });
    }
};
