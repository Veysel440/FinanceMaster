<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hedefe otomatik birikim (ADR 0025): hedef başına bir plan ve her ay için
 * bir çalışma kaydı. (plan, ay) benzersizdir: bir ay iki kez ayrılamaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_autosaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mode', 8);                          // fixed | percent
            $table->unsignedBigInteger('amount_minor')->nullable(); // fixed
            $table->unsignedSmallInteger('percent_bp')->nullable();  // percent; 1 = %0,01
            $table->unsignedTinyInteger('day');                 // 1–28
            $table->foreignId('from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->date('next_run_on');
            $table->char('last_period', 7)->nullable();         // en son çalıştığı ay (YYYY-MM)
            $table->string('last_status', 24)->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamps();

            // Günlük seçim: vadeli planlar dizinden, kullanıcı kimliğiyle birlikte (satıra inmeden).
            $table->index(['paused_at', 'next_run_on', 'user_id']);
        });

        Schema::create('goal_autosave_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_autosave_id')->constrained()->cascadeOnDelete();
            $table->char('period', 7);
            $table->string('status', 24);
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->foreignId('goal_contribution_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained()->nullOnDelete();
            $table->date('ran_on');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['goal_autosave_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_autosave_runs');
        Schema::dropIfExists('goal_autosaves');
    }
};
