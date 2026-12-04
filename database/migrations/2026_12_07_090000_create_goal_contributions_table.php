<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hedefe ayrılan (artı) ya da hedeften geri alınan (eksi) tutarlar.
     * Hedefin biriken tutarı artık elle yazılmaz; katkıların toplamıdır.
     * goals.current_amount_minor bu toplamın, katkıyla aynı DB işleminde
     * güncellenen önbelleğidir.
     */
    public function up(): void
    {
        Schema::create('goal_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('date');
            $table->string('note', 255)->nullable();
            /** Hedef açılırken girilen "şimdiye kadar biriken"; aylık birikim hızına sayılmaz. */
            $table->boolean('is_opening')->default(false);
            $table->timestamps();

            $table->index(['goal_id', 'date']);
        });

        // Elle girilmiş birikim, hedefin açılış katkısı olur; toplam değişmez.
        $now = now();
        DB::table('goals')->where('current_amount_minor', '!=', 0)->orderBy('id')->each(function ($goal) use ($now) {
            DB::table('goal_contributions')->insert([
                'goal_id' => $goal->id,
                'user_id' => $goal->user_id,
                'amount_minor' => $goal->current_amount_minor,
                'currency' => $goal->currency,
                'date' => substr((string) ($goal->created_at ?? $now), 0, 10),
                'note' => null,
                'is_opening' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_contributions');
    }
};
