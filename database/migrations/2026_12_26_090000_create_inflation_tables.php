<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kişisel enflasyon (ADR 0028).
 *
 * - cpi_rates: resmî TÜFE'nin grup ve ay başına aylık yüzde değişimi. Endeks
 *   seviyesi değil oran saklanır; baz değişiminde oranlar kesintisiz zincirlenir.
 * - category_cpi_groups: kullanıcının kategori → TÜFE grubu eşleştirmesi.
 *   Varsayılan kategoriler ortak olduğu için kategori tablosuna yazılmaz.
 * - inflation_notices: aylık bildirimin kullanıcı ve ay başına tekilliği.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpi_rates', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32);
            $table->date('period');
            $table->decimal('monthly_change', 8, 4);
            $table->string('source', 8);
            $table->timestamps();

            $table->unique(['group', 'period']);
            $table->index('period');
        });

        Schema::create('category_cpi_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('cpi_group', 32);
            $table->timestamps();

            $table->unique(['user_id', 'category_id']);
        });

        Schema::create('inflation_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->timestamp('created_at')->useCurrent()->index();

            $table->unique(['user_id', 'period']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('inflation_notifications')->default(true)->after('recurring_suggestions');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('inflation_notifications');
        });
        Schema::dropIfExists('inflation_notices');
        Schema::dropIfExists('category_cpi_groups');
        Schema::dropIfExists('cpi_rates');
    }
};
