<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finansal içgörüler (ADR 0062). Metin saklanmaz: tür ve sayılar saklanır,
 * metin gösterilirken kullanıcının dilinde kurulur. (tür, konu, dönem) tekildir:
 * aynı dönemde aynı içgörü ikinci kez oluşmaz, gizlenen geri gelmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('subject', 24)->default('');
            $table->string('period', 10);
            $table->string('severity', 8);
            $table->unsignedSmallInteger('priority');
            $table->char('currency', 3);
            $table->bigInteger('amount_minor')->nullable();
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->date('snoozed_until')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'type', 'subject', 'period']);
            $table->index(['user_id', 'resolved_at', 'priority']);
            $table->index('updated_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->json('muted_insights')->nullable()->after('inflation_notifications');
            $table->date('insights_refreshed_on')->nullable()->after('muted_insights');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['muted_insights', 'insights_refreshed_on']));
        Schema::dropIfExists('financial_insights');
    }
};
