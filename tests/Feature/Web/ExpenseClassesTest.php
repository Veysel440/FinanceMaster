<?php

namespace Tests\Feature\Web;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Insights\PeriodReport;
use App\Services\Insights\SpendingProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Gider sınıfları (ADR 0058): hesap, sayfa, API, kullanıcı ayrımı. */
class ExpenseClassesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $shared;

    private Category $rent;

    private Category $fun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id]);
        $this->shared = Category::create(['name' => 'Market', 'is_default' => true]);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->fun = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Eğlence']);
    }

    /** @param  array<string, mixed>  $data */
    private function spend(Category $category, string $amount, string $date = '2026-12-05', array $data = []): Transaction
    {
        return app(CreateTransaction::class)->handle($this->user->id, ['account_id' => $this->bank->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => $amount, 'date' => $date, ...$data]);
    }

    /** @return array<string, int> */
    private function classes(): array
    {
        return array_filter(app(SpendingProfile::class)->months($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))['2026-12']['classes']);
    }

    public function test_override_then_category_then_unclassified_and_splits_follow_their_own_category(): void
    {
        app(ExpenseClasses::class)->save($this->user->id, [$this->rent->id => 'mandatory_fixed', $this->shared->id => 'mandatory_variable']);
        $this->spend($this->rent, '1000');
        $this->spend($this->fun, '50');
        // 300'ün 100'ü Kira'ya, kalanı Market'e; işlemdeki seçim yalnızca Market'te kalan paya uygulanır.
        $this->spend($this->shared, '300', data: ['expense_class' => 'optional_variable', 'splits' => [['category_id' => $this->rent->id, 'amount' => '100']]]);
        $this->spend($this->rent, '7', data: ['type' => 'income', 'expense_class' => 'mandatory_fixed']);

        $this->assertSame(['mandatory_fixed' => 110000, 'optional_variable' => 20000, 'unclassified' => 5000], $this->classes());
        $this->assertSame(1, Transaction::whereNotNull('expense_class')->count(), 'Gelirde sınıf saklanmaz');
    }

    public function test_principal_transfers_and_other_currencies_are_not_consumption(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->spend($this->fun, '10');
        $this->spend($this->fun, '999', data: ['account_id' => $usd->id]);
        $loan = Loan::create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->rent->id, 'name' => 'Kredi', 'currency' => 'TRY',
            'principal_minor' => 100000, 'opened_on' => '2026-11-01', 'plan_principal_minor' => 100000, 'installment_minor' => 10000,
            'last_installment_minor' => 10000, 'installment_count' => 12, 'first_due_on' => '2026-12-01', 'next_due_on' => '2027-01-01',
        ]);
        DB::table('loan_payments')->insert(['loan_id' => $loan->id, 'number' => 1, 'paid_on' => '2026-12-01', 'principal_minor' => 8000, 'interest_minor' => 2000]);

        $month = app(SpendingProfile::class)->months($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'))['2026-12'];
        $this->assertSame([1000, 8000], [$month['expense'], $month['principal']]);
    }

    public function test_ratios_and_previous_period(): void
    {
        app(ExpenseClasses::class)->save($this->user->id, [$this->rent->id => 'mandatory_fixed', $this->fun->id => 'optional_variable']);
        $this->spend($this->rent, '600');
        $this->spend($this->fun, '200');
        $this->spend($this->fun, '100', '2026-11-05');
        $this->spend($this->fun, '9999', '2026-11-20'); // kıyas 1–10 Kasım
        $window = PeriodReport::window('month', CarbonImmutable::parse('2026-12-10'));

        $groups = SpendingProfile::groups(app(SpendingProfile::class)->compare($this->user->id, 'TRY', $window));
        $this->assertSame(['minor' => 60000, 'previous' => 0, 'share' => 75, 'of_income' => null, 'change' => null], $groups['mandatory']);
        $this->assertSame(['minor' => 20000, 'previous' => 10000, 'share' => 25, 'of_income' => null, 'change' => 100], $groups['optional']);
        $this->assertSame($groups['mandatory']['minor'], $groups['fixed']['minor']);

        $this->spend($this->rent, '2000', data: ['type' => 'income']);
        $this->assertSame(30, SpendingProfile::groups(app(SpendingProfile::class)->compare($this->user->id, 'TRY', $window))['mandatory']['of_income']);
    }

    public function test_page_previews_without_saving_then_saves_only_for_this_user(): void
    {
        $this->spend($this->rent, '1000');
        $before = Transaction::first()->getAttributes();
        $this->actingAs($this->user)->get('/expense-classes')->assertOk()
            ->assertSee(__('expenses.suggestion', ['class' => __('expenses.classes.mandatory_fixed')]))->assertDontSee(__('expenses.previewTitle'));

        $form = ['classes' => [$this->rent->id => '', $this->shared->id => 'optional_fixed', $this->fun->id => '']];
        $this->post('/expense-classes/onizleme?oneriler=1', $form)->assertOk()->assertSee(__('expenses.previewTitle'))->assertSee('₺1.000,00')
            ->assertSee('value="mandatory_fixed" selected', false)->assertSee('value="optional_fixed" selected', false);
        $this->assertDatabaseCount('category_expense_classes', 0);

        $this->put('/expense-classes', $form)->assertRedirect('/expense-classes')->assertSessionHas('status');
        $this->assertSame([$this->shared->id => 'optional_fixed'], app(ExpenseClasses::class)->chosen($this->user->id));
        $this->assertSame([], app(ExpenseClasses::class)->chosen(User::factory()->create()->id));
        $this->put('/expense-classes', ['classes' => [$this->shared->id => '']]);
        $this->assertDatabaseCount('category_expense_classes', 0);
        $this->assertSame($before, Transaction::first()->getAttributes());
    }

    public function test_foreign_category_and_bad_values_are_refused(): void
    {
        $foreign = Category::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->actingAs($this->user);
        $this->put('/expense-classes', ['classes' => [$this->rent->id => 'mandatory_fixed', $foreign->id => 'mandatory_fixed']])->assertSessionHasErrors('classes');
        $this->put('/expense-classes', ['classes' => [$this->rent->id => 'x']])->assertSessionHasErrors('classes.'.$this->rent->id);
        $this->putJson("/api/v1/categories/{$foreign->id}/classification", ['expense_class' => 'mandatory_fixed'])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->putJson("/api/v1/categories/{$this->rent->id}/classification", ['expense_class' => 'x'])->assertUnprocessable();
        $this->putJson("/api/v1/categories/{$this->rent->id}/classification", [])->assertUnprocessable();
        $this->assertDatabaseCount('category_expense_classes', 0);
    }

    public function test_api_reports_and_changes_classes(): void
    {
        $this->getJson('/api/v1/expense-classifications')->assertUnauthorized();
        $this->spend($this->rent, '600.50');
        $this->actingAs($this->user)->putJson("/api/v1/categories/{$this->rent->id}/classification", ['expense_class' => 'mandatory_fixed'])
            ->assertOk()->assertExactJson(['data' => ['category_id' => $this->rent->id, 'expense_class' => 'mandatory_fixed']]);

        $data = $this->getJson('/api/v1/expense-classifications?period=year')->assertOk()
            ->assertJsonPath('data.groups.mandatory', ['amount' => '600.50', 'previous_amount' => '0.00', 'expense_percent' => 100, 'income_percent' => null, 'change_percent' => null])
            ->assertJsonPath('data.classes.unclassified', '0.00')->assertJsonPath('data.period.from', '2026-01-01')->json('data.categories');
        $row = collect($data)->firstWhere('category_id', $this->fun->id);
        $this->assertSame([null, 'optional_variable'], [$row['expense_class'], $row['suggested']]);
        $this->getJson('/api/v1/expense-classifications?period=decade')->assertUnprocessable();
        $this->putJson("/api/v1/categories/{$this->rent->id}/classification", ['expense_class' => null])->assertOk();
        $this->assertDatabaseCount('category_expense_classes', 0);
    }

    public function test_api_saves_many_classes_at_once_or_none(): void
    {
        $url = '/api/v1/expense-classifications';
        $row = fn (Category $category, ?string $class) => ['category_id' => $category->id, 'expense_class' => $class];
        $this->putJson($url, ['classes' => [$row($this->rent, 'mandatory_fixed')]])->assertUnauthorized();
        $this->actingAs($this->user)->putJson($url, ['classes' => [$row($this->rent, 'mandatory_fixed'), $row($this->fun, 'optional_variable')]])->assertOk();
        $this->putJson($url, ['classes' => [$row($this->rent, null), $row($this->shared, 'mandatory_variable')]])->assertOk();
        $expected = [$this->fun->id => 'optional_variable', $this->shared->id => 'mandatory_variable'];
        $this->assertEquals($expected, app(ExpenseClasses::class)->chosen($this->user->id), 'Gönderilmeyen kategori değişmez');

        $foreign = Category::factory()->create(['user_id' => User::factory()->create()->id]);
        foreach ([[], [$row($this->rent, 'x')], [['category_id' => $this->rent->id]], [$row($this->rent, 'mandatory_fixed'), $row($foreign, 'mandatory_fixed')], [$row($this->rent, 'mandatory_fixed'), $row($this->rent, null)]] as $classes) {
            $this->putJson($url, ['classes' => $classes])->assertUnprocessable();
        }
        $this->assertEquals($expected, app(ExpenseClasses::class)->chosen($this->user->id));
    }

    public function test_api_last_year_covers_twelve_months_like_the_page(): void
    {
        $this->spend($this->rent, '100', '2025-12-11');
        $this->spend($this->rent, '40', '2025-12-10');
        $this->actingAs($this->user)->getJson('/api/v1/expense-classifications?period=last_year')->assertOk()
            ->assertJsonPath('data.period', ['from' => '2025-12-11', 'to' => '2026-12-10', 'previous_from' => '2024-12-11', 'previous_to' => '2025-12-10'])
            ->assertJsonPath('data.groups.unclassified.amount', '100.00')->assertJsonPath('data.groups.unclassified.previous_amount', '40.00');
    }

    public function test_transaction_class_is_set_kept_and_cleared(): void
    {
        $this->actingAs($this->user);
        $body = ['category_id' => $this->rent->id, 'type' => 'expense', 'amount' => '10', 'date' => '2026-12-01'];
        $id = $this->postJson('/api/v1/transactions', [...$body, 'expense_class' => 'optional_fixed'])->assertCreated()->assertJsonPath('data.expense_class', 'optional_fixed')->json('data.id');
        $this->putJson("/api/v1/transactions/{$id}", $body)->assertOk();
        $this->assertSame('optional_fixed', Transaction::find($id)->expense_class, 'Gönderilmeyen alan korunur');

        $this->get("/transactions/{$id}/duzenle")->assertOk()->assertSee('value="optional_fixed" selected', false);
        $this->put("/transactions/{$id}", [...$body, 'account_id' => $this->bank->id, 'expense_class' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Transaction::find($id)->expense_class);
        $this->putJson("/api/v1/transactions/{$id}", [...$body, 'expense_class' => 'bogus'])->assertUnprocessable();
    }

    public function test_suggestions_are_readable_in_both_languages(): void
    {
        foreach (['Kira' => 'mandatory_fixed', 'Rent' => 'mandatory_fixed', 'Kredi faizi' => 'mandatory_fixed', 'Doğalgaz' => 'mandatory_variable', 'Groceries' => 'mandatory_variable',
            'Spor salonu' => 'optional_fixed', 'Aboneliklerim' => 'optional_fixed', 'Kafe' => 'optional_variable', 'Maaş' => null, 'Diğer' => null] as $name => $expected) {
            $this->assertSame($expected, ExpenseClasses::suggest($name)?->value, $name);
        }
    }

    public function test_api_previews_the_draft_over_saved_classes_without_saving(): void
    {
        $url = '/api/v1/expense-classifications/preview';
        $this->spend($this->rent, '300');
        $this->spend($this->fun, '100');
        app(ExpenseClasses::class)->save($this->user->id, [$this->rent->id => 'mandatory_fixed', $this->fun->id => 'mandatory_fixed']);
        $draft = ['classes' => [['category_id' => $this->fun->id, 'expense_class' => 'optional_variable']]];

        $this->postJson($url, $draft)->assertUnauthorized();
        $this->actingAs($this->user)->postJson($url, ['classes' => []])->assertUnprocessable();
        $this->postJson($url, $draft)->assertOk()
            ->assertJsonPath('data.period.from', '2025-12-11')
            ->assertJsonPath('data.groups.mandatory.amount', '300.00')
            ->assertJsonPath('data.groups.optional.amount', '100.00');
        $draft['classes'][0]['expense_class'] = null;
        $this->postJson($url, $draft)->assertOk()->assertJsonPath('data.groups.unclassified.amount', '100.00');
        $this->assertSame('mandatory_fixed', app(ExpenseClasses::class)->chosen($this->user->id)[$this->fun->id]);
    }
}
