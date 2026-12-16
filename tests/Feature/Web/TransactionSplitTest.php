<?php

namespace Tests\Feature\Web;

use App\Actions\Rules\SaveTransactionRule;
use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionSplit;
use App\Models\User;
use App\Repositories\BudgetRepository;
use App\Repositories\ReportRepository;
use App\Services\AccountService;
use App\Services\Export\TransactionExporter;
use App\Services\Insights\MonthOverview;
use App\Services\Insights\PeriodReport;
use App\Services\Insights\SpendingAnomalies;
use App\Services\Users\AccountEraser;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** İşlem bölme (ADR 0038): kurallar, toplamlar, listeler, dışa aktarma, yetki. */
class TransactionSplitTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    /** @var array<string, Category> */
    private array $cat = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '5000']);
        foreach (['Market', 'Temizlik', 'Giyim'] as $name) {
            $this->cat[$name] = Category::factory()->create(['user_id' => $this->user->id, 'name' => $name]);
        }
    }

    /**
     * @param  list<array{0: string, 1: string}>  $splits
     * @return array<string, mixed>
     */
    private function body(string $amount = '1000', array $splits = [['Temizlik', '200']], array $extra = []): array
    {
        return [
            'account_id' => $this->account->id, 'category_id' => $this->cat['Market']->id, 'type' => 'expense',
            'amount' => $amount, 'date' => '2026-12-10', 'description' => 'Migros',
            'splits' => array_map(fn ($s) => ['category_id' => $this->cat[$s[0]]->id, 'amount' => $s[1]], $splits), ...$extra,
        ];
    }

    private function make(string $amount = '1000', array $splits = [['Temizlik', '200']], array $extra = []): Transaction
    {
        $this->actingAs($this->user)->post('/transactions', $this->body($amount, $splits, $extra) + [SubmitOnce::FIELD => Str::random(40)])
            ->assertSessionHasNoErrors()->assertRedirect('/transactions');

        return Transaction::latest('id')->firstOrFail();
    }

    /** @return array<int, int> */
    private function shares(Transaction $t): array
    {
        return TransactionSplit::where('transaction_id', $t->id)->orderBy('category_id')->pluck('amount_minor', 'category_id')->all();
    }

    public function test_form_saves_shares_and_ignores_blank_rows(): void
    {
        $body = $this->body('1.000,50', [['Temizlik', '200,25'], ['Giyim', '1.00']]);
        $body['splits'][] = ['category_id' => '', 'amount' => ''];
        $this->actingAs($this->user)->post('/transactions', $body + [SubmitOnce::FIELD => Str::random(40)])->assertSessionHasNoErrors();

        $t = Transaction::firstOrFail();
        $this->assertSame(100050, $t->amount->minor);
        $this->assertSame([$this->cat['Temizlik']->id => 20025, $this->cat['Giyim']->id => 100], $this->shares($t));
        $this->assertSame('transaction.split', AuditLog::latest('id')->value('action'));
    }

    /** @return array<string, array{0: string, 1: list<array{0: string, 1: string}>, 2: string}> */
    public static function invalid(): array
    {
        return [
            'tutara eşit' => ['1000', [['Temizlik', '600'], ['Giyim', '400']], 'splits'],
            'tutarı aşıyor' => ['1000', [['Temizlik', '1000,01']], 'splits'],
            'aynı kategori iki kez' => ['1000', [['Temizlik', '10'], ['Temizlik', '20']], 'splits.1.category_id'],
            'ana kategori pay olamaz' => ['1000', [['Market', '10']], 'category_id'],
            'sıfır' => ['1000', [['Temizlik', '0']], 'splits.0.amount'],
            'eksi' => ['1000', [['Temizlik', '-5']], 'splits.0.amount'],
            'üç ondalık' => ['1000', [['Temizlik', '1,2345']], 'splits.0.amount'],
            'boş tutar' => ['1000', [['Temizlik', '']], 'splits.0.amount'],
        ];
    }

    /** @param  list<array{0: string, 1: string}>  $splits */
    #[DataProvider('invalid')]
    public function test_invalid_shares_write_nothing(string $amount, array $splits, string $field): void
    {
        $this->actingAs($this->user)->from('/transactions/yeni')
            ->post('/transactions', $this->body($amount, $splits) + [SubmitOnce::FIELD => Str::random(40)])
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, TransactionSplit::count());
        $this->assertSame(0, AuditLog::where('subject_type', 'transaction')->count());
        $this->get('/transactions/yeni')->assertOk();
    }

    public function test_malformed_input_is_rejected_without_error_page(): void
    {
        foreach (['metin', [['category_id' => ['x'], 'amount' => ['y']]], ['a', 'b'], [['category_id' => '9999999999999999999', 'amount' => '5']]] as $splits) {
            $response = $this->actingAs($this->user)->from('/transactions/yeni')
                ->post('/transactions', ['splits' => $splits, SubmitOnce::FIELD => Str::random(40)] + $this->body());
            $this->assertLessThan(500, $response->getStatusCode());
            $this->get('/transactions/yeni')->assertOk();
        }
        $this->assertSame(0, TransactionSplit::count());
    }

    public function test_other_users_category_is_refused(): void
    {
        $theirs = Category::factory()->create(['user_id' => User::factory()->create()->id]);
        $body = $this->body();
        $body['splits'][0]['category_id'] = $theirs->id;
        $this->actingAs($this->user)->post('/transactions', $body + [SubmitOnce::FIELD => Str::random(40)])->assertSessionHasErrors('splits');
        $this->assertSame(0, Transaction::count());
    }

    public function test_edit_replaces_keeps_and_clears_shares(): void
    {
        $t = $this->make();
        $this->get("/transactions/{$t->id}/duzenle")->assertOk()->assertSee('value="200,00"', false);

        $this->put("/transactions/{$t->id}", $this->body('1000', [['Giyim', '300']]))->assertSessionHasNoErrors();
        $this->assertSame([$this->cat['Giyim']->id => 30000], $this->shares($t));

        // Alan hiç gelmezse (eski istemci) paylar korunur.
        $body = $this->body('900');
        unset($body['splits']);
        $this->put("/transactions/{$t->id}", $body)->assertSessionHasNoErrors();
        $this->assertSame([$this->cat['Giyim']->id => 30000], $this->shares($t));

        // Tutar payların altına düşürülemez, ana kategori paylardan biri olamaz.
        $this->put("/transactions/{$t->id}", ['amount' => '300'] + $body)->assertSessionHasErrors('amount');
        $this->put("/transactions/{$t->id}", ['category_id' => $this->cat['Giyim']->id] + $body)->assertSessionHasErrors('category_id');
        $this->assertSame(90000, $t->refresh()->amount->minor);

        $this->put("/transactions/{$t->id}", ['splits' => ''] + $body)->assertSessionHasNoErrors();
        $this->assertSame([], $this->shares($t));
    }

    public function test_category_totals_move_but_grand_totals_do_not(): void
    {
        $this->make('1000', [['Temizlik', '200'], ['Giyim', '50,50']]);
        $this->make('400', []);
        $this->make('300', [], ['category_id' => $this->cat['Temizlik']->id]);
        $expected = ['Market' => 114950, 'Temizlik' => 50000, 'Giyim' => 5050];

        $month = app(MonthOverview::class)->for($this->user->id, 'TRY');
        $this->assertSame(170000, $month['expense']);
        $this->assertEquals($expected, array_column($month['categories'], 'minor', 'name'));

        $report = PeriodReport::build($this->user->id, 'TRY', PeriodReport::window('month', BusinessDate::today()));
        $this->assertSame(170000, $report['totals']['expense']);
        $this->assertEquals($expected, array_column($report['categories'], 'minor', 'name'));

        $api = app(ReportRepository::class)->getCategoryBreakdown($this->user->id, 'TRY', 'monthly');
        $this->assertEquals(['Market' => 1149.5, 'Temizlik' => 500.0, 'Giyim' => 50.5], array_column($api, 'total', 'category'));

        $budgets = app(BudgetRepository::class);
        foreach ($expected as $name => $minor) {
            $this->assertSame($minor, $budgets->getSpentMinor($this->user->id, $this->cat[$name]->id, '2026-12-01', 'TRY'), $name);
        }
        $this->assertSame(0, $budgets->getSpentMinor($this->user->id, $this->cat['Giyim']->id, '2026-11-01', 'TRY'));
        $this->assertSame(330000, app(AccountService::class)->balanceOf($this->account)->minor);
    }

    /** Rastgele paylarla: kategori toplamları her yerde tek tek toplananla aynı. */
    public function test_random_splits_match_a_naive_sum(): void
    {
        mt_srand(7);
        $names = array_keys($this->cat);
        $naive = [];
        for ($i = 0; $i < 60; $i++) {
            $order = $names;
            shuffle($order);
            $total = mt_rand(300, 99999);
            $t = Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->cat[$order[0]]->id, 'type' => 'expense', 'amount' => bcdiv((string) $total, '100', 2), 'date' => '2026-12-'.str_pad((string) mt_rand(1, 16), 2, '0', STR_PAD_LEFT)]);
            $left = $total;
            foreach (array_slice($order, 1, mt_rand(0, 2)) as $name) {
                $part = mt_rand(1, intdiv($left, 2));
                DB::table('transaction_splits')->insert(['user_id' => $this->user->id, 'transaction_id' => $t->id, 'category_id' => $this->cat[$name]->id, 'amount_minor' => $part]);
                $naive[$name] = ($naive[$name] ?? 0) + $part;
                $left -= $part;
            }
            $naive[$order[0]] = ($naive[$order[0]] ?? 0) + $left;
        }

        $month = app(MonthOverview::class)->for($this->user->id, 'TRY');
        $this->assertEquals($naive, array_column($month['categories'], 'minor', 'name'));
        $this->assertSame(array_sum($naive), $month['expense']);
        $budgets = array_map(fn (string $n) => Budget::create(['user_id' => $this->user->id, 'category_id' => $this->cat[$n]->id, 'month' => '2026-12-01', 'amount' => '100', 'currency' => 'TRY']), array_combine($names, $names));
        $spent = app(BudgetRepository::class)->getSpentMinorForBudgets($this->user->id, $budgets);
        foreach ($budgets as $name => $budget) {
            $this->assertSame($naive[$name], $spent[$budget->id]);
            $this->assertSame($naive[$name], app(BudgetRepository::class)->getSpentMinor($this->user->id, $this->cat[$name]->id, '2026-12-01', 'TRY'));
        }
        $file = [];
        foreach (app(TransactionExporter::class)->rows($this->user->id, [], 1000) as $row) {
            $file[$row->category] = ($file[$row->category] ?? 0) - $row->amountMinor;
        }
        $this->assertEquals($naive, $file);
    }

    public function test_share_triggers_the_budget_of_its_own_category(): void
    {
        $budget = Budget::create(['user_id' => $this->user->id, 'category_id' => $this->cat['Temizlik']->id, 'month' => '2026-12-01', 'amount' => '100', 'currency' => 'TRY']);
        $main = Budget::create(['user_id' => $this->user->id, 'category_id' => $this->cat['Market']->id, 'month' => '2026-12-01', 'amount' => '900', 'currency' => 'TRY']);
        $this->make('850', [['Temizlik', '200']]);

        $this->assertTrue(BudgetAlert::where('budget_id', $budget->id)->exists());
        // Markete düşen 650, bütçenin %80'ine varmaz; tamamı sayılsaydı uyarı çıkardı.
        $this->assertFalse(BudgetAlert::where('budget_id', $main->id)->exists());
    }

    public function test_list_filters_and_search_find_the_share(): void
    {
        $this->make();
        $this->make('77', [], ['description' => 'Bakkal']);
        $this->get('/transactions?kategori='.$this->cat['Temizlik']->id)->assertOk()->assertSee('Migros')->assertSee('200,00')->assertDontSee('Bakkal');
        $this->get('/transactions?q=temiz')->assertSee('Migros')->assertDontSee('Bakkal');
        $this->get('/transactions?kategori='.$this->cat['Giyim']->id)->assertDontSee('Migros');
        $this->get('/')->assertOk()->assertSee('+1 kategori');
    }

    public function test_errors_name_the_field_readably(): void
    {
        $this->actingAs($this->user)->from('/transactions/yeni')
            ->post('/transactions', $this->body('1000', [['Temizlik', '']]) + [SubmitOnce::FIELD => Str::random(40)]);
        $this->get('/transactions/yeni')->assertOk()->assertSee('pay tutarı')->assertDontSee('splits.0')->assertSee('Temizlik');
    }

    public function test_another_users_shares_never_affect_totals_or_filters(): void
    {
        $shared = Category::factory()->create(['user_id' => null, 'is_default' => true, 'name' => 'Ortak']);
        $this->cat['Ortak'] = $shared;
        $this->make('1000', [['Ortak', '400']]);
        $other = User::factory()->create(['currency' => 'TRY']);
        Transaction::factory()->create(['user_id' => $other->id, 'category_id' => $shared->id, 'type' => 'expense', 'amount' => '50', 'date' => '2026-12-10', 'description' => 'Baska kayit']);

        $month = app(MonthOverview::class)->for($other->id, 'TRY');
        $this->assertEquals(['Ortak' => 5000], array_column($month['categories'], 'minor', 'name'));
        $this->assertSame(5000, app(BudgetRepository::class)->getSpentMinor($other->id, $shared->id, '2026-12-01', 'TRY'));
        $this->actingAs($other)->get('/transactions?kategori='.$shared->id)->assertSee('Baska kayit')->assertDontSee('Migros');
        $this->get('/transactions?q=ortak')->assertSee('Baska kayit')->assertDontSee('Migros');
    }

    public function test_privacy_mode_hides_shares_in_the_list(): void
    {
        $this->make('1000', [['Temizlik', '234,56']]);
        $this->get('/transactions')->assertSee('234,56');
        $this->withCookie('privacy', 'on')->get('/transactions')->assertSee('Temizlik')->assertDontSee('234,56');
    }

    public function test_rule_does_not_recategorize_a_split_transaction(): void
    {
        $split = $this->make();
        $plain = $this->make('50', []);
        $rule = app(SaveTransactionRule::class)->create($this->user->id, ['pattern' => 'Migros', 'match_type' => 'contains', 'name' => 'Migros', 'category_id' => $this->cat['Temizlik']->id]);
        app(SaveTransactionRule::class)->apply($rule, false);
        $this->assertSame($this->cat['Market']->id, $split->refresh()->category_id);
        $this->assertSame($this->cat['Temizlik']->id, $plain->refresh()->category_id);
    }

    public function test_unusual_share_is_flagged_once_with_its_own_amount(): void
    {
        for ($d = 1; $d <= 10; $d++) {
            $this->make('100', [], ['category_id' => $this->cat['Giyim']->id, 'date' => sprintf('2026-11-%02d', $d)]);
            $this->make('1000', [], ['date' => sprintf('2026-11-%02d', $d)]);
        }
        app(SpendingAnomalies::class)->scan();
        $this->travel(10)->minutes();
        app(SpendingAnomalies::class)->scan();
        $this->assertSame(0, DB::table('spending_alerts')->count());

        $t = $this->make('6000', [['Giyim', '5000']]);
        $this->travel(10)->minutes();
        app(SpendingAnomalies::class)->scan();
        $this->assertEquals([(object) ['transaction_id' => $t->id, 'amount_minor' => 500000]], DB::table('spending_alerts')->get(['transaction_id', 'amount_minor'])->all());
    }

    public function test_export_writes_one_row_per_share_and_never_half_a_transaction(): void
    {
        $this->make('1000', [['Temizlik', '200']], ['date' => '2026-12-01']);
        $this->make('500', [['Giyim', '100']]);
        $exporter = app(TransactionExporter::class);
        $this->assertSame(4, $exporter->count($this->user->id, []));
        $rows = iterator_to_array($exporter->rows($this->user->id, [], 10), false);
        $this->assertSame([['Market', -80000], ['Temizlik', -20000], ['Market', -40000], ['Giyim', -10000]], array_map(fn ($r) => [$r->category, $r->amountMinor], $rows));
        $this->assertCount(2, iterator_to_array($exporter->rows($this->user->id, [], 3), false));
    }

    public function test_api_reads_and_writes_shares(): void
    {
        $this->actingAs($this->user, 'sanctum');
        $res = $this->postJson('/api/v1/transactions', $this->body('1000', [['Temizlik', '200.5']]))->assertCreated()
            ->assertJsonPath('data.splits', [['category_id' => $this->cat['Temizlik']->id, 'category' => 'Temizlik', 'amount' => '200.50']]);
        $id = $res->json('data.id');
        $this->putJson("/api/v1/transactions/{$id}", $this->body('1000', [['Giyim', '1000']]))->assertStatus(422)->assertJsonValidationErrors('splits');
        $this->putJson("/api/v1/transactions/{$id}", ['splits' => null] + $this->body())->assertOk()->assertJsonPath('data.splits', []);
        $this->getJson('/api/v1/transactions')->assertOk()->assertJsonPath('data.0.splits', []);
    }

    public function test_deleting_and_erasing(): void
    {
        $t = $this->make();
        $this->assertTrue($this->cat['Temizlik']->user_id === $this->user->id);
        $this->delete('/categories/'.$this->cat['Temizlik']->id)->assertSessionHasErrors('category');
        $this->delete("/transactions/{$t->id}");
        $this->assertSame(0, TransactionSplit::count());
        $this->assertEquals([$this->cat['Temizlik']->id => 20000], AuditLog::where('action', 'transaction.deleted')->firstOrFail()->before['splits']);

        $this->make();
        app(AccountEraser::class)->erase($this->user);
        $this->assertSame(0, TransactionSplit::count());
    }
}
