<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anti_bullying_declaration_versions', function (Blueprint $table) {
            $table->id();
            $table->string('version', 30)->unique();
            $table->string('title', 180);
            $table->json('items');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });

        DB::table('anti_bullying_declaration_versions')->insert([
            'version' => '2026.1',
            'title' => 'Deklarasi Sahabat Anti-Bullying NAWARA',
            'items' => json_encode([
                'Menghormati dan menghargai setiap teman tanpa membeda-bedakan.',
                'Tidak melakukan perundungan, baik secara fisik, verbal, sosial, maupun digital.',
                'Tidak ikut menertawakan, mendukung, atau menyebarkan tindakan perundungan.',
                'Berani peduli dan membantu teman yang mengalami perundungan dengan cara yang aman.',
                'Melaporkan tindakan perundungan kepada Guru BK atau pihak sekolah.',
                'Menjaga lingkungan sekolah agar aman, nyaman, dan penuh persaudaraan.',
            ], JSON_UNESCAPED_UNICODE),
            'status' => 'published',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('anti_bullying_declaration_versions');
    }
};
