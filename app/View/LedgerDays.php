<?php

namespace App\View;

use App\Models\Transaction;
use Carbon\CarbonInterface;

/**
 * Sayfadaki işlemleri defter günlerine ayırır: her gün bir başlık ve o günün
 * para birimi başına neti (gelir − gider). Kayıtlar tarihe göre sıralı
 * geldiği için tek geçişte, ek sorgu olmadan gruplanır.
 *
 * Gün toplamı yalnızca bu sayfadaki kayıtlardan çıkar; gün iki sayfaya
 * bölünürse her sayfa kendi parçasını gösterir.
 */
final class LedgerDays
{
    /**
     * @param  iterable<Transaction>  $transactions  Tarihe göre sıralı.
     * @return list<array{date: CarbonInterface, items: list<Transaction>, net: array<string, int>}>
     */
    public static function group(iterable $transactions): array
    {
        $days = [];
        $lastKey = null;
        foreach ($transactions as $transaction) {
            $key = $transaction->date->toDateString();
            if ($key !== $lastKey) {
                $days[] = ['date' => $transaction->date, 'items' => [], 'net' => []];
                $lastKey = $key;
            }
            $i = array_key_last($days);
            $days[$i]['items'][] = $transaction;
            $currency = $transaction->amount->currency->value;
            $minor = $transaction->amount->minor;
            $days[$i]['net'][$currency] = ($days[$i]['net'][$currency] ?? 0) + ($transaction->type === 'income' ? $minor : -$minor);
        }

        return $days;
    }
}
