<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('violation_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('category', 120)->unique();
            $table->text('description');
            $table->unsignedSmallInteger('points');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'category']);
        });

        Schema::table('student_violations', function (Blueprint $table) {
            $table->foreignId('violation_catalog_id')
                ->nullable()
                ->after('recorded_by_user_id')
                ->constrained('violation_catalog')
                ->restrictOnDelete();
            $table->text('student_response')->nullable();
            $table->timestamp('student_responded_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->index(['student_id', 'status', 'verified_at']);
        });

        // Existing active entries were the previously accepted records. Preserve
        // their point totals as verified legacy records during the transition.
        DB::table('student_violations')
            ->where('status', 'active')
            ->update([
                'status' => 'verified',
                'verified_by_user_id' => DB::raw('recorded_by_user_id'),
                'verified_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('student_violations', function (Blueprint $table) {
            $table->dropIndex(['student_id', 'status', 'verified_at']);
            $table->dropConstrainedForeignId('violation_catalog_id');
            $table->dropConstrainedForeignId('verified_by_user_id');
            $table->dropColumn([
                'student_response',
                'student_responded_at',
                'verified_at',
                'verification_note',
            ]);
        });

        Schema::dropIfExists('violation_catalog');
    }
};
