<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('story_identity_settings', function (Blueprint $table) {
            $table->foreignId('authorized_admin_user_id')->nullable()
                ->after('code_hash')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('story_identity_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('authorized_admin_user_id');
        });
    }
};
