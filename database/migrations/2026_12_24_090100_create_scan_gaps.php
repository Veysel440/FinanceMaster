<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İmleçli taramanın atladığı kimlik aralıkları (ADR 0026). Kimliği alınıp
 * imleç geçtikten sonra commit edilen satır yalnızca bu aralıklara düşebilir;
 * aralıklar bir süre yeniden okunur. Geri alınan işlemler ve silinen satırlar
 * da aralık bırakır; kayıtlar kısa ömürlüdür.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_gaps', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->unsignedBigInteger('from_id');
            $table->unsignedBigInteger('to_id');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['name', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_gaps');
    }
};
