<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\Auth\AccountLockout;
use App\Services\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Blade arayüzünün oturum akışları: giriş, iki adımlı doğrulama, çıkış, kayıt,
 * şifre sıfırlama, demo ve tarayıcı tercihleri. Kurallar API ile aynı
 * eylemlerden gelir; burada web'e özgü davranış (oturum, yönlendirme,
 * çerez, başlık) doğrulanır.
 */
class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'ayse@example.test', 'password' => self::PASSWORD, 'name' => 'Ayşe Yılmaz']);
    }

    private function login(string $password = self::PASSWORD): TestResponse
    {
        return $this->post('/login', ['email' => 'ayse@example.test', 'password' => $password]);
    }

    /** İki adımlı doğrulamayı API üzerinden açar; gizli anahtarı ve kurtarma kodlarını döner. */
    private function enableTwoFactor(): array
    {
        $totp = app(Totp::class);
        $secret = $this->actingAs($this->user)
            ->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])->assertOk()->json('data.secret');
        $codes = $this->actingAs($this->user)
            ->postJson('/api/v1/profile/two-factor/confirm', ['code' => $totp->codeAt($secret, $totp->step())])
            ->assertOk()->json('data.recovery_codes');

        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->travel(30)->seconds();

        return ['secret' => $secret, 'codes' => $codes];
    }

    private function currentCode(string $secret): string
    {
        $totp = app(Totp::class);

        return $totp->codeAt($secret, $totp->step());
    }

    // --- Erişim ve başlıklar ---

    public function test_guest_is_sent_to_login_and_signed_in_user_away_from_it(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('name="password"', false);

        $this->actingAs($this->user)->get('/login')->assertRedirect('/');
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('Ayşe Yılmaz');
    }

    public function test_pages_carry_a_nonce_based_policy_and_matching_inline_script(): void
    {
        $response = $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/]{24})' 'strict-dynamic'/", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);

        preg_match("/'nonce-([^']+)'/", $policy, $m);
        $response->assertSee('<script nonce="'.$m[1].'">', false);

        // Her yanıtta yeni nonce.
        $again = (string) $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertNotSame($policy, $again);
    }

    public function test_signed_in_pages_are_never_cached(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_api_route_names_never_collide_with_web_names(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null && str_starts_with($route->uri(), 'api/')) {
                $this->assertStringStartsWith('api.', $name, $route->uri());
            }
        }
        $this->assertSame('/login', route('login', absolute: false));
        $this->assertSame('/', route('dashboard', absolute: false));
    }

    // --- Giriş ---

    public function test_correct_password_signs_in_and_rotates_the_session(): void
    {
        $this->get('/login');
        $before = session()->getId();
        $token = session()->token();

        $this->login()->assertRedirect('/')->assertSessionHas('status');

        $this->assertAuthenticatedAs($this->user, 'web');
        // Oturum kimliği de CSRF belirteci de yenilenir: girişten önce ele
        // geçirilen (sabitlenen) hiçbir değer girişten sonra işe yaramaz.
        $this->assertNotSame($before, session()->getId());
        $this->assertNotSame($token, session()->token());
    }

    public function test_wrong_password_keeps_the_email_but_never_the_password(): void
    {
        $this->from('/login')->login('yanlis-sifre')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'E-posta veya şifre hatalı.'])
            ->assertSessionHasInput('email', 'ayse@example.test')
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest('web');
    }

    public function test_locked_account_gets_a_form_message_not_a_bare_error_page(): void
    {
        $lockout = app(AccountLockout::class);
        for ($i = 0; $i < 50; $i++) {
            try {
                $lockout->reserveLogin('ayse@example.test');
            } catch (ThrottleRequestsException) {
                break;
            }
        }

        $this->from('/login')->login()->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => __('web.errors.429.body')]);
        $this->assertGuest('web');
    }

    public function test_error_pages_render_in_the_ledger_style(): void
    {
        $this->get('/yok-boyle-bir-sayfa')->assertNotFound()->assertSee('Bu sayfa defterde yok')->assertHeader('X-Frame-Options', 'DENY');
        $this->withCookie('locale', 'en')->get('/yok')->assertNotFound()->assertSee('in the ledger');
        $this->getJson('/api/v1/yok')->assertNotFound()->assertJsonStructure(['message', 'code']);
    }

    public function test_unknown_email_gets_the_same_answer_as_a_wrong_password(): void
    {
        $this->from('/login')->post('/login', ['email' => 'yok@example.test', 'password' => 'herhangi-bir'])
            ->assertSessionHasErrors(['email' => 'E-posta veya şifre hatalı.']);
    }

    public function test_login_is_rate_limited_and_shares_the_api_budget(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => 'yanlis'])->assertUnprocessable();
        }

        // API'de tükenen hak web'de yeniden açılmaz.
        $this->login()->assertTooManyRequests();
        $this->assertGuest('web');
    }

    // --- İki adımlı doğrulama ---

    public function test_two_factor_login_waits_for_the_code_and_keeps_the_challenge_server_side(): void
    {
        $this->enableTwoFactor();

        $this->login()->assertRedirect('/iki-adimli-dogrulama');
        $this->assertGuest('web');

        $challenge = session('login.two_factor');
        $this->assertIsString($challenge);

        $page = $this->get('/iki-adimli-dogrulama')->assertOk()->assertSee('name="code"', false);
        $page->assertDontSee($challenge, false);
    }

    public function test_correct_code_completes_the_login(): void
    {
        ['secret' => $secret] = $this->enableTwoFactor();
        $this->login();

        $this->post('/iki-adimli-dogrulama', ['code' => $this->currentCode($secret)])->assertRedirect('/');

        $this->assertAuthenticatedAs($this->user, 'web');
        $this->assertNull(session('login.two_factor'));
    }

    public function test_wrong_code_stays_on_the_second_step(): void
    {
        $this->enableTwoFactor();
        $this->login();

        $this->post('/iki-adimli-dogrulama', ['code' => '000000'])
            ->assertRedirect('/iki-adimli-dogrulama')
            ->assertSessionHasErrors('code');

        $this->assertGuest('web');
        $this->assertIsString(session('login.two_factor'));
    }

    public function test_recovery_code_logs_in_once(): void
    {
        ['codes' => $codes] = $this->enableTwoFactor();
        $this->login();

        $this->post('/iki-adimli-dogrulama', ['mode' => 'recovery', 'recovery_code' => $codes[0]])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user, 'web');
        $this->assertNotContains($codes[0], $this->user->fresh()->two_factor_recovery_codes);
    }

    public function test_second_step_without_a_password_step_goes_back_to_login(): void
    {
        $this->get('/iki-adimli-dogrulama')->assertRedirect('/login');
        $this->post('/iki-adimli-dogrulama', ['code' => '123456'])->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_expired_challenge_returns_to_the_password_step(): void
    {
        ['secret' => $secret] = $this->enableTwoFactor();
        $this->login();
        $this->travel(30)->minutes();

        $this->post('/iki-adimli-dogrulama', ['code' => $this->currentCode($secret)])
            ->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest('web');
        $this->assertNull(session('login.two_factor'));
    }

    public function test_cancel_forgets_the_challenge(): void
    {
        $this->enableTwoFactor();
        $this->login();

        $this->post('/iki-adimli-dogrulama/vazgec')->assertRedirect('/login');
        $this->assertNull(session('login.two_factor'));
    }

    // --- Çıkış ---

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs($this->user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest('web');
    }

    public function test_logout_requires_a_session(): void
    {
        $this->post('/logout')->assertRedirect('/login');
    }

    // --- Kayıt ---

    public function test_registration_creates_and_signs_in_the_user(): void
    {
        config(['auth.password_policy.check_breached' => false]);

        $this->post('/register', [
            'name' => 'Yeni Kullanıcı', 'email' => 'yeni@example.test',
            'password' => 'uzun-ve-guvenli-bir-parola', 'password_confirmation' => 'uzun-ve-guvenli-bir-parola',
        ])->assertRedirect('/');

        $user = User::where('email', 'yeni@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(Hash::check('uzun-ve-guvenli-bir-parola', $user->password));
    }

    public function test_closed_registration_rejects_without_revealing_known_addresses(): void
    {
        config(['accounts.registration_enabled' => false]);

        $this->get('/login')->assertDontSee('/register"', false);
        $this->post('/register', ['name' => 'X', 'email' => 'ayse@example.test', 'password' => 'p', 'password_confirmation' => 'p'])->assertForbidden();
        $this->post('/register', ['name' => 'X', 'email' => 'yeni@example.test', 'password' => 'p', 'password_confirmation' => 'p'])->assertForbidden();

        $this->assertSame(1, User::count());
        $this->assertGuest('web');
    }

    // --- Şifre sıfırlama ---

    public function test_forgot_password_sends_a_link_to_the_web_reset_page(): void
    {
        config(['app.frontend_url' => 'http://localhost']);

        $this->post('/sifremi-unuttum', ['email' => 'ayse@example.test'])
            ->assertRedirect('/sifremi-unuttum')->assertSessionHas('reset_sent_to', 'ayse@example.test');

        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) {
            $url = $n->url('ayse@example.test');
            $this->get(substr($url, strlen('http://localhost')))->assertOk()->assertSee('name="token"', false);

            return str_starts_with($url, 'http://localhost/sifre-yenile?');
        });
    }

    public function test_forgot_password_answers_the_same_for_unknown_addresses(): void
    {
        $this->post('/sifremi-unuttum', ['email' => 'yok@example.test'])
            ->assertRedirect('/sifremi-unuttum')->assertSessionHas('reset_sent_to', 'yok@example.test');

        Notification::assertNothingSent();
    }

    public function test_reset_changes_the_password(): void
    {
        $token = Password::broker()->createToken($this->user);

        $this->post('/sifre-yenile', [
            'token' => $token, 'email' => 'ayse@example.test',
            'password' => 'yepyeni-parola-456', 'password_confirmation' => 'yepyeni-parola-456',
        ])->assertRedirect('/login')->assertSessionHas('status');

        $this->assertTrue(Hash::check('yepyeni-parola-456', $this->user->fresh()->password));
        $this->assertGuest('web');
    }

    public function test_reset_with_a_bad_token_changes_nothing(): void
    {
        $this->from('/sifre-yenile')->post('/sifre-yenile', [
            'token' => str_repeat('a', 64), 'email' => 'ayse@example.test',
            'password' => 'yepyeni-parola-456', 'password_confirmation' => 'yepyeni-parola-456',
        ])->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check(self::PASSWORD, $this->user->fresh()->password));
    }

    public function test_reset_page_drops_malformed_query_values(): void
    {
        $this->get('/sifre-yenile?email=not-an-email&token[]=x')
            ->assertOk()->assertDontSee('not-an-email');
    }

    // --- Demo ---

    public function test_demo_starts_a_signed_in_session_and_is_purged_on_logout(): void
    {
        config(['demo.enabled' => true, 'demo.ttl_hours' => 24, 'demo.max_active' => 200]);

        $this->post('/demo')->assertRedirect('/');
        $demo = auth()->guard('web')->user();
        $this->assertInstanceOf(User::class, $demo);
        $this->assertTrue((bool) $demo->is_demo);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertDatabaseMissing('users', ['id' => $demo->id]);
    }

    public function test_demo_start_shares_its_limit_with_the_api(): void
    {
        config(['demo.enabled' => true, 'demo.ttl_hours' => 24, 'demo.max_active' => 200]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/demo')->assertCreated();
            $this->app['auth']->forgetGuards();
        }

        $this->post('/demo')->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_demo_is_not_found_when_disabled(): void
    {
        config(['demo.enabled' => false]);

        $this->post('/demo')->assertNotFound();
        $this->assertSame(1, User::count());
    }

    // --- Tercihler ---

    public function test_language_choice_is_remembered_and_saved_to_the_account(): void
    {
        $this->from('/login')->post('/dil', ['locale' => 'en'])->assertRedirect('/login')->assertCookie('locale', 'en');
        $this->withCookie('locale', 'en')->get('/login')->assertOk()->assertSee('<html lang="en"', false);

        $this->actingAs($this->user)->from('/')->post('/dil', ['locale' => 'en'])->assertRedirect('/');
        $this->assertSame('en', $this->user->fresh()->locale);
    }

    public function test_preference_redirect_never_leaves_the_application(): void
    {
        $root = rtrim(url('/'), '/');
        $host = (string) parse_url($root, PHP_URL_HOST);

        $this->withHeader('Referer', 'https://kotu.example/tuzak')->post('/dil', ['locale' => 'tr'])->assertRedirect($root);
        // Önek hilesi: "localhost.kotu.example" uygulamanın adresiyle başlar ama başka sitedir.
        $this->withHeader('Referer', str_replace($host, $host.'.kotu.example', $root).'/')->post('/dil', ['locale' => 'tr'])->assertRedirect($root);
        $this->withHeader('Referer', $root.'/sifre-yenile?token=x')->post('/dil', ['locale' => 'tr'])->assertRedirect($root.'/sifre-yenile?token=x');
    }

    public function test_unknown_language_is_rejected(): void
    {
        $this->from('/login')->post('/dil', ['locale' => 'de'])->assertSessionHasErrors('locale')->assertCookieMissing('locale');
        $this->withCookie('locale', 'de')->get('/login')->assertSee('<html lang="tr"', false);
    }

    public function test_privacy_mode_toggles_with_a_cookie(): void
    {
        $this->post('/gizlilik-modu')->assertRedirect('/login');

        $this->actingAs($this->user)->from('/')->post('/gizlilik-modu')->assertRedirect('/')->assertCookie('privacy', 'on');
        $this->actingAs($this->user)->withCookie('privacy', 'on')->from('/')->post('/gizlilik-modu')->assertCookie('privacy', 'off');
    }
}
