<?php

namespace Tests\Feature\Api;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Actions\Rules\SaveTransactionRule;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Otomatik kategori kuralları (ADR 0019): kurallar yalnızca sahibine
 * görünür ve sahibinin hesap/kategorisini kullanabilir; içe aktarmada ve
 * kategori önerisinde geçmişten önce gelir; var olan kayıtlara uygulama
 * önce önizlenir, sonra tek işlemde ve denetim kaydıyla yazılır.
 */
class TransactionRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '10000']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Diğer']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function createRule(array $overrides = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->postJson('/api/v1/transaction-rules', [
            'name' => 'Migros',
            'match_type' => 'contains',
            'pattern' => 'migros',
            'category_id' => $this->market->id,
            ...$overrides,
        ]);
    }

    private function tx(string $description, string $amount = '100', array $extra = []): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->other->id,
            'type' => 'expense', 'amount' => $amount, 'date' => '2026-03-01', 'description' => $description, ...$extra,
        ]);
    }

    // --- Oluşturma ve doğrulama ---

    public function test_rule_is_created_and_listed_in_priority_order(): void
    {
        $this->createRule(['name' => 'Genel', 'priority' => 50])->assertCreated()
            ->assertJsonPath('data.category', 'Market')
            ->assertJsonPath('data.is_active', true);
        $this->createRule(['name' => 'Özel', 'pattern' => 'migros sanal', 'priority' => 10, 'amount_max' => '1000'])->assertCreated()
            ->assertJsonPath('data.amount_max', '1000.00')
            ->assertJsonPath('data.currency', 'TRY');

        $this->actingAs($this->user)->getJson('/api/v1/transaction-rules')->assertOk()
            ->assertJsonPath('data.0.name', 'Özel')
            ->assertJsonPath('data.1.name', 'Genel');
        $this->assertSame(1, AuditLog::where('action', 'transaction_rule.created')->where('subject_id', TransactionRule::where('name', 'Genel')->value('id'))->count());
    }

    public function test_list_names_the_rule_that_hides_another(): void
    {
        $this->createRule(['name' => 'Genel', 'priority' => 10]);
        $hidden = $this->createRule(['name' => 'Özel', 'pattern' => 'migros sanal', 'priority' => 20])->json('data.id');
        $this->actingAs($this->user)->getJson('/api/v1/transaction-rules')->assertOk()->assertJsonPath('meta.shadowed', [['rule_id' => $hidden, 'by' => 'Genel']]);

        $this->putJson("/api/v1/transaction-rules/{$hidden}", ['priority' => 5])->assertOk();
        $this->getJson('/api/v1/transaction-rules')->assertJsonPath('meta.shadowed', []);
    }

    public function test_amount_condition_takes_the_account_currency(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);

        $this->createRule(['account_id' => $usd->id, 'amount_min' => '10', 'currency' => 'EUR'])->assertCreated()
            ->assertJsonPath('data.currency', 'USD');
        $this->createRule(['name' => 'Tutarsız'])->assertCreated()->assertJsonPath('data.currency', null);
    }

    public function test_input_is_validated(): void
    {
        $this->createRule(['match_type' => 'regex'])->assertUnprocessable()->assertJsonValidationErrors('match_type');
        $this->createRule(['pattern' => '12 34 *'])->assertUnprocessable()->assertJsonValidationErrors('pattern');
        $this->createRule(['pattern' => 'a'])->assertUnprocessable()->assertJsonValidationErrors('pattern');
        $this->createRule(['pattern' => str_repeat('a', 101)])->assertUnprocessable()->assertJsonValidationErrors('pattern');
        $this->createRule(['amount_min' => '500', 'amount_max' => '100'])->assertUnprocessable()->assertJsonValidationErrors('amount_max');
        $this->createRule(['amount_min' => '-1'])->assertUnprocessable()->assertJsonValidationErrors('amount_min');
        $this->createRule(['amount_min' => '1.005'])->assertUnprocessable()->assertJsonValidationErrors('amount_min');
        $this->createRule(['type' => 'transfer'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->createRule(['priority' => 0])->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->createRule(['category_id' => null])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertSame(0, TransactionRule::count());
    }

    public function test_rule_count_is_limited_per_user(): void
    {
        TransactionRule::insert(array_map(fn (int $i) => [
            'user_id' => $this->user->id, 'name' => "K{$i}", 'priority' => 100, 'is_active' => true,
            'match_type' => 'contains', 'pattern' => "kural{$i}", 'category_id' => $this->market->id,
            'created_at' => now(), 'updated_at' => now(),
        ], range(1, TransactionRule::MAX_PER_USER)));

        $this->createRule()->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->createRule(as: User::factory()->create())->assertUnprocessable(); // Başkasının kategorisi.
    }

    public function test_update_changes_only_given_fields_and_is_audited(): void
    {
        $id = $this->createRule()->json('data.id');

        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['is_active' => false, 'rename_to' => 'Migros'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.pattern', 'migros')
            ->assertJsonPath('data.rename_to', 'Migros');

        $log = AuditLog::where('action', 'transaction_rule.updated')->sole();
        $this->assertEquals(['is_active' => true, 'rename_to' => null], $log->before);

        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['amount_min' => '900', 'amount_max' => '100'])
            ->assertUnprocessable();
        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['amount_max' => '50'])->assertOk()
            ->assertJsonPath('data.amount_max', '50.00');
        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['amount_min' => '60'])
            ->assertUnprocessable()->assertJsonValidationErrors('amount_max');
        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['amount_max' => null])->assertOk()
            ->assertJsonPath('data.currency', null);
    }

    public function test_delete_removes_the_rule_and_keeps_transactions(): void
    {
        $id = $this->createRule()->json('data.id');
        $t = $this->tx('MIGROS');
        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk();

        $this->actingAs($this->user)->deleteJson("/api/v1/transaction-rules/{$id}")->assertOk();

        $this->assertNull(TransactionRule::find($id));
        $this->assertSame($this->market->id, (int) $t->fresh()->category_id);
        $this->assertSame(1, AuditLog::where('action', 'transaction_rule.deleted')->count());
    }

    // --- Yetki ---

    public function test_rules_of_another_user_are_invisible(): void
    {
        $id = $this->createRule()->json('data.id');
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->getJson('/api/v1/transaction-rules')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($stranger)->getJson("/api/v1/transaction-rules/{$id}")->assertNotFound();
        $this->actingAs($stranger)->putJson("/api/v1/transaction-rules/{$id}", ['name' => 'Ele geçti'])->assertNotFound();
        $this->actingAs($stranger)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertNotFound();
        $this->actingAs($stranger)->deleteJson("/api/v1/transaction-rules/{$id}")->assertNotFound();

        $this->assertSame('Migros', TransactionRule::find($id)->name);
    }

    public function test_cannot_use_someone_elses_account_or_category(): void
    {
        $stranger = User::factory()->create();
        $theirAccount = Account::factory()->create(['user_id' => $stranger->id]);
        $theirCategory = Category::factory()->create(['user_id' => $stranger->id]);
        $default = Category::factory()->create(['user_id' => null, 'is_default' => true]);

        $this->createRule(['account_id' => $theirAccount->id])->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->createRule(['category_id' => $theirCategory->id])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->createRule(['category_id' => $default->id])->assertCreated();

        $id = TransactionRule::sole()->id;
        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['category_id' => $theirCategory->id])
            ->assertUnprocessable();
        $this->actingAs($this->user)->putJson("/api/v1/transaction-rules/{$id}", ['account_id' => $theirAccount->id])
            ->assertUnprocessable();
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/transaction-rules')->assertUnauthorized();
        $this->postJson('/api/v1/transaction-rules', [])->assertUnauthorized();
    }

    // --- Var olan kayıtlara uygulama ---

    public function test_dry_run_counts_without_writing(): void
    {
        $id = $this->createRule(['rename_to' => 'Migros'])->json('data.id');
        $this->tx('MIGROS ŞUBE 12');
        $this->tx('Migros', '50', ['category_id' => $this->market->id]); // Zaten doğru.
        $this->tx('A101');

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply", ['dry_run' => true])->assertOk()
            ->assertJsonPath('data.matched', 2)
            ->assertJsonPath('data.changed', 1)
            ->assertJsonPath('data.applied', 0)
            ->assertJsonPath('data.sample.0.description', 'MIGROS ŞUBE 12');

        $this->assertSame(0, Transaction::where('category_id', $this->market->id)->where('description', 'Migros')->where('amount_minor', 10000)->count());
        $this->assertSame(0, AuditLog::where('subject_type', 'transaction')->count());
    }

    public function test_apply_recategorizes_renames_and_audits_each_change(): void
    {
        $id = $this->createRule(['rename_to' => 'Migros', 'type' => 'expense'])->json('data.id');
        $a = $this->tx('MIGROS ŞUBE 12');
        $b = $this->tx('migros sanal');
        $income = $this->tx('MIGROS iade', '20', ['type' => 'income']);

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.applied', 2)
            ->assertJsonPath('data.truncated', false);

        foreach ([$a, $b] as $t) {
            $t->refresh();
            $this->assertSame($this->market->id, (int) $t->category_id);
            $this->assertSame('Migros', $t->description);
        }
        $this->assertSame($this->other->id, (int) $income->fresh()->category_id, 'Tür koşulu uygulamada da geçerli.');
        $this->assertSame(2, AuditLog::where('action', 'transaction.updated')->count());
        $this->assertSame(1, AuditLog::where('action', 'transaction_rule.applied')->count());
        $this->assertNotNull(TransactionRule::find($id)->last_applied_at);

        // İkinci çalıştırmada değişecek bir şey kalmaz.
        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.changed', 0);
    }

    public function test_apply_skips_installments_and_other_users_transactions(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 15]);
        app(SaveInstallmentPlan::class)->create($this->user->id, [
            'account_id' => $card->id, 'category_id' => $this->other->id, 'amount' => '300',
            'installment_count' => 3, 'purchase_date' => now()->toDateString(), 'description' => 'Migros',
        ]);
        $stranger = User::factory()->create();
        $theirs = Transaction::factory()->create(['user_id' => $stranger->id, 'description' => 'MIGROS']);

        $id = $this->createRule()->json('data.id');
        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.matched', 0);

        $this->assertNotSame($this->market->id, (int) $theirs->fresh()->category_id);
    }

    public function test_apply_respects_account_and_amount_conditions(): void
    {
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'cash']);
        $id = $this->createRule(['account_id' => $this->bank->id, 'amount_max' => '200'])->json('data.id');
        $small = $this->tx('MIGROS', '150');
        $big = $this->tx('MIGROS', '250');
        $elsewhere = $this->tx('MIGROS', '150', ['account_id' => $cash->id]);

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.applied', 1);

        $this->assertSame($this->market->id, (int) $small->fresh()->category_id);
        $this->assertSame($this->other->id, (int) $big->fresh()->category_id);
        $this->assertSame($this->other->id, (int) $elsewhere->fresh()->category_id);
    }

    public function test_apply_writes_one_audit_row_per_transaction_with_before_and_after(): void
    {
        $id = $this->createRule(['rename_to' => 'Migros'])->json('data.id');
        $t = $this->tx('MIGROS ŞUBE 12');

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk();

        $log = AuditLog::where('action', 'transaction.updated')->where('subject_id', $t->id)->sole();
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertEquals(['category_id' => $this->other->id, 'description' => 'MIGROS ŞUBE 12'], $log->before);
        $this->assertEquals(['category_id' => $this->market->id, 'description' => 'Migros'], $log->after);
    }

    public function test_apply_raises_budget_alerts_like_a_normal_edit(): void
    {
        Budget::factory()->create([
            'user_id' => $this->user->id, 'category_id' => $this->market->id,
            'amount' => '100', 'month' => '2026-03-01',
        ]);
        $id = $this->createRule()->json('data.id');
        $this->tx('MIGROS', '60');
        $this->tx('MIGROS', '60');

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.applied', 2);

        $this->assertEqualsCanonicalizing([80, 100], BudgetAlert::pluck('threshold')->all());
    }

    public function test_apply_is_limited_per_run_and_reports_truncation(): void
    {
        $id = $this->createRule()->json('data.id');
        $rows = array_map(fn (int $i) => [
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->other->id,
            'type' => 'expense', 'amount_minor' => 100 + $i, 'currency' => 'TRY', 'date' => '2026-03-01',
            'description' => "MIGROS {$i}", 'created_at' => now(), 'updated_at' => now(),
        ], range(1, SaveTransactionRule::APPLY_LIMIT + 3));
        Transaction::insert($rows);

        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.applied', SaveTransactionRule::APPLY_LIMIT)
            ->assertJsonPath('data.truncated', true);
        $this->actingAs($this->user)->postJson("/api/v1/transaction-rules/{$id}/apply")->assertOk()
            ->assertJsonPath('data.applied', 3)
            ->assertJsonPath('data.truncated', false);
        $this->assertSame(0, Transaction::where('category_id', $this->other->id)->count());
    }

    public function test_control_characters_and_owner_cannot_be_injected(): void
    {
        $this->createRule(['pattern' => "migros\nsube"])->assertUnprocessable()->assertJsonValidationErrors('pattern');
        $this->createRule(['rename_to' => "Migros\u{0007}"])->assertUnprocessable()->assertJsonValidationErrors('rename_to');

        $stranger = User::factory()->create();
        $this->createRule(['user_id' => $stranger->id, 'last_applied_at' => '2020-01-01'])->assertCreated();
        $rule = TransactionRule::sole();
        $this->assertSame($this->user->id, $rule->user_id);
        $this->assertNull($rule->last_applied_at);
    }

    // --- İçe aktarma ve öneri ---

    public function test_import_preview_uses_rules_before_history(): void
    {
        // Geçmiş "Migros"u Diğer'e koymuş; kural Market der ve kazanır.
        $this->tx('MIGROS KADIKOY');
        $this->createRule(['rename_to' => 'Migros', 'type' => 'expense'])->assertCreated();
        $rule = TransactionRule::sole();

        $csv = "Tarih;Açıklama;Tutar\n01.03.2026;MİGROS ŞUBE 4411;-245,90\n02.03.2026;MIGROS IADE;+20\n03.03.2026;Bilinmeyen;-5\n";
        $this->actingAs($this->user)->post('/api/v1/imports/preview', [
            'account_id' => $this->bank->id,
            'file' => UploadedFile::fake()->createWithContent('e.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.rows.0.category_id', $this->market->id)
            ->assertJsonPath('data.rows.0.rule_id', $rule->id)
            ->assertJsonPath('data.rows.0.description', 'Migros')
            ->assertJsonPath('data.rows.0.original_description', 'MİGROS ŞUBE 4411')
            // Gelir satırı türe bağlı kurala uymaz; geçmişten öneri alır.
            ->assertJsonPath('data.rows.1.rule_id', null)
            ->assertJsonPath('data.rows.1.category_id', $this->other->id)
            ->assertJsonPath('data.rows.2.category_id', null)
            ->assertJsonPath('data.rows.2.original_description', null);
    }

    public function test_inactive_rules_are_ignored(): void
    {
        $this->createRule(['is_active' => false])->assertCreated();

        $this->actingAs($this->user)->getJson('/api/v1/categories/suggest?description=MIGROS')->assertOk()
            ->assertJsonPath('data.match', null);
    }

    public function test_suggestion_prefers_rules_and_ignores_foreign_accounts(): void
    {
        $this->tx('MIGROS KADIKOY');
        $this->createRule(['account_id' => $this->bank->id, 'amount_max' => '100', 'rename_to' => 'Migros'])->assertCreated();
        $theirs = Account::factory()->create(['user_id' => User::factory()->create()->id]);

        $suggest = fn (array $q) => $this->actingAs($this->user)->getJson('/api/v1/categories/suggest?'.http_build_query(['description' => 'MIGROS SUBE', ...$q]));

        $suggest(['account_id' => $this->bank->id, 'amount' => '80'])->assertOk()
            ->assertJsonPath('data.match', 'rule')
            ->assertJsonPath('data.category_id', $this->market->id)
            ->assertJsonPath('data.rename_to', 'Migros');
        // Tutar sınırı aşılınca geçmişe düşer.
        $suggest(['account_id' => $this->bank->id, 'amount' => '120'])->assertOk()
            ->assertJsonPath('data.match', 'word')
            ->assertJsonPath('data.category_id', $this->other->id);
        // Başkasının hesabı yok sayılır.
        $suggest(['account_id' => $theirs->id, 'amount' => '80'])->assertOk()
            ->assertJsonPath('data.match', 'word');
    }

    // --- Bağımlılıklar ---

    public function test_category_used_by_a_rule_cannot_be_deleted(): void
    {
        $empty = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Boş']);
        $this->createRule(['category_id' => $empty->id])->assertCreated();

        $this->actingAs($this->user)->deleteJson("/api/v1/categories/{$empty->id}")
            ->assertStatus(409)->assertJsonPath('code', 'category_in_use');
    }

    public function test_rule_bound_to_an_account_goes_away_with_it(): void
    {
        $spare = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '0']);
        $this->createRule(['account_id' => $spare->id])->assertCreated();

        $this->actingAs($this->user)->deleteJson("/api/v1/accounts/{$spare->id}")->assertSuccessful();

        $this->assertSame(0, TransactionRule::count());
    }
}
