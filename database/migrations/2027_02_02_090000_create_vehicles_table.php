<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Araçlar ve son günleri (ADR 0089). MTV günleri saklanmaz, yıldan hesaplanır; maliyet bağlı projeden okunur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Proje silinirse araç kalır, yalnızca maliyeti görünmez.
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->boolean('mtv')->default(true);
            $table->unsignedBigInteger('mtv_minor')->nullable();
            $table->date('mtv_paid_due')->nullable();
            $table->date('inspection_on')->nullable();
            $table->date('exhaust_on')->nullable();
            $table->date('insurance_on')->nullable();
            $table->date('casco_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
