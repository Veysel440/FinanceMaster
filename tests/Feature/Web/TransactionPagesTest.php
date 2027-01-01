<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\View\LedgerDays;
use App\View\MoneyInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** İşlem defteri: liste, filtreler, kayıt fişi, düzeltme, silme. */
class TransactionPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    /** @param array<string, mixed> $attributes */
    private function entry(array $attributes = []): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '10', 'date' => '2026-12-01', 'description' => 'Kayıt', ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function submit(array $data = [], ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/transactions/yeni')->post('/transactions', [
            '_once' => $token ?? Str::random(40),
            'account_id' => $this->account->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1.250,50', 'date' => '2026-12-10', 'description' => 'Haftalık alışveriş',
            ...$data,
        ]);
    }

    // --- Liste ---

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/transactions')->assertRedirect('/login');
        $this->get('/transactions/yeni')->assertRedirect('/login');
    }

    public function test_ledger_groups_by_day_with_a_net_per_day(): void
    {
        $this->entry(['date' => '2026-12-05', 'amount' => '100', 'description' => 'Kira payı']);
        $this->entry(['date' => '2026-12-05', 'amount' => '30', 'type' => 'income', 'description' => 'İade']);
        $this->entry(['date' => '2026-12-04', 'amount' => '7.50', 'description' => 'Simit']);

        $html = $this->actingAs($this->user)->get('/transactions')->assertOk()
            ->assertSeeInOrder(['5 Aralık 2026', 'İade', 'Kira payı', '4 Aralık 2026', 'Simit'])
            ->getContent();
        // 5 Aralık: 30 − 100 = −70
        $this->assertStringContainsString('₺70,00', $html);
    }

    public function test_ledger_days_sum_per_currency_in_minor_units(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $rows = collect([
            $this->entry(['amount' => '0.10', 'type' => 'income']),
            $this->entry(['amount' => '0.20', 'type' => 'income']),
            $this->entry(['amount' => '5', 'account_id' => $usd->id]),
        ])->map->fresh();

        $days = LedgerDays::group($rows);

        $this->assertCount(1, $days);
        $this->assertSame(['TRY' => 30, 'USD' => -500], $days[0]['net']);
    }

    public function test_only_own_entries_are_listed(): void
    {
        $this->entry(['description' => 'Benim kaydım']);
        Transaction::factory()->create(['description' => 'Yabancı kayıt']);

        $this->actingAs($this->user)->get('/transactions')->assertOk()
            ->assertSee('Benim kaydım')->assertDontSee('Yabancı kayıt');
    }

    public function test_filters_live_in_the_address_and_are_applied(): void
    {
        $this->entry(['description' => 'Market alışverişi', 'date' => '2026-12-02']);
        $this->entry(['description' => 'Aralık maaşı', 'type' => 'income', 'date' => '2026-12-03']);
        $this->entry(['description' => 'Eski market', 'date' => '2026-10-01']);

        $this->actingAs($this->user)->get('/transactions?q=market&type=expense&from=2026-12-01')->assertOk()
            ->assertSee('Market alışverişi')->assertDontSee('Aralık maaşı')->assertDontSee('Eski market')
            ->assertSee('value="market"', false)
            ->assertSee(__('transactions.note.found', ['total' => 1]));
    }

    public function test_invalid_filters_are_ignored_instead_of_failing(): void
    {
        $this->entry(['description' => 'Görünür kayıt']);

        $this->actingAs($this->user)->get('/transactions?type=hack&from=dun&to=2027-01-01&hesap=abc&q[]=x')->assertOk()
            ->assertSee('Görünür kayıt');
        // "to", geçersiz "from" düşünce tek başına geçerlidir.
        $this->actingAs($this->user)->get('/transactions?from=2026-12-05&to=2026-12-01')->assertOk()
            ->assertDontSee('Görünür kayıt');
    }

    public function test_account_filter_shows_the_account_and_keeps_others_out(): void
    {
        $other = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Nakit']);
        $this->entry(['description' => 'Bankadan']);
        $this->entry(['description' => 'Nakitten', 'account_id' => $other->id]);

        $this->actingAs($this->user)->get('/transactions?hesap='.$this->account->id)->assertOk()
            ->assertSee('Bankadan')->assertDontSee('Nakitten')
            ->assertSee('<strong class="font-semibold text-ink">Banka</strong>', false);

        $foreign = Account::factory()->create(['name' => 'Gizli hesap']);
        $this->actingAs($this->user)->get('/transactions?hesap='.$foreign->id)->assertOk()->assertDontSee('Gizli hesap');
    }

    public function test_pagination_keeps_filters(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->entry(['description' => 'Kalem '.$i, 'date' => sprintf('2026-11-%02d', $i)]);
        }

        $this->actingAs($this->user)->get('/transactions?type=expense')->assertOk()
            ->assertSee('type=expense&amp;page=2', false)
            ->assertSee(__('transactions.pagination.pageOf', ['current' => 1, 'last' => 2]));
    }

    public function test_list_query_count_does_not_grow_with_entries(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/transactions')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->entry();
        $few = $count();
        for ($i = 0; $i < 9; $i++) {
            $category = Category::factory()->create(['user_id' => $this->user->id]);
            $account = Account::factory()->create(['user_id' => $this->user->id]);
            $this->entry(['category_id' => $category->id, 'account_id' => $account->id]);
        }

        $this->assertSame($few, $count());
    }

    public function test_user_text_is_escaped(): void
    {
        $this->entry(['description' => '<script>alert(1)</script>']);

        $this->actingAs($this->user)->get('/transactions')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    // --- Kayıt fişi ---

    public function test_create_form_preselects_from_the_address(): void
    {
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Nakit', 'currency' => 'USD']);

        $this->actingAs($this->user)->get('/transactions/yeni?hesap='.$cash->id.'&tur=income')->assertOk()
            ->assertSee('value="'.$cash->id.'" data-currency="USD" selected', false)
            ->assertSee('value="income" class="sr-only" checked', false)
            ->assertSee('name="_once"', false);
    }

    public function test_entry_is_saved_with_local_amount(): void
    {
        $this->submit()->assertRedirect('/transactions')->assertSessionHas('status', __('transactions.toast.added'));

        $tx = Transaction::firstOrFail();
        $this->assertSame(125050, $tx->amount->minor);
        $this->assertSame('TRY', $tx->currency);
        $this->assertSame('Haftalık alışveriş', $tx->description);
        $this->assertSame('2026-12-10', $tx->date->toDateString());
    }

    public function test_save_and_new_returns_to_the_form_with_account_and_type(): void
    {
        $this->submit(['another' => '1', 'type' => 'income'])
            ->assertRedirect(route('transactions.create', ['hesap' => $this->account->id, 'tur' => 'income']));
    }

    public function test_double_submit_records_once(): void
    {
        $token = Str::random(40);
        $this->submit([], $token)->assertRedirect('/transactions');
        $this->submit([], $token)->assertRedirect('/transactions')->assertSessionHas('status', __('web.forms.alreadySaved'));

        $this->assertSame(1, Transaction::count());
    }

    public function test_validation_errors_keep_input(): void
    {
        $this->submit(['amount' => '0', 'category_id' => ''])
            ->assertRedirect('/transactions/yeni')
            ->assertSessionHasErrors(['amount', 'category_id'])
            ->assertSessionHasInput('description', 'Haftalık alışveriş');
        $this->assertSame(0, Transaction::count());
    }

    public function test_foreign_account_and_category_are_rejected(): void
    {
        $this->submit(['account_id' => Account::factory()->create()->id])->assertSessionHasErrors('account_id');
        $this->submit(['category_id' => Category::factory()->create()->id])->assertSessionHasErrors('category_id');
        $this->assertSame(0, Transaction::count());
    }

    // --- Düzeltme ve silme ---

    public function test_edit_prefills_and_saves(): void
    {
        $tx = $this->entry(['amount' => '1250', 'description' => 'Eski']);

        $this->actingAs($this->user)->get('/transactions/'.$tx->id.'/duzenle')->assertOk()
            ->assertSee('value="1250,00"', false)->assertSee('value="Eski"', false)
            ->assertDontSee('name="_once"', false);

        $this->actingAs($this->user)->put('/transactions/'.$tx->id, [
            'account_id' => $this->account->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '99,90', 'date' => '2026-12-02', 'description' => 'Yeni',
        ])->assertRedirect('/transactions');

        $fresh = $tx->fresh();
        $this->assertSame(9990, $fresh->amount->minor);
        $this->assertSame('Yeni', $fresh->description);
    }

    public function test_someone_elses_entry_looks_missing(): void
    {
        $foreign = Transaction::factory()->create(['description' => 'Dokunulmaz']);

        $this->actingAs($this->user)->get('/transactions/'.$foreign->id.'/duzenle')->assertNotFound();
        $this->actingAs($this->user)->put('/transactions/'.$foreign->id, ['category_id' => $this->category->id, 'type' => 'income', 'amount' => '1', 'date' => '2026-12-01'])->assertNotFound();
        $this->actingAs($this->user)->delete('/transactions/'.$foreign->id)->assertNotFound();
        $this->assertSame('Dokunulmaz', $foreign->fresh()->description);
    }

    public function test_delete_removes_the_entry(): void
    {
        $tx = $this->entry();

        $this->actingAs($this->user)->from('/transactions')->delete('/transactions/'.$tx->id)
            ->assertRedirect('/transactions')->assertSessionHas('status', __('transactions.toast.deleted'));
        $this->assertModelMissing($tx);
    }

    public function test_installment_entries_keep_their_plan_fields(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000']);
        $this->actingAs($this->user)->postJson('/api/v1/installment-plans', [
            'account_id' => $card->id, 'category_id' => $this->category->id, 'amount' => '900',
            'installment_count' => 3, 'purchase_date' => now()->toDateString(), 'description' => 'Telefon',
        ])->assertCreated();
        $tx = Transaction::whereNotNull('installment_plan_id')->firstOrFail();
        $other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);

        $this->actingAs($this->user)->get('/transactions')->assertOk()->assertDontSee('action="'.route('transactions.destroy', $tx->id).'"', false);
        $this->actingAs($this->user)->from('/transactions')->delete('/transactions/'.$tx->id)->assertSessionHasErrors('form');
        $this->assertModelExists($tx);

        $page = $this->actingAs($this->user)->get('/transactions/'.$tx->id.'/duzenle')->assertOk();
        $page->assertSee(__('web.transactions.installmentLocked'));

        // Kilitli formun gönderdiği alanlar: kategori ve açıklama değişir, plan alanları aynı kalır.
        $this->actingAs($this->user)->put('/transactions/'.$tx->id, [
            'category_id' => $other->id, 'description' => 'Telefon (1/3)',
            'type' => $tx->type, 'amount' => MoneyInput::value($tx->amount->minor), 'date' => $tx->date->toDateString(),
        ])->assertRedirect('/transactions');
        $fresh = $tx->fresh();
        $this->assertSame($other->id, $fresh->category_id);
        $this->assertSame($tx->amount->minor, $fresh->amount->minor);

        // Tutarı değiştirmeye çalışan elle hazırlanmış istek reddedilir.
        $this->actingAs($this->user)->from('/transactions/'.$tx->id.'/duzenle')->put('/transactions/'.$tx->id, [
            'category_id' => $other->id, 'type' => $tx->type, 'amount' => '1', 'date' => $tx->date->toDateString(),
        ])->assertSessionHasErrors('form');
        $this->assertSame($tx->amount->minor, $tx->fresh()->amount->minor);
    }
}
