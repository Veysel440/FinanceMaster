<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hisse bölümü yalnızca izlemedir (ADR 0081): alış, satış, bölünme, fiyat ve seviye tabloları kalkar.
 * Demo dışında bir kullanıcının kaydı varsa göç durur ve hiçbir şey silinmez.
 */
return new class extends Migration
{
    private const TABLES = ['stock_trades', 'stock_events', 'stock_prices', 'stock_levels'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (DB::table($table)->whereNotIn('user_id', DB::table('users')->where('is_demo', true)->select('id'))->exists()) {
                throw new RuntimeException("Göç durduruldu, hiçbir kayıt değişmedi: {$table} tablosunda kullanıcı kaydı var. Önceki sürümde verini dışa aktar, hisse kayıtlarını sil ve göçü yeniden çalıştır.");
            }
        }
        // Eski göçün geri alınması demo kayıtlarının transferlerini de siler.
        $this->old('2027_01_26_090000_create_stock_levels_table')->down();
        $this->old('2027_01_25_090000_create_stock_trades_tables')->down();
    }

    public function down(): void
    {
        $this->old('2027_01_25_090000_create_stock_trades_tables')->up();
        $this->old('2027_01_26_090000_create_stock_levels_table')->up();
    }

    private function old(string $name): Migration
    {
        return require database_path("migrations/{$name}.php");
    }
};
