<?php

namespace Tests\Feature\Web;

use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Reconciliation\Reconciliations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Banka hesap mutabakatı: karşılaştırma, tamamlama, sapma, yetki, gizlilik. */
class ReconciliationPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '1000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function tx(string $amount, string $day = '2026-12-10', string $type = 'expense', string $note = 'Alışveriş', ?Account $account = null): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => ($account ?? $this->account)->id, 'category_id' => $this->category->id,
            'type' => $type, 'amount' => $amount, 'date' => $day, 'description' => $note,
        ]);
    }

    private function transfer(Account $from, Account $to, string $amount): Transfer
    {
        return Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => Money::of($amount, Currency::TRY), 'date' => '2026-12-10']);
    }

    private function url(string $tail = '', ?Account $account = null): string
    {
        return '/accounts/'.($account ?? $this->account)->id.'/mutabakat'.$tail;
    }

    private function send(string $method, string $tail = '', array $data = [], ?Account $account = null): TestResponse
    {
        if (in_array($data['action'] ?? null, ['record', 'opening'], true) && ! array_key_exists('gap', $data)) {
            $open = $this->service()->open($account ?? $this->account);
            $data['gap'] = $open === null ? 0 : $this->service()->bookBalance(($account ?? $this->account)->fresh(), $open->statement_on->toDateString()) - $open->bank_balance_minor;
        }

        return $this->actingAs($this->user)->from($this->url('', $account))->call($method, $this->url($tail, $account), $data);
    }

    private function start(string $amount, string $day = '2026-12-16', array $more = [], ?Account $account = null): TestResponse
    {
        return $this->send('POST', '', ['amount' => $amount, 'statement_on' => $day, ...$more], $account);
    }

    private function page(?Account $account = null): TestResponse
    {
        return $this->actingAs($this->user)->get($this->url('', $account))->assertOk();
    }

    private function service(): Reconciliations
    {
        return app(Reconciliations::class);
    }

    private function drift(): int
    {
        $account = $this->account->fresh();

        return $this->service()->drift($account, $this->service()->last($account));
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get($this->url())->assertRedirect('/login');
    }

    public function test_first_visit_asks_for_the_bank_balance(): void
    {
        $this->page()->assertSee('henüz mutabakat yapılmadı')->assertSee('Bankadaki bakiye')->assertDontSee('Geçmiş mutabakatlar');
    }

    public function test_equal_balance_completes_at_once(): void
    {
        $this->tx('250');
        $this->start('750,00')->assertRedirect($this->url())->assertSessionHas('status', 'Tutuyor. Mutabakat tamamlandı.');

        $done = Reconciliation::sole();
        $this->assertNotNull($done->completed_at);
        $this->assertSame([75000, 0, '2026-12-16'], [$done->bank_balance_minor, $done->adjustment_minor, $done->statement_on->toDateString()]);
        $this->page()->assertSee('16 Aralık 2026 sonunda kayıtların tutuyordu.');
        $this->actingAs($this->user)->get('/accounts')->assertSee('Son mutabakat: 16 Ara 2026');
    }

    public function test_gap_is_shown_with_its_explanation_and_closed_by_pending(): void
    {
        $this->tx('100', '2026-12-01');
        $late = $this->tx('45.90', '2026-12-15', note: 'Kahve');
        $this->start('900,00')->assertSessionMissing('status');

        $this->page()->assertSee('₺854,10')->assertSee('Bu hareket bankaya henüz yansımamış olabilir.')->assertSee('Eksik geliri ekle');

        $this->send('POST', '/tamamla', ['action' => 'match'])->assertSessionHasErrors('form');
        $this->assertNull(Reconciliation::sole()->completed_at);
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['t'.$late->id]])->assertSessionHasNoErrors();

        $this->assertNotNull(Reconciliation::sole()->completed_at);
        $this->assertSame(0, $this->drift());
        $this->page()->assertSee('1 hareket beklemede bırakılmıştı.')->assertSee('Kahve');
        $this->assertSame(2, Transaction::count());
    }

    public function test_balance_is_taken_at_the_end_of_the_chosen_day(): void
    {
        $this->tx('100', '2026-12-10');
        $this->tx('200', '2026-12-11');
        $this->start('900', '2026-12-10')->assertSessionHas('status');
    }

    public function test_transfer_has_a_separate_side_per_account(): void
    {
        $other = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Birikim', 'type' => 'savings', 'currency' => 'TRY', 'opening_balance' => '0']);
        $move = $this->transfer($this->account, $other, '300');

        $this->start('700')->assertSessionHas('status');
        $this->start('0', account: $other);
        $this->page($other)->assertSee('← Maaş');
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['r'.$move->id]], $other)->assertSessionHasNoErrors();

        $this->assertSame(0, $this->drift());
        $last = $this->service()->last($other);
        $this->assertSame(0, $this->service()->drift($other, $last));
        $this->assertSame(['r'.$move->id], $this->service()->pendingKeys($last));
    }

    public function test_card_debt_is_entered_as_a_positive_number(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'currency' => 'TRY', 'opening_balance' => '0']);
        $this->tx('1250.50', account: $card);
        $this->start('1.250,50', account: $card)->assertSessionHas('status');
        $this->assertSame(-125050, Reconciliation::sole()->bank_balance_minor);

        // Kartta fazla para: işaret ters döner.
        $this->tx('2000', type: 'income', account: $card);
        $this->start('749,50', more: ['opposite' => '1'], account: $card)->assertSessionHas('status');
    }

    public function test_overdrawn_account_matches_with_the_checkbox(): void
    {
        $this->tx('1200');
        $this->start('200', more: ['opposite' => '1'])->assertSessionHas('status');
        $this->assertSame(-20000, Reconciliation::sole()->bank_balance_minor);
    }

    public function test_adjustment_record_closes_the_gap(): void
    {
        $this->tx('100');
        $this->start('850,25');
        $this->send('POST', '/tamamla', ['action' => 'record'])->assertSessionHasNoErrors();

        $row = Transaction::with('category')->latest('id')->first();
        $this->assertSame(['expense', '49.75', 'Mutabakat düzeltmesi', 'Bakiye düzeltmesi'], [$row->type, $row->amount->toDecimal(), $row->description, $row->category->name]);
        $this->assertSame(-4975, Reconciliation::sole()->adjustment_minor);
        $this->assertSame(0, $this->drift());
        $this->assertTrue(AuditLog::where('action', 'transaction.created')->where('subject_id', $row->id)->exists());
        $this->assertSame(85025, app(AccountService::class)->balanceOf($this->account)->minor);
        $this->page()->assertSee('düzeltme -₺49,75');
    }

    public function test_adjustment_covers_only_what_pending_items_leave(): void
    {
        $late = $this->tx('100');
        $this->start('1.010');
        $this->send('POST', '/tamamla', ['action' => 'record', 'pending' => ['t'.$late->id]])->assertSessionHasNoErrors();
        $row = Transaction::latest('id')->first();
        $this->assertSame(['income', '10.00'], [$row->type, $row->amount->toDecimal()]);
        $this->assertSame(0, $this->drift());
    }

    public function test_opening_balance_can_be_fixed_only_the_first_time(): void
    {
        $this->start('1.200');
        $this->send('POST', '/tamamla', ['action' => 'opening'])->assertSessionHasNoErrors();
        $this->assertSame(120000, $this->account->fresh()->opening_balance->minor);
        $this->assertSame(0, $this->drift());
        $this->assertSame(0, Transaction::count());

        $this->start('1.300');
        $this->page()->assertDontSee('Açılış bakiyesini düzelt');
        $this->send('POST', '/tamamla', ['action' => 'opening'])->assertSessionHasErrors('form');
        $this->assertSame(120000, $this->account->fresh()->opening_balance->minor);
    }

    public function test_second_round_lists_only_what_is_new(): void
    {
        $this->tx('100', '2026-12-01', note: 'Eski kayıt');
        $this->start('900', '2026-12-05');
        $this->tx('10', '2026-12-03', note: 'Geç yazılan');
        $this->tx('20', '2026-12-12', note: 'Yeni kayıt');
        $this->assertSame(0, $this->drift());

        $this->start('800');
        $this->page()->assertSee('Geç yazılan')->assertSee('Yeni kayıt')->assertDontSee('Eski kayıt');
    }

    /** @return iterable<string, array{string, int}> */
    public static function changes(): iterable
    {
        yield 'tutar' => ['amount', -5000];
        yield 'silme' => ['delete', 10000];
        yield 'gün' => ['date', 10000];
        yield 'açılış' => ['opening', 30000];
    }

    #[DataProvider('changes')]
    public function test_later_change_of_a_confirmed_record_is_reported(string $change, int $drift): void
    {
        $row = $this->tx('100', '2026-12-01', note: 'Fatura');
        $this->start('900', '2026-12-10')->assertSessionHas('status');
        $this->travel(1)->hours();
        match ($change) {
            'amount' => app(UpdateTransaction::class)->handle($row, ['amount' => '150']),
            'date' => app(UpdateTransaction::class)->handle($row, ['date' => '2026-12-14']),
            'delete' => app(DeleteTransaction::class)->handle($row),
            default => app(AccountService::class)->update($this->account, ['opening_balance' => '1300']),
        };

        $this->assertSame($drift, $this->drift());
        $page = $this->page()->assertSee('Onayladığın kayıtlar sonradan değişmiş');
        $change === 'opening' ? $page->assertSee('açılış bakiyesi değişti') : $page->assertSee('Fatura');
    }

    public function test_note_change_is_not_drift(): void
    {
        $row = $this->tx('100', '2026-12-01');
        $this->start('900');
        $this->travel(1)->hours();
        app(UpdateTransaction::class)->handle($row, ['description' => 'Başka not']);
        $this->assertSame(0, $this->drift());
        $this->page()->assertDontSee('sonradan değişmiş');
    }

    public function test_changing_a_pending_item_is_not_drift(): void
    {
        $late = $this->tx('50');
        $this->start('1000');
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['t'.$late->id]]);
        app(UpdateTransaction::class)->handle($late, ['amount' => '60']);
        $this->assertSame(0, $this->drift());
        app(DeleteTransaction::class)->handle($late);
        $this->assertSame(0, $this->drift());
        $this->assertSame(0, DB::table('reconciliation_pending')->count());
    }

    public function test_same_day_is_replaced_and_earlier_day_is_refused(): void
    {
        $this->start('1000', '2026-12-10');
        $this->start('1000', '2026-12-10');
        $this->assertSame(1, Reconciliation::count());
        $this->start('1000', '2026-12-09')->assertSessionHasErrors('statement_on');
    }

    public function test_only_one_runs_per_account(): void
    {
        $this->start('5');
        $this->start('6');
        $this->assertSame(600, Reconciliation::sole()->bank_balance_minor);
    }

    public function test_undo_removes_only_the_last_or_running_one(): void
    {
        $this->start('1000', '2026-12-01');
        $this->start('1000', '2026-12-05');
        [$first, $second] = Reconciliation::orderBy('id')->get()->all();

        $this->send('DELETE', '/'.$first->id)->assertNotFound();
        $this->send('DELETE', '/'.$second->id)->assertSessionHas('status');
        $this->assertSame([$first->id], Reconciliation::pluck('id')->all());

        $this->start('7');
        $this->send('DELETE', '/'.$this->service()->open($this->account)->id)->assertSessionHas('status');
        $this->assertSame([$first->id], Reconciliation::pluck('id')->all());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidStart(): iterable
    {
        yield 'boş' => [['amount' => ''], 'amount'];
        yield 'eksi' => [['amount' => '-5'], 'amount'];
        yield 'dört ondalık' => [['amount' => '1,2345'], 'amount'];
        yield 'dizi' => [['amount' => ['1']], 'amount'];
        yield 'çok büyük' => [['amount' => '1000000000'], 'amount'];
        yield 'yarın' => [['statement_on' => '2026-12-17'], 'statement_on'];
        yield 'çok eski' => [['statement_on' => '1999-12-31'], 'statement_on'];
        yield 'bozuk gün' => [['statement_on' => '2026-02-31'], 'statement_on'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidStart')]
    public function test_invalid_start_is_refused(array $data, string $field): void
    {
        $this->send('POST', '', ['amount' => '10', 'statement_on' => '2026-12-16', ...$data])->assertSessionHasErrors($field);
        $this->assertSame(0, Reconciliation::count());
    }

    public function test_invalid_completion_is_refused(): void
    {
        $this->start('10');
        $this->send('POST', '/tamamla', [])->assertSessionHasErrors('action');
        $this->send('POST', '/tamamla', ['action' => 'sil'])->assertSessionHasErrors('action');
        foreach (['x1', 't0', 't1 OR 1=1', 't', ['t1']] as $bad) {
            $this->send('POST', '/tamamla', ['action' => 'record', 'pending' => [$bad]])->assertSessionHasErrors();
        }
        $tooMany = array_map(fn (int $i) => 't'.$i, range(1, Reconciliations::MAX_PENDING + 1));
        $this->send('POST', '/tamamla', ['action' => 'record', 'pending' => $tooMany])->assertSessionHasErrors('pending');
        $this->assertSame(0, Transaction::count());
        $this->assertNull(Reconciliation::sole()->completed_at);
    }

    public function test_completion_without_a_running_one_is_refused(): void
    {
        $this->send('POST', '/tamamla', ['action' => 'record'])->assertSessionHasErrors('form');
        $this->assertSame(0, Transaction::count());
    }

    public function test_movements_of_another_account_do_not_count_as_pending(): void
    {
        $other = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '0']);
        $foreign = $this->tx('10', account: $other);
        $this->start('1.010');
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['t'.$foreign->id]])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('reconciliation_pending')->count());
    }

    public function test_others_and_archived_accounts_look_missing(): void
    {
        $theirs = Account::factory()->create(['currency' => 'TRY', 'opening_balance' => '0']);
        $done = $this->service()->start($theirs, '2026-12-16', 0);
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'archived_at' => now()]);

        foreach ([$theirs, $archived] as $account) {
            $this->actingAs($this->user)->get($this->url('', $account))->assertNotFound();
            $this->start('0', account: $account)->assertNotFound();
            $this->send('POST', '/tamamla', ['action' => 'record'], $account)->assertNotFound();
            $this->send('DELETE', '/'.$done->id, [], $account)->assertNotFound();
        }
        // Başkasının mutabakatı kendi hesabım üzerinden de silinemez.
        $this->send('DELETE', '/'.$done->id)->assertNotFound();
        $this->assertSame(1, Reconciliation::count());
    }

    public function test_cash_has_no_pending_items(): void
    {
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'cash', 'currency' => 'TRY', 'opening_balance' => '500']);
        $this->tx('50', account: $cash);
        $this->start('500', account: $cash);
        $this->page($cash)->assertSee('Elinde')->assertDontSee('Bankada')->assertDontSee('bankaya')->assertDontSee('name="pending[]"', false);
        $this->actingAs($this->user)->get('/accounts')->assertSee('Mutabakat sürüyor');
    }

    public function test_adding_or_editing_a_record_returns_here(): void
    {
        $row = $this->tx('10');
        $data = ['account_id' => $this->account->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '5,00', 'date' => '2026-12-10', 'mutabakat' => (string) $this->account->id];
        $this->actingAs($this->user)->get('/transactions/yeni?mutabakat='.$this->account->id)->assertOk()->assertSee('name="mutabakat" value="'.$this->account->id.'"', false);
        $this->post('/transactions', [SubmitOnce::FIELD => Str::random(40), ...$data])->assertRedirect($this->url());
        $this->put('/transactions/'.$row->id, $data)->assertRedirect($this->url());
        // Sayı olmayan değer hiçbir yere yönlendirmez.
        $this->put('/transactions/'.$row->id, ['mutabakat' => 'https://kotu.example'] + $data)->assertRedirect('/transactions');
        $this->put('/transactions/'.$row->id, array_diff_key($data, ['mutabakat' => 1]))->assertRedirect('/transactions');
    }

    public function test_names_are_escaped(): void
    {
        $this->account->update(['name' => '<script>a</script>']);
        $this->tx('10', note: '<img src=x onerror=alert(1)>');
        $this->start('5');
        $this->page()->assertDontSee('<script>a</script>', false)->assertDontSee('<img src=x', false)->assertSee('&lt;img src=x', false);
    }

    public function test_privacy_mode_hides_every_amount(): void
    {
        $this->tx('123.45');
        $this->start('543,21');
        $this->withCookie('privacy', 'on');
        $this->page()->assertSee('Gizlilik modu açık')->assertDontSee('123,45')->assertDontSee('876,55')->assertDontSee('543,21')
            ->assertDontSee('data-gap', false)->assertDontSee('data-book', false)->assertDontSee('data-minor', false);
    }

    public function test_accounts_page_links_to_reconciliation_in_words(): void
    {
        $link = fn (string $text) => $text.'<span class="sr-only">: Maaş</span>';
        $this->actingAs($this->user)->get('/accounts')->assertOk()->assertSee($link('Mutabakat yap'), false)->assertDontSee('Son mutabakat');

        $this->start('900');
        $this->get('/accounts')->assertSee($link('Mutabakat sürüyor'), false)->assertDontSee('Mutabakat yap');
    }

    public function test_page_carries_the_note_for_items_marked_as_not_at_the_bank(): void
    {
        $this->tx('100');
        $this->start('1000');
        $this->page()->assertSee('data-book="90000"', false)->assertSee('Onlar çıkınca kayıtların :book.');
    }

    public function test_query_count_does_not_grow_with_movements(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->tx('1');
        $this->start('5');
        $count();
        $few = $count();
        for ($i = 0; $i < 40; $i++) {
            $this->tx('3.10', '2026-12-0'.($i % 9 + 1));
        }
        $this->assertSame($few, $count());
    }

    /** @return list<array<string, mixed>> */
    private function bulk(int $count, string $day): array
    {
        return array_fill(0, $count, ['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount_minor' => 100, 'currency' => 'TRY', 'date' => $day, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_item_left_pending_survives_the_list_limit(): void
    {
        $cheque = $this->tx('50', '2026-11-01', note: 'Çek');
        $this->start('1000', '2026-11-30');
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['t'.$cheque->id]]);
        DB::table('transactions')->insert($this->bulk(Reconciliations::MAX_MOVEMENTS + 5, '2026-12-05'));

        $this->start('695');
        $this->page()->assertSee('hâlâ bankaya yansımamış')->assertSee('value="t'.$cheque->id.'"', false);
        $this->send('POST', '/tamamla', ['action' => 'match', 'pending' => ['t'.$cheque->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->drift());
    }

    public function test_adjustment_is_refused_when_records_changed_meanwhile(): void
    {
        $this->start('950');
        $this->page()->assertSee('name="gap" value="5000"', false);
        $this->tx('700', note: 'SMS');
        foreach (['record', 'opening'] as $fix) {
            $this->send('POST', '/tamamla', ['action' => $fix, 'gap' => 5000])->assertSessionHasErrors('form');
        }
        $this->send('POST', '/tamamla', ['action' => 'record', 'gap' => null])->assertSessionHasErrors('gap');
        $this->assertSame(1, Transaction::count());
        $this->assertSame(100000, $this->account->fresh()->opening_balance->minor);
        $this->assertNull(Reconciliation::sole()->completed_at);
    }

    public function test_adjustment_above_the_amount_limit_is_refused(): void
    {
        $this->account->update(['opening_balance' => '999999999.99']);
        $this->start('999999999,99', more: ['opposite' => '1']);
        $this->send('POST', '/tamamla', ['action' => 'record'])->assertSessionHasErrors('form');
        $this->assertSame(0, Transaction::count());
    }

    public function test_array_input_and_huge_numbers_do_not_break_the_page(): void
    {
        $this->send('POST', '', ['amount' => ['x'], 'statement_on' => '2026-12-16'])->assertSessionHasErrors('amount');
        $this->page();
        foreach (['/accounts/99999999999999999999/mutabakat', '/transactions/99999999999999999999/duzenle', '/net-worth/99999999999999999999'] as $url) {
            $this->actingAs($this->user)->get($url)->assertNotFound();
        }
    }

    public function test_list_is_limited_but_the_balance_is_not(): void
    {
        $rows = $this->bulk(Reconciliations::MAX_MOVEMENTS + 20, '2026-12-01');
        DB::table('transactions')->insert($rows);
        $this->assertCount(Reconciliations::MAX_MOVEMENTS, $this->service()->movements($this->account, '2026-12-16'));
        $this->assertSame(100000 - 100 * count($rows), $this->service()->bookBalance($this->account, '2026-12-16'));
        $this->start('1');
        $this->page()->assertSee('Yalnızca en yeni 300 hareket');
    }

    public function test_english_page(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->tx('10');
        $this->start('1000');
        $this->page()->assertSee('Reconcile Maaş')->assertSee('may not have reached the bank yet')->assertDontSee('reconcile.');
    }
}
