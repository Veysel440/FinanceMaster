<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use App\Services\Cards\CardOverview;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** ADR 0073 göçü: var olan kartın hiçbir ekstresi değişmez, geçmişi olan kartta geri alma durur. */
class CardCycleMigrationTest extends TestCase
{
    use DatabaseTruncation;

    private Migration $migration;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 10:00:00');
        $this->migration = require database_path('migrations/2027_01_22_090000_create_card_cycles_table.php');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    protected function tearDown(): void
    {
        // Yarıda kalan test sonrakilere eski şemayı bırakmasın.
        if (! Schema::hasTable('card_cycles') || ! Schema::hasColumn('accounts', 'due_shift')) {
            DB::table('accounts')->delete();
            $this->migration->up();
        }
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $data */
    private function card(array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => null, ...$data]);
    }

    public function test_existing_cards_keep_every_statement(): void
    {
        $card = $this->card();
        $this->card(['statement_day' => null]);
        Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank']);
        DB::table('accounts')->update(['created_at' => '2025-03-04 08:00:00']);
        // Kuralın başladığı gün yalnızca iç nesnededir; ekranda ve API'de yoktur.
        $overview = fn () => array_map(fn (array $c) => array_diff_key($c, ['cycle' => 1]), app(CardOverview::class)->forUser($this->user->id)['cards']);
        $before = $overview();

        $this->migration->down();
        $this->assertFalse(Schema::hasColumn('accounts', 'due_shift'));
        $this->migration->up();

        $row = DB::table('card_cycles')->sole();
        $this->assertSame([$card->id, '2025-03-04', 15, 10, 'none'], [(int) $row->account_id, substr((string) $row->effective_from, 0, 10), (int) $row->statement_day, (int) $row->payment_due_days, $row->due_shift]);
        $this->assertSame($before, $overview());
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();

        // Göçten sonraki ilk değişiklik geçmişi korur.
        $card->refresh()->update(['statement_day' => 20]);
        $this->assertSame(2, $card->cardCycles()->count());
    }

    /** Yükseltmeden önceki denetim, göçü durduracak kartı kimliğiyle gösterir; göç düzeltilince geçer. */
    public function test_ledger_check_names_the_card_that_would_stop_the_migration(): void
    {
        $card = $this->card();
        $this->migration->down();
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();

        DB::table('accounts')->where('id', $card->id)->update(['statement_day' => 31]);
        $this->artisan('finance:ledger:check')->assertFailed()->expectsOutputToContain('card.settings')->run();
        try {
            $this->migration->up();
            $this->fail('Göç durmalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('hiçbir kayıt değişmedi', $e->getMessage());
        }

        DB::table('accounts')->where('id', $card->id)->update(['statement_day' => 15]);
        $this->migration->up();
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();
    }

    public function test_rollback_stops_when_settings_would_be_lost(): void
    {
        foreach ([['statement_day' => 31], ['due_shift' => 'after']] as $data) {
            $card = $this->card($data);
            try {
                $this->migration->down();
                $this->fail('Geri alma durmalıydı.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('hiçbir kayıt değişmedi', $e->getMessage());
            }
            $card->delete();
        }
        $this->assertTrue(Schema::hasTable('card_cycles'));
    }

    public function test_the_database_rejects_impossible_settings(): void
    {
        $id = $this->card()->id;
        foreach ([['accounts', 'id', ['statement_day' => 32]], ['accounts', 'id', ['due_shift' => 'once']], ['card_cycles', 'account_id', ['payment_due_days' => 0]]] as [$table, $key, $change]) {
            try {
                DB::table($table)->where($key, $id)->update($change);
                $this->fail("Kabul edildi: {$table} ".json_encode($change));
            } catch (QueryException $e) {
                $this->assertStringContainsString('settings', $e->getMessage());
            }
        }

        // Geçmişle bugünkü ayar ayrışırsa denetim komutu gösterir.
        DB::table('accounts')->where('id', $id)->update(['statement_day' => 9]);
        $this->artisan('finance:ledger:check')->expectsOutputToContain('card.cycle')->assertFailed();
    }
}
