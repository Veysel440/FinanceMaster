<?php

namespace Tests\Feature\Web;

use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\DeleteTransfer;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Hesaplar ve transferler sayfası; para formlarının tek kez işlenmesi. */
class AccountPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    private function account(array $attributes = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, ...$attributes]);
    }

    private function freshToken(): string
    {
        return Str::random(40);
    }

    /** @param array<string, mixed> $data */
    private function transfer(array $data, ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/accounts')->post('/transfers', [...$data, '_once' => $token ?? $this->freshToken()]);
    }

    // --- Liste ---

    public function test_balances_are_computed_from_movements_and_totalled_per_currency(): void
    {
        $bank = $this->account(['name' => 'Maaş', 'opening_balance' => '1000']);
        $this->account(['name' => 'Dolar', 'currency' => 'USD', 'opening_balance' => '50']);
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $bank->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '250.50', 'date' => now()->toDateString()]);

        $this->actingAs($this->user)->get('/accounts')->assertOk()
            ->assertSee('₺749,50')
            ->assertSee('$50,00')
            ->assertSee(url('/transactions?hesap='.$bank->id), false);
    }

    public function test_transfer_names_wrap_instead_of_being_cut(): void
    {
        $from = $this->account(['name' => 'Maaş hesabı', 'opening_balance' => '1000']);
        $to = $this->account(['name' => 'Alışveriş kartı']);
        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100', 'date' => now()->toDateString()]);

        $html = $this->get('/accounts')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<span class="([^"]*)">Maaş hesabı → Alışveriş kartı</u', $html, $m));
        $this->assertStringContainsString('break-words', $m[1]);
        $this->assertStringNotContainsString('truncate', $m[1]);
    }

    public function test_page_query_count_does_not_grow_with_accounts_or_transfers(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/accounts')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $a = $this->account(['opening_balance' => '1000']);
        $b = $this->account();
        $this->transfer(['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => '1', 'date' => now()->toDateString()]);
        $few = $count();

        for ($i = 0; $i < 8; $i++) {
            $extra = $this->account();
            $this->transfer(['from_account_id' => $a->id, 'to_account_id' => $extra->id, 'amount' => '1', 'date' => now()->toDateString()]);
        }

        $this->assertSame($few, $count());
    }

    public function test_other_users_accounts_are_invisible_and_untouchable(): void
    {
        $foreign = Account::factory()->create(['name' => 'Başkasının hesabı']);

        $this->actingAs($this->user)->get('/accounts')->assertOk()->assertDontSee('Başkasının hesabı');
        $this->actingAs($this->user)->put('/accounts/'.$foreign->id, ['name' => 'Ele geçirildi'])->assertNotFound();
        $this->actingAs($this->user)->delete('/accounts/'.$foreign->id)->assertNotFound();
        $this->actingAs($this->user)->get('/accounts?duzenle='.$foreign->id)->assertOk()->assertDontSee('Ele geçirildi');
        $this->assertSame('Başkasının hesabı', $foreign->fresh()->name);
    }

    public function test_privacy_mode_never_prints_balances(): void
    {
        $this->account(['opening_balance' => '123456.78']);

        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/accounts')->assertOk()
            ->assertDontSee('123.456,78')->assertSee('₺•••');
    }

    // --- Hesap formu ---

    public function test_create_accepts_local_amount_format(): void
    {
        $this->actingAs($this->user)->post('/accounts', [
            '_once' => $this->freshToken(), 'name' => 'Kredi kartım', 'type' => 'credit_card', 'currency' => 'TRY',
            'opening_balance' => '-1.250,50', 'credit_limit' => '20.000', 'statement_day' => '15', 'payment_due_days' => '10',
        ])->assertRedirect('/accounts')->assertSessionHas('status');

        $account = Account::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(-125050, $account->opening_balance->minor);
        $this->assertSame(2000000, $account->credit_limit->minor);
        $this->assertSame(15, $account->statement_day);
    }

    public function test_invalid_amount_is_a_field_error_and_frees_the_token(): void
    {
        $token = $this->freshToken();
        $this->actingAs($this->user)->from('/accounts')->post('/accounts', ['_once' => $token, 'name' => 'Kasa', 'type' => 'cash', 'opening_balance' => '12.34.56'])
            ->assertRedirect('/accounts')->assertSessionHasErrors('opening_balance');
        $this->assertSame(0, Account::count());

        // Düzeltilen form aynı belirteçle gönderilebilir.
        $this->actingAs($this->user)->post('/accounts', ['_once' => $token, 'name' => 'Kasa', 'type' => 'cash', 'opening_balance' => '12,50'])
            ->assertRedirect('/accounts');
        $this->assertSame(1250, Account::firstOrFail()->opening_balance->minor);
    }

    public function test_edit_form_shows_the_amount_in_the_users_format_and_saves_changes(): void
    {
        $account = $this->account(['name' => 'Eski ad', 'opening_balance' => '1250']);

        $this->actingAs($this->user)->get('/accounts?duzenle='.$account->id)->assertOk()
            ->assertSee('value="1250,00"', false)
            ->assertSee('name="_method" value="PUT"', false);

        $this->actingAs($this->user)->put('/accounts/'.$account->id, ['name' => 'Yeni ad', 'type' => 'bank', 'opening_balance' => '1.300,25'])
            ->assertRedirect('/accounts');
        $fresh = $account->fresh();
        $this->assertSame('Yeni ad', $fresh->name);
        $this->assertSame(130025, $fresh->opening_balance->minor);
    }

    public function test_currency_cannot_be_changed(): void
    {
        $account = $this->account();

        $this->actingAs($this->user)->from('/accounts')->put('/accounts/'.$account->id, ['currency' => 'USD'])
            ->assertSessionHasErrors('currency');
        $this->assertSame('TRY', $account->fresh()->currency);
    }

    public function test_account_with_movements_is_archived_then_restored(): void
    {
        $busy = $this->account(['name' => 'Hareketli']);
        $empty = $this->account(['name' => 'Boş hesap']);
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $busy->id, 'category_id' => $category->id]);

        $this->actingAs($this->user)->delete('/accounts/'.$empty->id)->assertRedirect('/accounts');
        $this->assertModelMissing($empty);

        $this->actingAs($this->user)->delete('/accounts/'.$busy->id)->assertRedirect('/accounts');
        $this->assertNotNull($busy->fresh()->archived_at);
        $this->actingAs($this->user)->get('/accounts')->assertSee(__('accounts.archived.title'));

        $this->actingAs($this->user)->post('/accounts/'.$busy->id.'/restore')->assertRedirect('/accounts');
        $this->assertNull($busy->fresh()->archived_at);
    }

    // --- Transferler ---

    public function test_transfer_moves_money_between_own_accounts(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();

        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '120,50', 'date' => now()->toDateString(), 'description' => 'Birikime'])
            ->assertRedirect(route('accounts.index').'#transferler')->assertSessionHas('status');

        $transfer = Transfer::firstOrFail();
        $this->assertSame(12050, $transfer->amount->minor);
        $this->assertSame('Birikime', $transfer->description);
    }

    public function test_transfer_between_currencies_is_rejected(): void
    {
        $from = $this->account();
        $to = $this->account(['currency' => 'USD']);

        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10', 'date' => now()->toDateString()])
            ->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, Transfer::count());
    }

    public function test_transfer_to_someone_elses_account_is_rejected(): void
    {
        $from = $this->account();
        $foreign = Account::factory()->create();

        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $foreign->id, 'amount' => '10', 'date' => now()->toDateString()])
            ->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, Transfer::count());
    }

    public function test_resubmitting_the_same_form_does_not_move_money_twice(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();
        $token = $this->freshToken();
        $data = ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100', 'date' => now()->toDateString()];

        $this->transfer($data, $token)->assertRedirect(route('accounts.index').'#transferler');
        $this->transfer($data, $token)
            ->assertRedirect(route('accounts.index').'#transferler')
            ->assertSessionHas('status', __('web.forms.alreadySaved'));

        $this->assertSame(1, Transfer::count());
    }

    public function test_second_submission_while_the_first_is_running_is_held_back(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();
        $token = $this->freshToken();
        $data = ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100', 'date' => now()->toDateString()];
        // İlk gönderim kaydını almış ama henüz bitirmemiş.
        IdempotencyKey::create(['user_id' => $this->user->id, 'key' => 'web:'.$token, 'request_hash' => str_repeat('0', 64)]);

        $this->transfer($data, $token)->assertRedirect('/accounts')->assertSessionHasErrors(['form' => __('web.forms.inProgress')]);
        $this->assertSame(0, Transfer::count());
    }

    public function test_changed_old_form_is_not_replayed_as_the_previous_result(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();
        $token = $this->freshToken();
        $base = ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'date' => now()->toDateString()];

        $this->transfer([...$base, 'amount' => '100'], $token);
        $this->transfer([...$base, 'amount' => '200'], $token)
            ->assertSessionHasErrors(['form' => __('web.forms.reused')])
            ->assertSessionHasInput('amount', '200');

        $this->assertSame([10000], Transfer::pluck('amount_minor')->all());
    }

    public function test_money_forms_without_a_token_are_refused(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();

        foreach ([null, 'kisa', str_repeat('a', 39).'!'] as $token) {
            $this->actingAs($this->user)->from('/accounts')->post('/transfers', array_filter([
                'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '10', 'date' => now()->toDateString(), '_once' => $token,
            ], fn ($v) => $v !== null))->assertSessionHasErrors('form');
        }
        $this->actingAs($this->user)->from('/accounts')->post('/accounts', ['name' => 'X', 'type' => 'cash'])->assertSessionHasErrors('form');

        $this->assertSame(0, Transfer::count());
        $this->assertSame(2, Account::count());
    }

    public function test_tokens_of_different_users_do_not_collide(): void
    {
        $token = $this->freshToken();
        $other = User::factory()->create(['currency' => 'TRY']);

        $this->actingAs($other)->post('/accounts', ['_once' => $token, 'name' => 'Onun', 'type' => 'cash'])->assertRedirect('/accounts');
        $this->actingAs($this->user)->post('/accounts', ['_once' => $token, 'name' => 'Benim', 'type' => 'cash'])
            ->assertRedirect('/accounts')->assertSessionMissing('errors');

        $this->assertSame(2, Account::count());
    }

    public function test_deleting_a_transfer_restores_both_balances(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();
        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100', 'date' => now()->toDateString()]);

        $this->actingAs($this->user)->delete('/transfers/'.Transfer::firstOrFail()->id)->assertSessionHas('status');
        $this->assertSame(0, Transfer::count());
        $this->actingAs($this->user)->get('/accounts')->assertSee('₺500,00');
    }

    public function test_autosave_transfer_cannot_be_deleted_here(): void
    {
        $from = $this->account(['opening_balance' => '500']);
        $to = $this->account();
        $this->transfer(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '100', 'date' => now()->toDateString()]);
        $this->mock(DeleteTransfer::class)->shouldReceive('handle')->andThrow(new DomainConflict('autosave_linked', 'bağlı'));

        $this->actingAs($this->user)->delete('/transfers/'.Transfer::firstOrFail()->id)->assertSessionHasErrors('transfer');
        $this->assertSame(1, Transfer::count());
    }

    public function test_other_users_transfer_looks_like_it_does_not_exist(): void
    {
        $owner = User::factory()->create();
        $a = Account::factory()->create(['user_id' => $owner->id, 'opening_balance' => '100']);
        $b = Account::factory()->create(['user_id' => $owner->id]);
        $transfer = app(CreateTransfer::class)->handle($owner->id, ['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => '10', 'date' => now()->toDateString()]);

        $this->actingAs($this->user)->delete('/transfers/'.$transfer->id)->assertNotFound();
        $this->assertModelExists($transfer);
    }
}
