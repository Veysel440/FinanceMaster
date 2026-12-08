<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aylık özetin gönderildiği (kullanıcı, ay) çiftleri. Komut yeniden
 * çalışsa ya da iş yeniden denense de özet ikinci kez gitmez (ADR 0023).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_summary_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->timestamp('created_at')->useCurrent()->index();

            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_summary_deliveries');
    }
};
