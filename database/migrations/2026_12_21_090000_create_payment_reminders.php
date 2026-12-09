<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ödeme hatırlatıcısı (ADR 0024).
 *
 * users.payment_reminder_days: son ödemeden kaç gün önce haber verilir; 0 kapalı.
 * payment_reminders: hatırlatılan her ödemenin defteri. (kullanıcı, tür,
 * kaynak, tarih) benzersizdir: aynı ödeme için ikinci bildirim gitmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('payment_reminder_days')->default(3)->after('locale');
        });

        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedBigInteger('ref_id');
            $table->date('due_on');
            $table->timestamp('created_at')->useCurrent()->index();
            $table->unique(['user_id', 'kind', 'ref_id', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reminders');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('payment_reminder_days');
        });
    }
};
