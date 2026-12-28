<?php

namespace Tests\Feature;

use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Rules\SaveTransactionRule;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\User;
use App\Services\Import\ImportDraft;
use App\Services\Projects\Projects;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Projeye toplu, kuralla ve düzenli ödemeyle bağlama (ADR 0067). */
class ProjectLinkingTest extends TestCase
{
    use RefreshDatabase;

    private const SMS = '1234 ile biten kartınızla 19.03.2026 14:32 tarihinde MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapildi. Kullanilabilir limit 40.000,00 TL';

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $other;

    /** 10–20 Mart 2026. */
    private Project $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->now('2026-03-20');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'currency' => 'TRY', 'opening_balance' => '0',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Başka']);
        $this->trip = $this->project('Tatil', '2026-03-10', '2026-03-20');
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function now(string $day): void
    {
        $this->travelTo($day.' 09:00:00');
        CarbonImmutable::setTestNow($day.' 09:00:00');
    }

    private function project(string $name, ?string $starts = null, ?string $ends = null, ?User $user = null): Project
    {
        return Project::create(['user_id' => ($user ?? $this->user)->id, 'name' => $name, 'kind' => Project::LIMITED, 'starts_on' => $starts, 'ends_on' => $ends]);
    }

    /** @param  array<string, mixed>  $data */
    private function spend(string $date, string $description = 'Migros', array $data = []): Transaction
    {
        return Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->other->id,
            'type' => 'expense', 'amount' => '100', 'date' => $date, 'description' => $description, ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function rule(array $data = []): TransactionRule
    {
        return app(SaveTransactionRule::class)->create($this->user->id, ['name' => 'Migros', 'match_type' => 'contains', 'pattern' => 'migros',
            'category_id' => $this->market->id, 'project_id' => $this->trip->id, ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function recurring(string $start, array $data = []): RecurringRule
    {
        return app(SaveRecurringRule::class)->create($this->user->id, ['account_id' => $this->bank->id, 'category_id' => $this->market->id,
            'project_id' => $this->trip->id, 'type' => 'expense', 'amount' => '250', 'description' => 'Migros', 'frequency' => 'weekly', 'interval' => 1, 'start_date' => $start, ...$data]);
    }

    /** @return array<string, int|null> gün => proje */
    private function links(): array
    {
        return Transaction::orderBy('date')->orderBy('id')->get()->mapWithKeys(fn (Transaction $t) => [$t->date->toDateString() => $t->project_id])->all();
    }

    // --- Toplu ---

    public function test_page_lists_only_unlinked_transactions_of_the_project_days(): void
    {
        $this->spend('2026-03-09', 'Önce');
        $this->spend('2026-03-10', 'İlk gün');
        $this->spend('2026-03-12', 'Bağlı', ['project_id' => $this->project('Ev')->id]);
        Transaction::factory()->create(['date' => '2026-03-12', 'description' => 'Yabancı']);

        $this->get("/projects/{$this->trip->id}/islemler")->assertOk()->assertSee('İlk gün')->assertSee('value="2026-03-10"', false)
            ->assertDontSee('Önce')->assertDontSee('Bağlı')->assertDontSee('Yabancı');
        $this->get("/projects/{$this->trip->id}/islemler?from=&to=&q=")->assertOk()->assertSee('Önce')->assertSee('İlk gün');
        $this->get("/projects/{$this->trip->id}/islemler?from=&to=&q=ilk")->assertOk()->assertSee('İlk gün')->assertDontSee('Önce');
        $this->get("/projects/{$this->trip->id}/islemler?from=bozuk&type[]=x")->assertOk();
        $this->get("/projects/{$this->trip->id}")->assertOk()->assertSee("/projects/{$this->trip->id}/islemler", false);
    }

    public function test_api_lists_only_transactions_that_can_be_linked(): void
    {
        $free = $this->spend('2026-03-12', 'Serbest');
        $this->spend('2026-03-12', 'Bağlı', ['project_id' => $this->trip->id]);
        $this->spend('2026-03-13', 'İade', ['amount' => '-100', 'reverses_transaction_id' => $free->id]); // Ters kayıt asıl işlemi izler, tek başına bağlanmaz.
        Transaction::factory()->create(['date' => '2026-03-12', 'description' => 'Yabancı']);

        $this->getJson('/api/v1/transactions?without_project=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $free->id);
        $this->getJson('/api/v1/transactions?without_project=0')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/transactions?without_project=belki')->assertUnprocessable()->assertJsonValidationErrors('without_project');
    }

    public function test_linking_skips_foreign_and_already_linked_transactions(): void
    {
        $home = $this->project('Ev');
        $free = $this->spend('2026-03-12');
        $taken = $this->spend('2026-03-13', data: ['project_id' => $home->id]);
        $foreign = Transaction::factory()->create();
        $ids = [$free->id, $free->id, $taken->id, $foreign->id, 999999999];

        $this->post("/projects/{$this->trip->id}/islemler", ['transaction_ids' => $ids])
            ->assertRedirect("/projects/{$this->trip->id}")->assertSessionHas('status', '1 işlem projeye bağlandı.');

        $this->assertSame([$this->trip->id, $home->id, null], [$free->fresh()->project_id, $taken->fresh()->project_id, $foreign->fresh()->project_id]);
        $this->assertSame([10000, $this->other->id], [$free->fresh()->amount->minor, $free->fresh()->category_id]);
        $log = AuditLog::where('action', 'transaction.updated')->sole();
        $this->assertSame([$free->id, $this->trip->id], [$log->subject_id, $log->after['project_id']]);
        $this->post("/projects/{$this->trip->id}/islemler", ['transaction_ids' => $ids])->assertSessionHas('status');
        $this->assertSame(1, AuditLog::where('action', 'transaction.updated')->count());
    }

    public function test_linking_is_validated_and_owner_only(): void
    {
        $tx = $this->spend('2026-03-12');
        $foreign = $this->project('Yabancı', user: User::factory()->create());

        $this->post("/projects/{$this->trip->id}/islemler", [])->assertSessionHasErrors(['transaction_ids' => 'En az bir işlem seçin.']);
        $this->post("/projects/{$this->trip->id}/islemler", ['transaction_ids' => range(1, Projects::LINK_LIMIT + 1)])->assertSessionHasErrors('transaction_ids');
        $this->get("/projects/{$foreign->id}/islemler")->assertNotFound();
        $this->post("/projects/{$foreign->id}/islemler", ['transaction_ids' => [$tx->id]])->assertNotFound();
        $this->postJson("/api/v1/projects/{$foreign->id}/transactions", ['transaction_ids' => [$tx->id]])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson("/api/v1/projects/{$this->trip->id}/transactions", ['transaction_ids' => 'x'])->assertUnprocessable();
        $this->assertNull($tx->fresh()->project_id);
        $this->postJson("/api/v1/projects/{$this->trip->id}/transactions", ['transaction_ids' => [$tx->id]])->assertOk()->assertExactJson(['data' => ['linked' => 1]]);
        $this->assertSame($this->trip->id, $tx->fresh()->project_id);
    }

    // --- Kural ---

    public function test_rule_links_only_free_records_within_the_project_days(): void
    {
        $home = $this->project('Ev');
        foreach (['2026-03-09', '2026-03-10', '2026-03-20', '2026-03-21'] as $day) {
            $this->spend($day);
        }
        $this->spend('2026-03-15', data: ['project_id' => $home->id]);
        // Kategorisi zaten doğru olan kayıt yalnızca proje için değişir.
        $this->spend('2026-03-16', data: ['category_id' => $this->market->id]);
        $this->spend('2026-03-17', 'A101');
        $rule = $this->rule();

        $this->assertSame([6, 6, 0], array_values(array_slice(app(SaveTransactionRule::class)->apply($rule, true), 0, 3)));
        $this->assertSame(6, app(SaveTransactionRule::class)->apply($rule, false)['applied']);

        $trip = $this->trip->id;
        $this->assertSame(['2026-03-09' => null, '2026-03-10' => $trip, '2026-03-15' => $home->id, '2026-03-16' => $trip, '2026-03-17' => null, '2026-03-20' => $trip, '2026-03-21' => null], $this->links());
        $this->assertSame(0, app(SaveTransactionRule::class)->apply($rule->fresh(), false)['applied'], 'İkinci uygulama bir şey değiştirmez');
    }

    public function test_rule_pages_save_show_and_confirm_the_project(): void
    {
        $tx = $this->spend('2026-03-12');
        $form = ['name' => 'Migros', 'match_type' => 'contains', 'pattern' => 'migros', 'category_id' => $this->market->id, 'is_active' => '1'];
        $foreign = $this->project('Yabancı', user: User::factory()->create());
        $this->post('/rules', [...$form, 'project_id' => $foreign->id, '_once' => str_repeat('a', 40)])->assertSessionHasErrors('project_id');
        $this->post('/rules', [...$form, 'project_id' => $this->trip->id, '_once' => str_repeat('b', 40)])->assertSessionHasNoErrors();
        $rule = TransactionRule::sole();
        $this->get('/rules')->assertOk()->assertSee('Proje: Tatil');

        $html = (string) $this->get("/rules/{$rule->id}/uygula")->assertOk()->assertSee('“Tatil” projesine bağlanır')->getContent();
        preg_match('/name="surum" value="(\w{32})"/', $html, $m);
        // Önizlemeden sonra projenin günleri değişti: onay geçersiz.
        $this->trip->update(['ends_on' => '2026-03-11']);
        $this->post("/rules/{$rule->id}/uygula", ['surum' => $m[1]])->assertSessionHasErrors('form');
        $this->assertNull($tx->fresh()->project_id);

        $this->put("/rules/{$rule->id}", [...$form, 'project_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($rule->fresh()->project_id);
    }

    public function test_api_returns_the_project_of_rules_and_suggestions(): void
    {
        $id = $this->postJson('/api/v1/transaction-rules', ['name' => 'M', 'match_type' => 'contains', 'pattern' => 'migros', 'category_id' => $this->market->id, 'project_id' => $this->trip->id])
            ->assertCreated()->assertJsonPath('data.project_id', $this->trip->id)->json('data.id');
        $this->getJson('/api/v1/categories/suggest?description=Migros')->assertOk()->assertJsonPath('data.project_id', $this->trip->id);
        $this->now('2026-03-21');
        $this->getJson('/api/v1/categories/suggest?description=Migros')->assertOk()->assertJsonPath('data.category_id', $this->market->id)->assertJsonPath('data.project_id', null);
        $this->putJson("/api/v1/transaction-rules/{$id}", ['name' => 'N'])->assertOk()->assertJsonPath('data.project_id', $this->trip->id);
    }

    // --- Düzenli ödeme ---

    public function test_recurring_payments_carry_the_project_only_on_its_days(): void
    {
        $this->recurring('2026-03-05');

        $this->assertSame(['2026-03-05' => null, '2026-03-12' => $this->trip->id, '2026-03-19' => $this->trip->id], $this->links());
    }

    public function test_paid_and_linked_bills_carry_the_project(): void
    {
        $rule = $this->recurring('2026-03-11', ['amount_varies' => true]);
        $this->postJson("/api/v1/recurring-rules/{$rule->id}/occurrences/2026-03-11/pay", ['amount' => '300'])->assertCreated()->assertJsonPath('data.project_id', $this->trip->id);

        $manual = $this->spend('2026-03-18');
        $this->postJson("/api/v1/subscriptions/{$rule->id}/link", ['due_on' => '2026-03-18', 'transaction_id' => $manual->id])->assertOk();
        $this->assertSame([$this->trip->id, $rule->id], [$manual->fresh()->project_id, $manual->fresh()->recurring_rule_id]);
    }

    public function test_recurring_form_changes_only_future_payments(): void
    {
        $rule = $this->recurring('2026-03-12', ['project_id' => null]);
        $this->travel(5)->minutes();
        $this->put("/recurring/{$rule->id}", ['project_id' => $this->trip->id])->assertSessionHasNoErrors();
        $this->assertSame(['2026-03-12' => null, '2026-03-19' => null], $this->links());
        // Zam uyarısı kuralın düzenlenme anına bakar; proje onu değiştirmez.
        $this->assertEquals($rule->updated_at, $rule->fresh()->updated_at);
        $this->get("/recurring?duzenle={$rule->id}")->assertOk()->assertSee('<option value="'.$this->trip->id.'" selected', false);
        $this->getJson("/api/v1/recurring-rules/{$rule->id}")->assertOk()->assertJsonPath('data.project_id', $this->trip->id);

        $foreign = $this->project('Yabancı', user: User::factory()->create());
        $this->put("/recurring/{$rule->id}", ['project_id' => $foreign->id])->assertSessionHasErrors('project_id');
    }

    // --- Ekstre ve SMS ---

    public function test_statement_rows_get_the_project_of_the_rule(): void
    {
        $this->rule();
        $csv = "Tarih;Açıklama;Tutar\n09.03.2026;MIGROS 12;-10,00\n12.03.2026;MIGROS 34;-20,00\n";
        $upload = fn () => $this->post('/import/onizleme', ['account_id' => $this->bank->id, 'file' => UploadedFile::fake()->createWithContent('e.csv', $csv)]);

        $upload();
        $this->get('/import')->assertOk()->assertSee('Proje: Tatil');
        $this->post('/import/kaydet', ['token' => ImportDraft::get($this->user->id)['token']])->assertRedirect(route('transactions.index'));
        $this->assertSame(['2026-03-09' => null, '2026-03-12' => $this->trip->id], $this->links());

        // Önizlemeden sonra silinen proje kaydı engellemez.
        Transaction::query()->delete();
        $upload();
        $this->trip->delete();
        $this->post('/import/kaydet', ['token' => ImportDraft::get($this->user->id)['token']])->assertRedirect(route('transactions.index'));
        $this->assertSame(['2026-03-09' => null, '2026-03-12' => null], $this->links());
    }

    public function test_statement_row_that_settles_a_payment_inherits_its_project(): void
    {
        $rule = $this->recurring('2026-03-12', ['amount_varies' => true]);
        $import = fn (string $due, array $row) => $this->withHeader('Idempotency-Key', 'proje-'.$due)->postJson('/api/v1/imports', ['account_id' => $this->bank->id, 'rows' => [[
            'date' => $due, 'type' => 'expense', 'amount' => '10', 'category_id' => $this->market->id, 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => $due, ...$row,
        ]]]);

        $import('2026-03-12', [])->assertCreated();
        $import('2026-03-19', ['project_id' => null])->assertCreated();
        $this->assertSame(['2026-03-12' => $this->trip->id, '2026-03-19' => null], $this->links());
        $foreign = $this->project('Yabancı', user: User::factory()->create());
        $import('2026-03-26', ['project_id' => $foreign->id])->assertUnprocessable();
    }

    public function test_sms_form_offers_the_project_and_saves_the_choice(): void
    {
        $this->rule();
        $this->post('/sms/oku', ['text' => self::SMS])->assertOk()->assertSee('name="sms[0][project_id]"', false)->assertSee('<option value="'.$this->trip->id.'" selected', false);
        $row = ['message' => self::SMS, 'include' => '1', 'action' => 'record', 'type' => 'expense', 'amount_index' => '0', 'account_id' => $this->bank->id, 'category_id' => $this->market->id, 'date' => '2026-03-19'];
        $foreign = $this->project('Yabancı', user: User::factory()->create());

        $this->post('/sms/kaydet', ['sms' => [[...$row, 'project_id' => $foreign->id]]])->assertUnprocessable();
        $this->post('/sms/kaydet', ['sms' => [[...$row, 'project_id' => $this->trip->id]]])->assertRedirect(route('transactions.index'));
        $this->assertSame($this->trip->id, Transaction::sole()->project_id);
    }

    public function test_sms_that_settles_a_payment_inherits_its_project(): void
    {
        $rule = $this->recurring('2026-03-18', ['amount_varies' => true, 'description' => 'Migros Kadikoy', 'amount' => '1234.56']);
        $this->postJson('/api/v1/sms/preview', ['messages' => [self::SMS]])->assertOk()->assertJsonPath('data.items.0.expected.rule_id', $rule->id)->assertJsonPath('data.items.0.project_id', $this->trip->id);

        $this->withHeader('Idempotency-Key', 'sms-proje')->postJson('/api/v1/sms/commit', ['items' => [['message' => self::SMS, 'action' => 'record', 'account_id' => $this->bank->id,
            'category_id' => $this->market->id, 'date' => '2026-03-19', 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => '2026-03-18']]])->assertSuccessful();
        $this->assertSame($this->trip->id, Transaction::sole()->project_id);
    }

    public function test_deleting_a_project_keeps_its_rules(): void
    {
        [$rule, $recurring] = [$this->rule(), $this->recurring('2026-04-01')];
        app(Projects::class)->delete($this->trip);

        $this->assertSame([null, null], [$rule->fresh()->project_id, $recurring->fresh()->project_id]);
    }
}
