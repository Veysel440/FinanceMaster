<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maaş gününe göre bütçe (ADR 0039). Varsayılan değerler takvim ayıdır:
 * var olan kullanıcılar için hiçbir toplam değişmez. Dönemler saklanmaz,
 * kuraldan hesaplanır; yalnızca elle kaydırılan başlangıçlar tabloda durur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('budget_start_day')->default(1)->after('locale');
            $table->string('budget_start_shift', 6)->default('none')->after('budget_start_day');
        });

        Schema::create('budget_period_starts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->date('starts_on');

            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_period_starts');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['budget_start_day', 'budget_start_shift']);
        });
    }
};
