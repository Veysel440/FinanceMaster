<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\User;
use App\Services\Rules\RuleShadows;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Kategori kuralları: liste, gölge uyarısı, deneme, önizlemeli uygulama, yetki. */
class RulePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Diğer']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function create(array $overrides = [], ?string $token = null): TestResponse
    {
        return $this->actingAs($this->user)->from('/rules')->post('/rules', [
            '_once' => $token ?? Str::random(40), 'name' => 'Marketler', 'match_type' => 'contains', 'pattern' => 'migros',
            'category_id' => $this->market->id, 'rename_to' => '', 'type' => '', 'account_id' => '',
            'amount_min' => '', 'amount_max' => '', 'priority' => '100', 'is_active' => '1', ...$overrides,
        ]);
    }

    private function rule(string $pattern, string $match = 'contains', array $extra = []): TransactionRule
    {
        return (new TransactionRule(['name' => $pattern, 'match_type' => $match, 'pattern' => $pattern, 'is_active' => true, ...$extra]))
            ->forceFill(['id' => random_int(1, PHP_INT_MAX)]);
    }

    private function spend(string $description, string $amount = '100', ?int $category = null): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category ?? $this->other->id,
            'type' => 'expense', 'amount' => $amount, 'date' => '2026-12-01', 'description' => $description,
        ]);
    }

    // --- Gölge ---

    public function test_shadow_detection_follows_match_semantics(): void
    {
        $general = $this->rule('migros');
        $specific = $this->rule('migros sanal');
        $prefix = $this->rule('migros', 'starts_with');
        $containsLater = $this->rule('market migros');

        $this->assertSame([$specific->id], array_keys(RuleShadows::find([$general, $specific])));
        $this->assertSame([], RuleShadows::find([$specific, $general]), 'Özel kural önce: gölge yok');
        // "ile başlar" yalnızca başlayan ya da aynı olanı gölgeler; "içerir" kuralını gölgeleyemez.
        $this->assertSame([], RuleShadows::find([$prefix, $containsLater]));
        // Kalıbı "migros" ile başlasa da "içerir" kuralı "abc migros sanal" kaydına da uyar; başlar kuralı uymaz.
        $this->assertSame([], RuleShadows::find([$prefix, $specific]));
        $this->assertSame([$specific->id], array_keys(RuleShadows::find([$prefix, $this->rule('migros sanal', 'starts_with', ['id' => 0])->forceFill(['id' => $specific->id])])));
        // Kelime bütünlüğü: "migros" "migrosjet" kuralını gölgelemez.
        $this->assertSame([], RuleShadows::find([$general, $this->rule('migrosjet')]));
    }

    public function test_shadow_respects_conditions(): void
    {
        $expenseOnly = $this->rule('migros', 'contains', ['type' => 'expense']);
        $any = $this->rule('migros sanal');
        $this->assertSame([], RuleShadows::find([$expenseOnly, $any]), 'Daha dar tür koşulu gölgelemez');

        $range = $this->rule('migros', 'contains', ['amount_min_minor' => 1000, 'amount_max_minor' => 50000, 'currency' => 'TRY']);
        $inside = $this->rule('migros sanal', 'contains', ['amount_min_minor' => 2000, 'amount_max_minor' => 3000, 'currency' => 'TRY']);
        $open = $this->rule('migros sanal', 'contains', ['amount_min_minor' => 2000, 'currency' => 'TRY']);
        $usd = $this->rule('migros sanal', 'contains', ['amount_min_minor' => 2000, 'amount_max_minor' => 3000, 'currency' => 'USD']);
        $this->assertArrayHasKey($inside->id, RuleShadows::find([$range, $inside]));
        $this->assertSame([], RuleShadows::find([$range, $open]), 'Açık üst uç kapalı aralığın içinde değil');
        $this->assertSame([], RuleShadows::find([$range, $usd]));

        $off = $this->rule('migros', 'contains', ['is_active' => false]);
        $this->assertSame([], RuleShadows::find([$off, $any]), 'Kapalı kural gölgelemez');
    }

    public function test_page_warns_about_shadowed_rule(): void
    {
        $this->create(['priority' => '10']);
        $this->create(['name' => 'Sanal market', 'pattern' => 'Migros Sanal', 'priority' => '20']);

        $this->actingAs($this->user)->get('/rules')->assertOk()
            ->assertSee(__('web.rules.shadowed', ['name' => 'Marketler']), false);
    }

    // --- Kurallar ---

    public function test_rule_is_created_once_with_local_amounts(): void
    {
        $token = Str::random(40);
        $data = ['amount_min' => '1.000,50', 'amount_max' => '2.000'];
        $this->create($data, $token)->assertSessionHas('status', __('rules.toast.created'));
        $this->create($data, $token)->assertSessionHas('status', __('web.forms.alreadySaved'));

        $rule = TransactionRule::sole();
        $this->assertSame([100050, 200000, 'TRY', null, null], [$rule->amount_min_minor, $rule->amount_max_minor, $rule->currency, $rule->type, $rule->account_id]);
    }

    public function test_unchecked_active_box_turns_rule_off_and_edit_clears_limits(): void
    {
        $this->create(['amount_min' => '10']);
        $rule = TransactionRule::sole();

        $this->actingAs($this->user)->put('/rules/'.$rule->id, [
            'name' => 'Marketler', 'match_type' => 'starts_with', 'pattern' => 'migros', 'category_id' => $this->market->id,
            'rename_to' => 'Migros', 'type' => 'expense', 'account_id' => $this->bank->id, 'amount_min' => '', 'amount_max' => '',
            'priority' => '5', 'is_active' => '0',
        ])->assertRedirect('/rules')->assertSessionHasNoErrors();

        $fresh = $rule->fresh();
        $this->assertSame([false, 'starts_with', 'Migros', 5, null, null], [$fresh->is_active, $fresh->match_type, $fresh->rename_to, $fresh->priority, $fresh->amount_min_minor, $fresh->currency]);
    }

    public function test_bad_input_is_refused(): void
    {
        $this->create(['pattern' => '12 .'])->assertSessionHasErrors('pattern');
        $this->create(['amount_min' => '500', 'amount_max' => '100'])->assertSessionHasErrors('amount_max');
        $this->create(['name' => "a\nb"])->assertSessionHasErrors('name');
        $this->create(['category_id' => Category::factory()->create()->id])->assertSessionHasErrors('category_id');
        $this->create(['account_id' => Account::factory()->create()->id])->assertSessionHasErrors('account_id');
        $this->assertSame(0, TransactionRule::count());
    }

    public function test_toggle_and_delete(): void
    {
        $this->create();
        $rule = TransactionRule::sole();

        $this->actingAs($this->user)->post('/rules/'.$rule->id.'/durum', ['is_active' => '0'])->assertSessionHas('status');
        $this->assertFalse($rule->fresh()->is_active);
        $this->actingAs($this->user)->delete('/rules/'.$rule->id)->assertSessionHas('status', __('rules.toast.deleted'));
        $this->assertModelMissing($rule);
    }

    // --- Deneme ---

    public function test_probe_shows_the_winning_rule_or_history(): void
    {
        $this->create(['rename_to' => 'Migros']);
        $this->spend('BIM KADIKOY', '50', $this->market->id);

        $this->actingAs($this->user)->get('/rules?dene='.urlencode('MİGROS ŞUBE 4411'))->assertOk()
            ->assertSee(__('web.rules.probeHit', ['name' => 'Marketler', 'category' => 'Market']), false)
            ->assertSee(__('rules.probe.renamed', ['name' => 'Migros']), false);
        $this->actingAs($this->user)->get('/rules?dene=bim')->assertOk()
            ->assertSee(__('rules.probe.byHistory', ['category' => 'Market']));
        $this->actingAs($this->user)->get('/rules?dene=xyzzy')->assertOk()->assertSee(__('rules.probe.none'));
        // Kapalı kural yakalamaz.
        TransactionRule::query()->update(['is_active' => false]);
        $this->actingAs($this->user)->get('/rules?dene=migros')->assertOk()->assertSee(__('rules.probe.none'));
    }

    // --- Uygulama ---

    public function test_preview_changes_nothing_and_apply_moves_entries(): void
    {
        $this->create();
        $rule = TransactionRule::sole();
        $hit = $this->spend('MIGROS SUBE 1');
        $this->spend('MIGROS SUBE 2', '30', $this->market->id);
        $miss = $this->spend('A101');

        $page = $this->actingAs($this->user)->get('/rules/'.$rule->id.'/uygula')->assertOk()
            ->assertSee(trans_choice('web.rules.previewCount', 1, ['count' => 1]))
            ->assertSee(trans_choice('web.rules.previewMatched', 2, ['count' => 2]))
            ->assertSee('MIGROS SUBE 1');
        $this->assertSame($this->other->id, $hit->fresh()->category_id);

        preg_match('/name="surum" value="([0-9a-f]{32})"/', $page->getContent(), $m);
        $this->actingAs($this->user)->post('/rules/'.$rule->id.'/uygula', ['surum' => $m[1]])
            ->assertRedirect('/rules')->assertSessionHas('status', trans_choice('rules.apply.done', 1, ['count' => 1]));

        $this->assertSame($this->market->id, $hit->fresh()->category_id);
        $this->assertSame($this->other->id, $miss->fresh()->category_id);
        $this->assertNotNull($rule->fresh()->last_applied_at);
    }

    public function test_apply_is_refused_if_rule_changed_after_preview(): void
    {
        $this->create();
        $rule = TransactionRule::sole();
        $hit = $this->spend('MIGROS SUBE 1');
        $page = $this->actingAs($this->user)->get('/rules/'.$rule->id.'/uygula');
        preg_match('/name="surum" value="([0-9a-f]{32})"/', $page->getContent(), $m);

        // Arada kategori değişti: eski onayla yanlış kategoriye taşınmasın.
        $rule->update(['category_id' => $this->other->id]);
        $this->actingAs($this->user)->post('/rules/'.$rule->id.'/uygula', ['surum' => $m[1]])
            ->assertRedirect('/rules/'.$rule->id.'/uygula')->assertSessionHasErrors('form');
        $this->actingAs($this->user)->post('/rules/'.$rule->id.'/uygula', ['surum' => 'x'])->assertSessionHasErrors('surum');

        $this->assertSame($this->other->id, $hit->fresh()->category_id);
        $this->assertNull($rule->fresh()->last_applied_at);
    }

    // --- Yetki, kaçış, gizlilik, sorgu ---

    public function test_someone_elses_rule_looks_missing(): void
    {
        $owner = User::factory()->create();
        $theirs = (new TransactionRule(['name' => 'Onların', 'match_type' => 'contains', 'pattern' => 'migros', 'is_active' => true, 'priority' => 1]))
            ->forceFill(['user_id' => $owner->id, 'category_id' => Category::factory()->create(['user_id' => $owner->id])->id]);
        $theirs->save();
        $mine = $this->spend('MIGROS');
        $this->actingAs($this->user);

        $this->get('/rules/'.$theirs->id.'/uygula')->assertNotFound();
        $this->post('/rules/'.$theirs->id.'/uygula', ['surum' => str_repeat('a', 32)])->assertNotFound();
        $this->put('/rules/'.$theirs->id, ['name' => 'x'])->assertNotFound();
        $this->post('/rules/'.$theirs->id.'/durum', ['is_active' => '0'])->assertNotFound();
        $this->delete('/rules/'.$theirs->id)->assertNotFound();
        $this->get('/rules?dene=migros')->assertOk()->assertDontSee('Onların');

        $this->assertModelExists($theirs);
        $this->assertTrue($theirs->fresh()->is_active);
        $this->assertSame($this->other->id, $mine->fresh()->category_id);
    }

    public function test_user_text_is_escaped(): void
    {
        $this->create(['name' => '<script>alert(1)</script>', 'pattern' => 'migros <b>x</b>', 'rename_to' => '<img src=x>']);
        $rule = TransactionRule::sole();
        $this->spend('migros <b>x</b> 1');

        foreach (['/rules', '/rules?dene='.urlencode('<svg onload=1> migros'), '/rules/'.$rule->id.'/uygula'] as $url) {
            $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();
            foreach (['<script>alert(1)</script>', '<img src=x>', '<b>x</b>', '<svg onload=1>'] as $raw) {
                $this->assertStringNotContainsString($raw, $html, $url);
            }
        }
    }

    public function test_privacy_mode_hides_amount_limits(): void
    {
        $this->create(['amount_min' => '4.321,98']);

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/rules')->assertOk()->getContent();
        $this->assertStringNotContainsString('4.321,98', $html);
    }

    public function test_query_count_does_not_grow_with_rules(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/rules?dene=migros')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->create(['account_id' => $this->bank->id]);
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->create(['name' => 'Kural '.$i, 'pattern' => 'market '.$i, 'account_id' => $this->bank->id]);
        }

        $this->assertSame($few, $count());
    }
}
