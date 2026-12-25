<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BIST hisseleri, bütün kullanıcılar için ortak (ADR 0077). Hisseyi kodu değil
 * figi'si tanımlar: kod değişse de satır aynı kalır. `live_code` yalnızca etkin
 * hissede doludur; borsadan çıkanda ve kodunu devredende boştur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            // Boşsa hisseyi bir kullanıcı eklemiştir; liste bulunca dolar.
            $table->string('figi', 12)->charset('ascii')->collation('ascii_bin')->nullable()->unique();
            $table->string('code', 6)->charset('ascii')->collation('ascii_bin');
            $table->string('live_code', 6)->charset('ascii')->collation('ascii_bin')->nullable()->unique();
            $table->string('name', 64)->nullable();
            $table->string('kind', 8)->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocks');
    }
};
