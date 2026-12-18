<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Borç ve alacaklar (ADR 0043). Kalan borç, faiz oranı ve faiz payı
 * saklanmaz; plandan ve ödemelerden hesaplanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('person', 80);
            $table->string('direction', 8);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('opened_on');
            $table->date('due_on')->nullable();
            $table->string('note', 120)->nullable();
            // Bağlı transfer tek başına silinemez: borç ile hesap ayrışmasın.
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('personal_debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personal_debt_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->date('paid_on');
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['personal_debt_id', 'paid_on']);
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->char('currency', 3);
            $table->unsignedBigInteger('principal_minor');
            $table->date('opened_on');
            // Net varlıkta elle izlenen bir borcun yerine geçtiyse: o günden önce o kalem sayılır.
            $table->date('counted_from')->nullable();

            // Geçerli ödeme planı; ara ödemeyle değişir.
            $table->unsignedBigInteger('plan_principal_minor');
            $table->unsignedBigInteger('installment_minor');
            $table->unsignedBigInteger('last_installment_minor');
            $table->unsignedSmallInteger('installment_count');
            $table->unsignedSmallInteger('paid_count')->default(0);
            // Plan değişmeden önce ödenmiş taksitler; numaralama kesilmesin.
            $table->unsignedSmallInteger('paid_earlier')->default(0);
            $table->date('first_due_on');
            $table->date('next_due_on')->nullable()->index();
            $table->date('closed_on')->nullable();

            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('loan_id')->nullable()->after('installment_number')->constrained()->nullOnDelete();
        });

        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            // Ara ödeme ve erken kapamada boştur.
            $table->unsignedSmallInteger('number')->nullable();
            $table->date('paid_on');
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedBigInteger('interest_minor');
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            // Ara ödeme geri alınabilsin diye önceki plan.
            $table->json('plan_before')->nullable();
            $table->timestamps();

            // Aynı taksit iki kez yazılmaz.
            $table->unique(['loan_id', 'number']);
            $table->index(['loan_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        $transfers = [
            ...DB::table('personal_debts')->whereNotNull('transfer_id')->pluck('transfer_id'),
            ...DB::table('personal_debt_payments')->whereNotNull('transfer_id')->pluck('transfer_id'),
            ...DB::table('loans')->whereNotNull('transfer_id')->pluck('transfer_id'),
            ...DB::table('loan_payments')->whereNotNull('transfer_id')->pluck('transfer_id'),
        ];
        Schema::dropIfExists('loan_payments');
        Schema::table('transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_id'));
        Schema::dropIfExists('loans');
        Schema::dropIfExists('personal_debt_payments');
        Schema::dropIfExists('personal_debts');
        // Karşı ucu boş transfer, borç kaydı olmadan anlamsızdır.
        foreach (array_chunk($transfers, 500) as $ids) {
            DB::table('transfers')->whereIn('id', $ids)->delete();
        }
    }
};
