<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kullanıcının abonelik hakkında yazdıkları (ADR 0063); tutar ve takvim kuralda kalır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_rule_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('usage', 10)->nullable();
            $table->string('importance', 10)->nullable();
            $table->date('trial_ends_on')->nullable();
            $table->unsignedBigInteger('alternative_minor')->nullable();
            $table->string('alternative_period', 10)->nullable();
            $table->date('cancelled_on')->nullable();
            $table->date('restarted_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_details');
    }
};
