<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\WelcomeController;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Karşılama: adım durumu gerçek kayıtlardan, yazma ilgili kurallarla; gizlilik sayfası herkese açık. */
class WelcomePrivacyPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 10:00:00');
        $this->user = User::factory()->create(['name' => 'Deniz Yılmaz', 'currency' => 'TRY']);
    }

    public function test_progress_follows_real_records_in_one_query(): void
    {
        $this->assertSame(['currency' => false, 'account' => false, 'entry' => false, 'budget' => false], WelcomeController::progress($this->user->id, false)['done']);
        $this->assertTrue(WelcomeController::progress($this->user->id, true)['done']['currency']);

        $account = Account::factory()->create(['user_id' => $this->user->id]);
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $category->id]);
        // Geçen ayın bütçesi bu ayın adımını tamamlamaz; arşivli hesap sayılmaz.
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $category->id, 'month' => '2026-02-01']);
        Account::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        // Başka kullanıcının kaydı sayılmaz.
        Budget::factory()->create(['category_id' => $category->id, 'month' => '2026-03-01']);

        DB::enableQueryLog();
        $p = WelcomeController::progress($this->user->id, false);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $p['accounts']);
        $this->assertSame(['currency' => true, 'account' => true, 'entry' => true, 'budget' => false], $p['done']);
    }

    public function test_page_opens_first_missing_step_and_greets_by_first_name(): void
    {
        Account::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->get('/welcome')->assertOk()
            ->assertSee(__('onboarding.title', ['name' => 'Deniz']))
            ->assertSee(__('onboarding.steps.entry.title'));
        $this->actingAs($this->user)->get('/welcome?adim=account')->assertOk()
            ->assertSee(trans_choice('onboarding.steps.account.existing', 1, ['count' => 1]));
        // Bilinmeyen adım yok sayılır.
        $this->actingAs($this->user)->get('/welcome?adim=../x')->assertOk()->assertSee(__('onboarding.steps.entry.title'));
    }

    public function test_full_flow_writes_through_existing_rules(): void
    {
        $category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);

        $this->actingAs($this->user)->post('/welcome/para-birimi', ['currency' => 'USD'])->assertRedirect(route('welcome', ['adim' => 'account']));
        $this->assertSame('USD', $this->user->fresh()->currency);

        $this->actingAs($this->user)->post('/welcome/hesap', ['name' => 'Cüzdan', 'type' => 'cash', 'opening_balance' => '1.250,50'])
            ->assertRedirect(route('welcome', ['adim' => 'entry']));
        $account = Account::where('user_id', $this->user->id)->sole();
        $this->assertSame('USD', $account->currency);

        $this->actingAs($this->user)->post('/welcome/kayit', ['type' => 'expense', 'amount' => '12,40', 'category_id' => $category->id, 'date' => '2026-03-20'])
            ->assertRedirect(route('welcome', ['adim' => 'budget']));
        $this->assertSame(1240, Transaction::where('user_id', $this->user->id)->sole()->amount_minor);

        $this->actingAs($this->user)->post('/welcome/butce', ['category_id' => $category->id, 'amount' => '500', 'month' => '2026-03'])
            ->assertRedirect(route('dashboard'))->assertSessionHas('status', __('onboarding.finished'));
        $this->assertTrue(WelcomeController::progress($this->user->id, false)['done']['budget']);
    }

    public function test_invalid_and_foreign_input_is_rejected(): void
    {
        $theirs = Category::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->post('/welcome/para-birimi', ['currency' => 'GBP'])->assertSessionHasErrors('currency');
        $this->assertSame('TRY', $this->user->fresh()->currency);
        $this->actingAs($this->user)->post('/welcome/kayit', ['type' => 'expense', 'amount' => '5', 'category_id' => $theirs->id, 'date' => '2026-03-20'])
            ->assertSessionHasErrors('category_id');
        $this->actingAs($this->user)->post('/welcome/butce', ['category_id' => $theirs->id, 'amount' => '5', 'month' => '2026-03'])
            ->assertSessionHasErrors('category_id');
        $this->assertSame(0, Transaction::count() + Budget::count());
    }

    public function test_welcome_needs_login_and_escapes_name(): void
    {
        $this->get('/welcome')->assertRedirect('/login');
        $this->user->forceFill(['name' => '<b>x</b> Soyad'])->save();
        $html = $this->actingAs($this->user)->get('/welcome')->getContent();
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    public function test_dashboard_banner_links_to_welcome(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee(route('welcome'), false);
    }

    public function test_privacy_page_is_public_and_contact_is_validated(): void
    {
        config(['app.privacy_contact' => 'kvkk@example.test']);
        $this->get('/gizlilik')->assertOk()
            ->assertSee(__('privacy.title'))
            ->assertSee(__('privacy.sections.rights.title'))
            ->assertSee('mailto:kvkk@example.test', false)
            ->assertSee(route('login'), false);

        config(['app.privacy_contact' => '"><script>alert(1)</script>@x.y']);
        $html = $this->get('/gizlilik')->assertOk()->assertSee(__('privacy.contact.withoutEmail'))->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);

        Auth::logout();
        $this->actingAs($this->user)->get('/gizlilik')->assertOk()->assertSee(route('profile.show'), false);
    }

    /** Adımlarda yazan menü ve düğme adları ekrandakilerle aynıdır; adres mağaza kaydındadır, değişmez. */
    public function test_account_deletion_page_is_public_and_names_the_real_steps(): void
    {
        config(['app.privacy_contact' => 'kvkk@example.test', 'accounts.deletion_grace_days' => 11, 'backup.keep.monthly' => 5]);

        foreach (['tr', 'en'] as $locale) {
            $t = fn (string $key) => trans($key, [], $locale);
            $html = $this->withCookie('locale', $locale)->get('/hesap-silme')->assertOk()
                ->assertSee($t('accountDeletion.title'))
                ->assertSee(route('profile.show').'#veriler', false)
                ->assertSee('mailto:kvkk@example.test', false)
                ->getContent();
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES);
            foreach (['common.brand', 'common.nav.menu', 'common.nav.settings', 'common.nav.profile', 'dataRights.title', 'dataRights.delete.start', 'dataRights.delete.submit', 'auth.login.forgot'] as $key) {
                $this->assertStringContainsString($t($key), $text, "$locale: $key");
            }
            $this->assertMatchesRegularExpression('/\b11 (gün|days)\b/u', $text);
            $this->assertMatchesRegularExpression('/\b5 (ay|months)\b/u', $text);
        }

        $this->get('/gizlilik')->assertSee(route('account-deletion'), false);
    }

    public function test_privacy_page_follows_language(): void
    {
        // Mağaza kaydındaki adres dili kendisi söyler; bilinmeyen değer ve dizi yok sayılır.
        $this->get('/hesap-silme?dil=en')->assertOk()->assertSee('<html lang="en"', false)->assertSee(trans('accountDeletion.title', [], 'en'));
        foreach (['', '?dil=xx', '?dil[]=en'] as $query) {
            $this->get('/gizlilik'.$query)->assertOk()->assertSee('<html lang="tr"', false);
        }

        // Ziyaretçinin sayfadaki dil düğmesiyle seçtiği dil adrestekinden önce gelir.
        $this->withCookie('locale', 'en')->get('/gizlilik?dil=tr')->assertOk()->assertSee(trans('privacy.title', [], 'en'));
    }
}
