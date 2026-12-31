<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kira beyanı hazırlığı (ADR 0091): evler, elle yazılan yıllık toplamlar ve istisna soruları. Vergi saklanmaz, hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_homes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // Kaynak silinirse ev kalır; kullanıcı yenisini seçer ya da toplamı yazar.
            $table->foreignId('recurring_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('share_part')->default(1);
            $table->unsignedSmallInteger('share_whole')->default(1);
            $table->timestamps();
        });
        Schema::create('rental_home_totals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_home_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
            $table->unique(['rental_home_id', 'year']);
        });
        Schema::create('rent_tax_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->boolean('business');
            $table->boolean('over_limit');
            $table->boolean('other_income');
            $table->timestamps();
            $table->unique(['user_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_tax_answers');
        Schema::dropIfExists('rental_home_totals');
        Schema::dropIfExists('rental_homes');
    }
};
