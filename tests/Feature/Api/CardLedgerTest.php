<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Cards\CardLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/**
 * Kart defteri (önek toplamı + ikili arama) her pencerede doğrudan SQL
 * toplamıyla aynı sonucu vermeli: sınır günleri dahil, hareketsiz günler,
 * boş pencereler ve başka kartların hareketleri karışmadan.
 */
class CardLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_window_sums_match_direct_queries(): void
    {
        $rng = new Randomizer(new Mt19937(20261214));
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $bank = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '100000']);
        $cards = Account::factory()->count(3)->create(['user_id' => $user->id, 'type' => 'credit_card']);
        $base = CarbonImmutable::parse('2026-03-01');

        $rows = [];
        $transfers = [];
        for ($i = 0; $i < 400; $i++) {
            $card = $cards[$rng->getInt(0, 2)];
            $rows[] = [
                'user_id' => $user->id, 'account_id' => $card->id, 'category_id' => $category->id,
                'type' => $rng->getInt(0, 6) === 0 ? 'income' : 'expense', 'amount_minor' => $rng->getInt(1, 50000),
                'currency' => 'TRY', 'date' => $base->addDays($rng->getInt(0, 89))->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ];
            if ($i % 8 === 0) {
                $out = $i % 40 === 0; // Nakit avans: karttan bankaya.
                $transfers[] = [
                    'user_id' => $user->id, 'from_account_id' => $out ? $card->id : $bank->id, 'to_account_id' => $out ? $bank->id : $card->id,
                    'amount_minor' => $rng->getInt(100, 90000), 'currency' => 'TRY',
                    'date' => $base->addDays($rng->getInt(0, 89))->toDateString(), 'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        Transaction::insert($rows);
        Transfer::insert(array_map(fn (array $t) => [...$t, 'to_amount_minor' => $t['amount_minor'], 'to_currency' => 'TRY'], $transfers));

        $ledger = CardLedger::load($cards->modelKeys(), $base, $base->addDays(89));

        for ($k = 0; $k < 120; $k++) {
            $card = $cards[$rng->getInt(0, 2)];
            $a = $base->addDays($rng->getInt(0, 89));
            $b = $a->addDays($rng->getInt(-3, 40)); // Ters pencere de denenir.
            $range = [$a->toDateString(), $b->toDateString()];

            $expected = $b->lessThan($a) ? 0 : (int) Transaction::where('account_id', $card->id)->whereBetween('date', $range)
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE -amount_minor END), 0) as net")->value('net');
            $expectedPaid = $b->lessThan($a) ? 0 : (int) Transfer::where('to_account_id', $card->id)->whereBetween('date', $range)->sum('amount_minor');

            $this->assertSame($expected, $ledger->spent($card->id, $a, $b), "Harcama {$range[0]}–{$range[1]}");
            $expectedCharge = $b->lessThan($a) ? 0 : (int) Transaction::where('account_id', $card->id)->where('type', 'expense')->whereBetween('date', $range)->sum('amount_minor')
                + (int) Transfer::where('from_account_id', $card->id)->whereBetween('date', $range)->sum('amount_minor');
            $this->assertSame($expectedCharge, $ledger->charged($card->id, $a, $b), "Borçlandırma {$range[0]}–{$range[1]}");
            // Borçlandıran ve azaltan hareketler ayrıktır: farkları net değişimdir.
            $withdrawn = $b->lessThan($a) ? 0 : (int) Transfer::where('from_account_id', $card->id)->whereBetween('date', $range)->sum('amount_minor');
            $this->assertSame($expected + $withdrawn - $expectedPaid, $expectedCharge - $ledger->credited($card->id, $a, $b), "Alacak {$range[0]}–{$range[1]}");
            $this->assertSame($expectedPaid, $ledger->paid($card->id, $a, $b), "Ödeme {$range[0]}–{$range[1]}");
        }

        // Yüklenmemiş kart ve boş defter sıfır döner.
        $this->assertSame(0, $ledger->spent(999999, $base, $base->addDays(10)));
        $this->assertSame(0, CardLedger::load([], $base, $base)->spent($cards[0]->id, $base, $base));
    }
}
