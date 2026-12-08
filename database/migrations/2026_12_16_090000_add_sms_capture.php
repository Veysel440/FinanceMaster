<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS ile kayıt (ADR 0021).
 *
 * - `accounts.card_last_four`: SMS'teki "****1234" bu alanla eşleşip hesabı seçer.
 * - `transactions.source`: kaydın nereden geldiği (elle, ekstre, SMS, tekrarlayan,
 *   taksit). Ekstre içe aktarma, SMS'ten gelen kayıtları ±1 gün farkla tanır.
 * - `sms_receipts`: kaydedilen SMS'in kullanıcıya özel HMAC izi. SMS metni saklanmaz;
 *   iz yalnızca aynı SMS'in ikinci kez yazılmasını önler. İşlem ya da plan
 *   silinince iz de silinir, SMS yeniden eklenebilir.
 * - `sms_patterns`: öğrenilmiş SMS kalıpları. Yalnızca kalıbın HMAC izi ve
 *   belirteç sıra numaraları saklanır; metin saklanmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->char('card_last_four', 4)->nullable()->after('credit_limit_minor');
            $table->index(['user_id', 'card_last_four']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('source', 12)->default('manual')->after('description');
        });

        // Mevcut kayıtların kaynağı bağlantılarından çıkarılır; geri kalanı elle sayılır.
        DB::table('transactions')->whereNotNull('recurring_rule_id')->update(['source' => 'recurring']);
        DB::table('transactions')->whereNotNull('installment_plan_id')->update(['source' => 'installment']);

        Schema::create('sms_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('digest', 64);
            $table->foreignId('transaction_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('installment_plan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'digest']);
        });

        Schema::create('sms_patterns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->string('class', 20);
            $table->json('roles');
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_patterns');
        Schema::dropIfExists('sms_receipts');
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'card_last_four']);
            $table->dropColumn('card_last_four');
        });
    }
};
