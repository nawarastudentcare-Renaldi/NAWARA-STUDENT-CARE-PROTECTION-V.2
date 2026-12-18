<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('official_reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_number', 40)->unique();
            $table->char('report_hash', 64)->unique();
            $table->json('filters');
            $table->json('summary');
            $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->string('status', 30)->default('pending_approval');
            $table->timestamps();

            $table->index(['status', 'issued_at']);
            $table->index(['issued_by_user_id', 'issued_at']);
        });

        Schema::create('report_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('official_report_id')->constrained('official_reports')->restrictOnDelete();
            $table->foreignId('signer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('signer_role', 30);
            $table->char('report_hash', 64);
            $table->timestamp('signed_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->unique(['official_report_id', 'signer_role']);
            $table->unique(['official_report_id', 'signer_user_id']);
            $table->index(['signer_user_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_approvals');
        Schema::dropIfExists('official_reports');
    }
};
