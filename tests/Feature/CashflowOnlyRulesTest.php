<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Demo\DemoData;
use App\Services\Planning\CashflowForecast;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Senaryoların kullandığı toplu okuma, tam tahminle aynı sonucu vermeli. */
class CashflowOnlyRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_totals_give_the_same_forecast(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        app(DemoData::class)->populate($user);
        // İleri tarihli işlemler: aynı güne birden çok, iki tür.
        foreach (DB::table('transactions')->where('user_id', $user->id)->whereNull('recurring_rule_id')->whereNull('installment_plan_id')->limit(40)->pluck('id') as $i => $id) {
            DB::table('transactions')->where('id', $id)->update(['date' => BusinessDate::today()->addDays(1 + $i % 7)->toDateString()]);
        }

        $full = app(CashflowForecast::class)->forecast($user->id, 180);
        $rules = app(CashflowForecast::class)->forecast($user->id, 180, onlyRules: true);

        $this->assertNotEmpty(array_filter($full[0]['items'], fn (array $i) => $i['source'] === 'transaction'));
        foreach ($full as $n => $forecast) {
            $expected = array_values(array_filter($forecast['items'], fn (array $i) => $i['rule_id'] !== null));
            $this->assertSame($expected, $rules[$n]['items']);
            unset($forecast['items']);
            $this->assertSame($forecast, array_diff_key($rules[$n], ['items' => 1]));
        }
    }
}
