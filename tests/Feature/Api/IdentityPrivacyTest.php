<?php

namespace Tests\Feature\Api;

use App\Models\ImportTemplate;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Notifications\VerifyEmailChangeNotification;
use App\Services\Auth\Totp;
use App\Services\Users\AccountEraser;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Kimlik, güvenlik ve KVKK denetiminin bulguları (Paket 3).
 */
class IdentityPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private const EMAIL = 'ayse@example.test';

    private User $user;

    private int $ip = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD, 'name' => 'Ayşe']);
    }

    /** Her çağrı yeni bir IP'den: IP başına sınırlar devreye girmesin. */
    private function fromNewIp(): static
    {
        $this->ip++;

        return $this->withServerVariables(['REMOTE_ADDR' => '10.9.'.intdiv($this->ip, 250).'.'.($this->ip % 250 + 1)]);
    }

    private function login(string $password, string $email = self::EMAIL): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->fromNewIp()->postJson('/api/v1/login', ['email' => $email, 'password' => $password]);
    }

    /** @return array<string, mixed> */
    private function apiLogLines(): array
    {
        $path = storage_path('logs/test-api-'.getmypid().'.log');

        return is_file($path) ? [(string) file_get_contents($path)] : [''];
    }

    private function captureApiLog(): void
    {
        $path = storage_path('logs/test-api-'.getmypid().'.log');
        @unlink($path);
        config(['logging.channels.api' => ['driver' => 'single', 'path' => $path, 'level' => 'debug']]);
        Log::forgetChannel('api');
    }

    private function enableTwoFactor(): string
    {
        $totp = app(Totp::class);
        $secret = $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])->assertOk()->json('data.secret');
        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/confirm', ['code' => $totp->codeAt($secret, $totp->step())])->assertOk();
        $this->travel(30)->seconds();

        return $secret;
    }

    // --- K1: hesap başına giriş sınırı ---

    public function test_one_account_cannot_be_guessed_from_many_ips(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->login('yanlis-'.$i)->assertUnprocessable();
        }

        // 31. deneme yeni bir IP'den ve doğru parolayla bile beklemeli.
        $this->login(self::PASSWORD)->assertTooManyRequests();
    }

    public function test_account_limit_does_not_reveal_whether_the_address_exists(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->login('yanlis-'.$i, 'olmayan@example.test')->assertUnprocessable();
        }

        $this->login('yanlis', 'olmayan@example.test')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->login('yanlis', 'OLMAYAN@example.test ')->assertTooManyRequests();
        Notification::assertNothingSent();
    }

    public function test_successful_logins_do_not_use_up_the_account_limit(): void
    {
        for ($i = 0; $i < 29; $i++) {
            $this->login('yanlis-'.$i)->assertUnprocessable();
        }
        for ($i = 0; $i < 5; $i++) {
            $this->login(self::PASSWORD)->assertOk();
        }

        $this->login('yanlis')->assertUnprocessable();
        $this->login('yanlis')->assertTooManyRequests();
    }

    public function test_password_reset_lifts_the_account_limit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->login('yanlis-'.$i);
        }
        $this->login(self::PASSWORD)->assertTooManyRequests();

        $token = Password::broker()->createToken($this->user);
        $this->fromNewIp()->postJson('/api/v1/reset-password', [
            'email' => self::EMAIL, 'token' => $token, 'password' => 'Yepyeni-sifre-2026', 'password_confirmation' => 'Yepyeni-sifre-2026',
        ])->assertOk();

        $this->login('Yepyeni-sifre-2026')->assertOk();
    }

    public function test_repeated_failed_logins_warn_the_owner_once(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->login('yanlis-'.$i);
        }

        Notification::assertSentToTimes($this->user, AccountSecurityNotification::class, 1);
        Notification::assertSentTo($this->user, AccountSecurityNotification::class, fn ($n) => $n->event === AccountSecurityNotification::FAILED_LOGINS);
    }

    // --- K2: iki adımlı doğrulamada hesap başına sayaç ---

    public function test_two_factor_guessing_locks_the_account_temporarily(): void
    {
        $secret = $this->enableTwoFactor();
        Notification::fake();

        for ($i = 0; $i < 10; $i++) {
            $challenge = $this->login(self::PASSWORD)->assertOk()->json('data.challenge');
            $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable();
        }

        $totp = app(Totp::class);
        $challenge = $this->login(self::PASSWORD)->json('data.challenge');
        $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => $totp->codeAt($secret, $totp->step())])
            ->assertTooManyRequests();
        Notification::assertSentTo($this->user, AccountSecurityNotification::class, fn ($n) => $n->event === AccountSecurityNotification::TWO_FACTOR_LOCKED);

        // Kilit 15 dakika sonra kalkar.
        $this->travel(16)->minutes();
        $challenge = $this->login(self::PASSWORD)->json('data.challenge');
        $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => $totp->codeAt($secret, $totp->step())])
            ->assertOk();
    }

    public function test_correct_code_resets_the_two_factor_counter(): void
    {
        $secret = $this->enableTwoFactor();
        $totp = app(Totp::class);
        $wrongCodes = function (int $times) {
            for ($i = 0; $i < $times; $i++) {
                $challenge = $this->login(self::PASSWORD)->json('data.challenge');
                $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable();
            }
        };

        $wrongCodes(9);
        $challenge = $this->login(self::PASSWORD)->json('data.challenge');
        $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => $totp->codeAt($secret, $totp->step())])->assertOk();

        // Gerçek kullanıcı girişini tamamladı: sonraki yanlış kodlar sıfırdan sayılır.
        $wrongCodes(5);
        $this->travel(30)->seconds();
        $challenge = $this->login(self::PASSWORD)->json('data.challenge');
        $this->fromNewIp()->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => $totp->codeAt($secret, $totp->step())])->assertOk();
    }

    // --- K3: yavaş sorgu günlüğü değer yazmaz ---

    public function test_slow_query_log_does_not_contain_bound_values(): void
    {
        $this->captureApiLog();
        event(new QueryExecuted('select * from users where email = ?', ['gizli@example.test'], 250.0, DB::connection()));

        $log = $this->apiLogLines()[0];
        $this->assertStringContainsString('SLOW_QUERY', $log);
        $this->assertStringNotContainsString('gizli@example.test', $log);
    }

    // --- K4: API günlüğü kişisel veri yazmaz ---

    public function test_api_log_keeps_field_names_but_not_personal_values(): void
    {
        $this->captureApiLog();
        $this->actingAs($this->user)->putJson('/api/v1/profile', ['name' => 'Ayşe Kayagizli', 'email' => self::EMAIL])->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/transactions?search=kirasoyadi&per_page=5')->assertOk();
        $this->actingAs($this->user)->postJson('/api/v1/transaction-rules', ['pattern' => 'eczanegizli', 'category_id' => 999999]);

        $log = $this->apiLogLines()[0];
        foreach (['Kayagizli', 'kirasoyadi', 'eczanegizli'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('API_REQUEST', $log);
        $this->assertStringContainsString('pattern', $log, 'Alan adları hata ayıklama için kalır.');
    }

    // --- K5: e-posta değişikliği oltalama aracı olmamalı ---

    public function test_email_change_mail_has_a_fixed_greeting(): void
    {
        $this->user->forceFill(['name' => 'Ödül kazandınız: kotu.example'])->save();
        $this->actingAs($this->user)->putJson('/api/v1/profile', ['name' => 'Ayşe', 'email' => 'hedef@example.test', 'current_password' => self::PASSWORD])->assertOk();

        Notification::assertSentOnDemand(VerifyEmailChangeNotification::class, function (VerifyEmailChangeNotification $n, array $channels, AnonymousNotifiable $to) {
            $mail = $n->toMail($to);

            return $mail->greeting === 'Merhaba,'
                && ! str_contains(json_encode([$mail->greeting, $mail->introLines, $mail->outroLines]) ?: '', 'kotu.example');
        });
    }

    public function test_one_address_receives_a_limited_number_of_change_links(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $other = User::factory()->create(['password' => self::PASSWORD]);
            $this->actingAs($other)->putJson('/api/v1/profile', ['name' => 'X', 'email' => 'kurban@example.test', 'current_password' => self::PASSWORD])->assertOk();
        }

        $this->actingAs($this->user)->putJson('/api/v1/profile', ['name' => 'Ayşe', 'email' => 'kurban@example.test', 'current_password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        Notification::assertSentTimes(VerifyEmailChangeNotification::class, 3);
    }

    // --- K6: başarısız kuyruk işleri ---

    public function test_failed_jobs_are_pruned_and_removed_with_the_account(): void
    {
        $insert = fn (string $payload) => DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => $payload, 'exception' => 'x', 'failed_at' => now(),
        ]);
        $insert('{"data":{"to":"'.self::EMAIL.'"}}');
        $insert('{"data":{"to":"baskasi@example.test"}}');

        app(AccountEraser::class)->erase($this->user);

        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertStringContainsString('baskasi@example.test', (string) DB::table('failed_jobs')->value('payload'));

        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        $this->assertStringContainsString('queue:prune-failed', $commands);
        $this->assertStringContainsString('sanctum:prune-expired', $commands);
    }

    // --- K7: mevcut parola denemeleri ortak sayaçta ---

    public function test_guessing_the_current_password_ends_every_session(): void
    {
        $token = $this->user->createToken('telefon')->plainTextToken;
        $other = $this->user->createToken('tablet');
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($auth)->postJson('/api/v1/profile/two-factor', ['password' => 'yanlis1'])->assertUnprocessable();
        $this->withHeaders($auth)->postJson('/api/v1/profile/two-factor', ['password' => 'yanlis2'])->assertUnprocessable();
        $this->withHeaders($auth)->putJson('/api/v1/profile/password', ['current_password' => 'yanlis3', 'password' => 'Yeni-sifre-12345', 'password_confirmation' => 'Yeni-sifre-12345'])->assertUnprocessable();
        $this->withHeaders($auth)->postJson('/api/v1/profile/export', ['password' => 'yanlis4'])->assertUnprocessable();
        $this->withHeaders($auth)->postJson('/api/v1/profile/two-factor', ['password' => 'yanlis5']);

        $this->assertSame(0, $this->user->tokens()->count(), 'Bütün belirteçler iptal edilmeli.');
        Notification::assertSentTo($this->user, AccountSecurityNotification::class, fn ($n) => $n->event === AccountSecurityNotification::PASSWORD_GUESSING);
        $this->app['auth']->forgetGuards();
        $this->withHeaders($auth)->getJson('/api/v1/profile')->assertUnauthorized();
        unset($other);
    }

    // --- K8: hesabın varlığı yanıt süresinden anlaşılmasın ---

    public function test_unknown_email_still_costs_a_password_hash_check(): void
    {
        Hash::spy();
        $this->login('herhangi', 'olmayan@example.test')->assertUnprocessable();

        Hash::shouldHaveReceived('check')->once();
    }

    // --- K9: iki adımlı doğrulama açılınca diğer oturumlar kapanır ---

    public function test_enabling_two_factor_ends_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $current = $this->user->createToken('telefon');
        $this->user->createToken('tablet');
        DB::table('sessions')->insert(['id' => 'eski-oturum', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        $auth = ['Authorization' => 'Bearer '.$current->plainTextToken];

        $totp = app(Totp::class);
        $secret = $this->withHeaders($auth)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])->assertOk()->json('data.secret');
        $this->withHeaders($auth)->postJson('/api/v1/profile/two-factor/confirm', ['code' => $totp->codeAt($secret, $totp->step())])->assertOk();

        $this->assertSame([$current->accessToken->id], $this->user->tokens()->pluck('id')->all());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->user->id)->count());
    }

    // --- K11: hesap silme bütün kullanıcı tablolarını açıkça siler ---

    public function test_purge_removes_templates_patterns_and_receipts(): void
    {
        $template = new ImportTemplate;
        $template->forceFill(['user_id' => $this->user->id, 'fingerprint' => str_repeat('a', 64), 'name' => 'Banka', 'headers' => ['Tarih', 'Tutar'], 'mapping' => [], 'invert' => false, 'uses' => 1])->save();
        $pattern = new SmsPattern;
        $pattern->forceFill(['user_id' => $this->user->id, 'fingerprint' => str_repeat('b', 64), 'class' => 'purchase', 'roles' => [], 'uses' => 1])->save();
        $receipt = new SmsReceipt;
        $receipt->forceFill(['user_id' => $this->user->id, 'digest' => str_repeat('c', 64), 'created_at' => now()])->save();

        // Demo temizliği kullanıcı satırını bırakır; yabancı anahtarın basamaklı silmesine güvenilemez.
        app(AccountEraser::class)->purgeData($this->user);

        $this->assertSame(0, ImportTemplate::where('user_id', $this->user->id)->count());
        $this->assertSame(0, SmsPattern::where('user_id', $this->user->id)->count());
        $this->assertSame(0, SmsReceipt::where('user_id', $this->user->id)->count());
    }

    // --- K12: dışa aktarmada fotoğraf ve oturumlar; fotoğrafta konum bilgisi kalmaz ---

    public function test_export_includes_photo_and_sessions(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $this->user->forceFill(['profile_photo' => 'profile-photos/a.png'])->save();
        $this->user->createToken('telefon');
        DB::table('sessions')->insert(['id' => 'oturum-1', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Firefox', 'payload' => 'gizli', 'last_activity' => time()]);
        $other = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'oturum-2', 'user_id' => $other->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'BaskasininTarayicisi', 'payload' => '', 'last_activity' => time()]);
        $other->createToken('baskasinin-belirteci');

        $json = json_decode($this->actingAs($this->user)->post('/api/v1/profile/export', ['password' => self::PASSWORD], ['Accept' => 'application/json'])
            ->assertOk()->streamedContent(), true);

        $this->assertStringStartsWith('data:image/png;base64,', $json['profile']['profile_photo']);
        $this->assertSame(['Firefox'], array_column($json['sessions'], 'user_agent'));
        $this->assertSame(['telefon'], array_column($json['api_tokens'], 'name'));
        $raw = json_encode($json);
        $this->assertStringNotContainsString('gizli', (string) $raw, 'Oturum içeriği dışa aktarılmaz.');
        $this->assertStringNotContainsString('"token"', (string) $raw);
    }

    public function test_uploaded_photo_loses_its_location_metadata(): void
    {
        Storage::fake('public');
        $jpeg = self::jpegWithExif();
        $this->assertStringContainsString('GPSLatitude', $jpeg);

        $this->actingAs($this->user)->post('/api/v1/profile/photo', [
            'profile_photo' => UploadedFile::fake()->createWithContent('foto.jpg', $jpeg),
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $stored = Storage::disk('public')->get((string) $this->user->fresh()->profile_photo);
        $this->assertStringStartsWith("\xFF\xD8", $stored);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
        $this->assertNotFalse(getimagesizefromstring($stored), 'Görüntü bozulmamalı.');
    }

    public function test_unreadable_photo_is_rejected_and_not_stored(): void
    {
        Storage::fake('public');
        $broken = substr(self::jpegWithExif(), 0, 40);

        $this->actingAs($this->user)->post('/api/v1/profile/photo', [
            'profile_photo' => UploadedFile::fake()->createWithContent('foto.jpg', $broken),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('profile_photo');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull($this->user->fresh()->profile_photo);
    }

    /** 1×1 JPEG, içine konum yazılı bir EXIF (APP1) bölümü eklenmiş. */
    private static function jpegWithExif(): string
    {
        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=');
        $exif = "Exif\0\0".'GPSLatitude 41.0082 GPSLongitude 28.9784';
        $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }
}
