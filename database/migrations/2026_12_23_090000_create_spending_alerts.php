<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Olağandışı harcama uyarısı (ADR 0026): kullanıcı ayarı, işlem başına bir
 * uyarı ve taramanın nerede kaldığını tutan imleç.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('spending_alerts')->default(true)->after('payment_reminder_days');
        });

        Schema::create('spending_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // İşlem silinirse uyarı da gider; bir işlem en çok bir kez uyarılır.
            $table->foreignId('transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('typical_minor');   // kategorinin ortanca harcaması
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('scan_cursors', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('last_id')->default(0);
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_cursors');
        Schema::dropIfExists('spending_alerts');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('spending_alerts');
        });
    }
};
