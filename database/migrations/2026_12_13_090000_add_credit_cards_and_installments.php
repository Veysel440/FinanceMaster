<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kredi kartı ayarları ve taksitli alışverişler (ADR 0018).
     *
     * Taksitler önceden borç olarak yazılmaz: her taksit düştüğü ekstre
     * tarihinde gider işlemi olarak yazılır. (plan, taksit no) tekildir;
     * aynı taksit iki kez yazılamaz.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            /** Hesap kesim günü (1–28); yalnızca kredi kartında. */
            $table->unsignedTinyInteger('statement_day')->nullable()->after('opening_balance_minor');
            /** Son ödeme günü: kesimden kaç gün sonra. */
            $table->unsignedTinyInteger('payment_due_days')->nullable()->after('statement_day');
            $table->bigInteger('credit_limit_minor')->nullable()->after('payment_due_days');
        });

        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('description', 200)->nullable();
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->unsignedTinyInteger('installment_count');
            $table->date('purchase_date');
            /**
             * Alışverişin düştüğü ekstrenin kesim tarihi. 2. taksit bundan bir
             * ay sonra, 3. iki ay sonra yazılır. Kartın kesim günü sonradan
             * değişse de planın takvimi değişmez. Kesim günü yoksa null:
             * taksitler alışveriş gününün aylık yıldönümlerinde yazılır.
             */
            $table->date('anchor_on')->nullable();
            /** Yazılmış (ya da plan açılmadan önce ekstreye yansımış) taksit sayısı. */
            $table->unsignedTinyInteger('posted_count')->default(0);
            /** Sıradaki taksitin tarihi; plan bittiyse ya da iptal edildiyse null. */
            $table->date('next_charge_on')->nullable();
            $table->enum('status', ['active', 'completed', 'cancelled'])->default('active');
            $table->timestamps();

            $table->index(['status', 'next_charge_on']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('installment_plan_id')->nullable()->after('recurring_occurrence_on')
                ->constrained('installment_plans')->nullOnDelete();
            /** Kaçıncı taksit (1'den başlar). */
            $table->unsignedTinyInteger('installment_number')->nullable()->after('installment_plan_id');

            $table->unique(['installment_plan_id', 'installment_number']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['installment_plan_id', 'installment_number']);
            $table->dropConstrainedForeignId('installment_plan_id');
            $table->dropColumn('installment_number');
        });

        Schema::dropIfExists('installment_plans');

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['statement_day', 'payment_due_days', 'credit_limit_minor']);
        });
    }
};
