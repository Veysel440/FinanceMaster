<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Proje bütçesi (ADR 0068): süreli projede toplam, süren projede aylık tutar; son verilen uyarı aynı satırda tutulur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedBigInteger('budget_minor')->nullable()->after('ends_on');
            $table->char('budget_currency', 3)->nullable()->after('budget_minor');
            $table->unsignedTinyInteger('budget_alert_level')->default(0)->after('budget_currency');
            $table->char('budget_alert_month', 7)->nullable()->after('budget_alert_level');
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['budget_minor', 'budget_currency', 'budget_alert_level', 'budget_alert_month']));
    }
};
