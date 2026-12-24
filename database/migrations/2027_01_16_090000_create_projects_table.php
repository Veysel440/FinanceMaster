<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Projeler (ADR 0066): kategorilere dağılan giderleri tek amaç altında toplar. Proje silinince işlem durur, bağı kalkar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 10);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->after('loan_id');
            $table->index(['project_id', 'date']);
            $table->foreign('project_id')->references('id')->on('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->dropForeign(['project_id']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(['project_id', 'date']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('project_id'));
        Schema::dropIfExists('projects');
    }
};
