<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Düzenli ödeme ve kategori kuralı işlemi projeye bağlar (ADR 0067). Proje silinince kural durur, bağı kalkar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
        });
        Schema::table('transaction_rules', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->dropForeign(['project_id']));
        Schema::table('recurring_rules', fn (Blueprint $table) => $table->dropColumn('project_id'));
        Schema::table('transaction_rules', fn (Blueprint $table) => $table->dropForeign(['project_id']));
        Schema::table('transaction_rules', fn (Blueprint $table) => $table->dropColumn('project_id'));
    }
};
