<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Auth\Totp;
use App\Services\Insights\AccountSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Profil ve veri hakları: e-posta, şifre, iki adımlı doğrulama, silme, demo kısıtı. */
class ProfilePagesTest extends TestCase
{
    use RefreshDatabase;

    /** Testte kullanılan uydurma şifre; gerçek bir şifre değildir. */
    private const PASS = 'Deneme-Parola-2026!x';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'kisi@example.test', 'password' => Hash::make(self::PASS)]);
    }

    private function totp(User $user): string
    {
        $t = app(Totp::class);

        return $t->codeAt((string) $user->fresh()->two_factor_secret, $t->step());
    }

    private function enable2fa(): void
    {
        $this->actingAs($this->user)->post('/profile/iki-adim', ['password' => self::PASS]);
        $this->actingAs($this->user)->post('/profile/iki-adim/onay', ['code' => $this->totp($this->user)]);
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());
    }

    // --- Güvenlik özeti ---

    public function test_security_summary_picks_the_most_urgent_step(): void
    {
        $u = new User(['email' => 'a@example.test']);
        $this->assertSame('twoFactor', AccountSecurity::summary($u)['next']);

        $u->forceFill(['two_factor_secret' => 'X', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['a', 'b']]);
        $s = AccountSecurity::summary($u);
        $this->assertSame(['recoveryCodes', 2], [$s['next'], $s['codesLeft']]);

        $u->forceFill(['two_factor_recovery_codes' => ['a', 'b', 'c'], 'pending_email' => 'yeni@example.test']);
        $this->assertSame('email', AccountSecurity::summary($u)['next']);

        $u->forceFill(['deletion_scheduled_at' => now()->addDays(7)]);
        $this->assertSame('deletion', AccountSecurity::summary($u)['next']);

        $u->forceFill(['deletion_scheduled_at' => null, 'pending_email' => null]);
        $this->assertNull(AccountSecurity::summary($u)['next']);
    }

    /** Kapalıyken uyarı simgesinin yanında "açık" yazıyordu. */
    public function test_security_list_names_the_problem_instead_of_the_goal(): void
    {
        $this->actingAs($this->user)->get('/profile')->assertOk()
            ->assertSee(__('web.profile.issues.twoFactor'))
            ->assertDontSee(__('web.profile.checks.twoFactor'))
            ->assertDontSee(__('web.profile.checks.recoveryCodes'));

        $this->enable2fa();
        $this->actingAs($this->user->fresh())->get('/profile')->assertOk()
            ->assertSee(__('web.profile.checks.twoFactor'))
            ->assertSee(__('web.profile.checks.recoveryCodes'))
            ->assertDontSee(__('web.profile.issues.twoFactor'));
    }

    // --- Hesap bilgileri ---

    public function test_name_changes_without_password_and_email_change_needs_it(): void
    {
        $this->actingAs($this->user)->put('/profile', ['name' => 'Yeni Ad', 'email' => 'kisi@example.test'])
            ->assertSessionHas('status', __('profile.account.updated'));
        $this->assertSame('Yeni Ad', $this->user->fresh()->name);

        $this->actingAs($this->user)->put('/profile', ['name' => 'Yeni Ad', 'email' => 'yeni@example.test'])
            ->assertSessionHasErrorsIn('profile', 'current_password');
        $this->assertNull($this->user->fresh()->pending_email);

        $this->actingAs($this->user)->put('/profile', ['name' => 'Yeni Ad', 'email' => 'yeni@example.test', 'current_password' => self::PASS])
            ->assertSessionHas('status', __('profile.account.verificationSent'));
        $this->assertSame('yeni@example.test', $this->user->fresh()->pending_email);
        $this->assertSame('kisi@example.test', $this->user->fresh()->email);
    }

    public function test_email_link_does_nothing_until_confirmed(): void
    {
        $token = str_repeat('a', 64);
        $this->user->forceFill(['pending_email' => 'yeni@example.test', 'email_change_token' => hash('sha256', $token), 'email_change_expires_at' => now()->addHour()])->save();

        // Bağlantıyı açmak (önizleyiciler de açar) belirteci tüketmez.
        $this->get('/email-dogrula?token='.$token)->assertOk()->assertSee(__('web.emailChange.submit'));
        $this->assertSame('kisi@example.test', $this->user->fresh()->email);

        $this->post('/email-dogrula', ['token' => $token])->assertRedirect(route('login'));
        $this->assertSame('yeni@example.test', $this->user->fresh()->email);

        $this->get('/email-dogrula?token=<script>')->assertOk()->assertSee(__('web.emailChange.invalid'))->assertDontSee('<script>', false);
        // İkinci kez: tek kullanımlık.
        $this->post('/email-dogrula', ['token' => $token])->assertRedirect(route('email-change.show'))->assertSessionHasErrors('token');
    }

    // --- Şifre ---

    public function test_password_change_ends_other_sessions(): void
    {
        // Öteki oturumlar yalnızca veritabanı oturumlarında silinebilir (canlıdaki sürücü).
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'baska-cihaz', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->user)->put('/profile/sifre', ['current_password' => 'yanlis', 'password' => 'Yeni-Parola-2026!z', 'password_confirmation' => 'Yeni-Parola-2026!z'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->assertTrue(DB::table('sessions')->where('id', 'baska-cihaz')->exists());

        $this->actingAs($this->user)->put('/profile/sifre', ['current_password' => self::PASS, 'password' => 'Yeni-Parola-2026!z', 'password_confirmation' => 'Yeni-Parola-2026!z'])
            ->assertSessionHas('status', __('profile.password.changed'));
        $this->assertTrue(Hash::check('Yeni-Parola-2026!z', $this->user->fresh()->password));
        $this->assertFalse(DB::table('sessions')->where('id', 'baska-cihaz')->exists());
    }

    // --- İki adımlı doğrulama ---

    public function test_two_factor_secret_is_shown_only_once(): void
    {
        $this->actingAs($this->user)->post('/profile/iki-adim', ['password' => 'yanlis'])->assertSessionHasErrorsIn('twoFactor', 'password');
        $this->assertNull($this->user->fresh()->two_factor_secret);

        $this->actingAs($this->user)->post('/profile/iki-adim', ['password' => self::PASS]);
        $secret = (string) $this->user->fresh()->two_factor_secret;
        $chunked = trim(chunk_split($secret, 4, ' '));

        $this->actingAs($this->user)->withSession(['twoFactorSetup' => true])->get('/profile')->assertSee($chunked);
        // Flaş olmadan (sayfayı sonra yeniden açınca) anahtar görünmez.
        $this->actingAs($this->user)->get('/profile')->assertDontSee($chunked)->assertSee(__('web.profile.setupPending'));

        $this->actingAs($this->user)->delete('/profile/iki-adim/kurulum');
        $this->assertNull($this->user->fresh()->two_factor_secret);
    }

    public function test_two_factor_enable_shows_codes_once_and_disable_needs_code(): void
    {
        $this->actingAs($this->user)->post('/profile/iki-adim', ['password' => self::PASS]);
        $this->actingAs($this->user)->post('/profile/iki-adim/onay', ['code' => '000000'])->assertSessionHasErrorsIn('twoFactor');
        $this->assertFalse($this->user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->user)->post('/profile/iki-adim/onay', ['code' => $this->totp($this->user)])
            ->assertSessionHas('recoveryCodes');
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->user)->delete('/profile/iki-adim', ['password' => self::PASS, 'code' => '000000'])->assertSessionHasErrorsIn('twoFactor', 'code');
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->user)->post('/profile/iki-adim/kodlar', ['password' => self::PASS])->assertSessionHas('recoveryCodes');
    }

    // --- Veri hakları ---

    public function test_export_needs_password_and_downloads_json(): void
    {
        $this->actingAs($this->user)->post('/profile/veriler', ['password' => 'yanlis'])->assertSessionHasErrorsIn('export', 'password');

        $r = $this->actingAs($this->user)->post('/profile/veriler', ['password' => self::PASS])->assertOk();
        $this->assertStringContainsString('attachment; filename=financemaster-', (string) $r->headers->get('content-disposition'));
        $this->assertStringContainsString('kisi@example.test', $r->streamedContent());
    }

    public function test_deletion_needs_password_typed_email_and_can_be_cancelled(): void
    {
        $this->actingAs($this->user)->post('/profile/silme', ['password' => self::PASS, 'confirm_email' => 'baska@example.test'])
            ->assertSessionHasErrorsIn('deletion', 'confirm_email');
        $this->assertNull($this->user->fresh()->deletion_scheduled_at);

        $this->actingAs($this->user)->post('/profile/silme', ['password' => self::PASS, 'confirm_email' => ' KISI@example.test '])
            ->assertSessionHas('status');
        $this->assertNotNull($this->user->fresh()->deletion_scheduled_at);

        // Uyarı her sayfada.
        $this->actingAs($this->user->fresh())->get('/settings')->assertSee(__('dataRights.banner.cancel'));

        $this->actingAs($this->user)->delete('/profile/silme')->assertSessionHas('status', __('dataRights.banner.cancelled'));
        $this->assertNull($this->user->fresh()->deletion_scheduled_at);
    }

    public function test_deletion_with_two_factor_needs_a_valid_code(): void
    {
        $this->enable2fa();
        $this->travel(1)->minutes();

        $this->actingAs($this->user)->post('/profile/silme', ['password' => self::PASS, 'confirm_email' => 'kisi@example.test', 'code' => '000000'])
            ->assertSessionHasErrorsIn('deletion', 'code');
        $this->assertNull($this->user->fresh()->deletion_scheduled_at);

        $this->actingAs($this->user)->post('/profile/silme', ['password' => self::PASS, 'confirm_email' => 'kisi@example.test', 'code' => $this->totp($this->user)]);
        $this->assertNotNull($this->user->fresh()->deletion_scheduled_at);
    }

    public function test_immediate_deletion_logs_out(): void
    {
        config(['accounts.deletion_grace_days' => 0]);

        $this->actingAs($this->user)->post('/profile/silme', ['password' => self::PASS, 'confirm_email' => 'kisi@example.test'])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(User::find($this->user->id));
    }

    // --- Fotoğraf ---

    public function test_photo_upload_rejects_non_images(): void
    {
        Storage::fake('public');

        $this->actingAs($this->user)->post('/profile/fotograf', ['profile_photo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])
            ->assertSessionHasErrorsIn('photo', 'profile_photo');
        $this->assertNull($this->user->fresh()->profile_photo);

        $this->actingAs($this->user)->post('/profile/fotograf', [
            // Gerçek 1×1 PNG baytları: GD eklentisi olmayan ortamda da çalışır.
            'profile_photo' => UploadedFile::fake()->createWithContent('yuz.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ])
            ->assertSessionHas('status', __('profile.photo.updated'));
        $this->assertNotNull($this->user->fresh()->profile_photo);
        Storage::disk('public')->assertExists($this->user->fresh()->profile_photo);
    }

    // --- Demo ---

    public function test_demo_account_cannot_touch_identity_or_security(): void
    {
        $demo = User::factory()->create(['is_demo' => true, 'password' => Hash::make(self::PASS), 'name' => 'Demo']);

        foreach ([
            ['put', '/profile', ['name' => 'Değişti', 'email' => $demo->email]],
            ['put', '/profile/sifre', ['current_password' => self::PASS, 'password' => 'Yeni-Parola-2026!z', 'password_confirmation' => 'Yeni-Parola-2026!z']],
            ['post', '/profile/iki-adim', ['password' => self::PASS]],
            ['post', '/profile/veriler', ['password' => self::PASS]],
            ['post', '/profile/silme', ['password' => self::PASS, 'confirm_email' => $demo->email]],
        ] as [$method, $url, $data]) {
            $this->actingAs($demo)->{$method}($url, $data)->assertRedirect()->assertSessionHasErrors('demo');
        }

        $fresh = $demo->fresh();
        $this->assertSame('Demo', $fresh->name);
        $this->assertTrue(Hash::check(self::PASS, $fresh->password));
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->deletion_scheduled_at);
        $this->actingAs($demo)->get('/profile')->assertOk()->assertSee(__('profile.demo.locked'));
    }

    public function test_user_text_is_escaped(): void
    {
        $this->user->forceFill(['name' => '<script>alert(1)</script>'])->save();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->actingAs($this->user)->get('/profile')->assertOk()->getContent());
    }
}
