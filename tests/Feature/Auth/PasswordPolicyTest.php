<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\NotPwnedVerifier;
use Tests\TestCase;

/**
 * Sızmış parola denetimi (Have I Been Pwned, k-anonimlik). Gerçek servise
 * istek atılmaz; yanıtlar sahtedir.
 */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const BREACHED = 'sizmis-parola-1';

    private const SAFE = 'kimsenin-bilmedigi-uzun-parola-7';

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.password_policy.check_breached' => true]);
    }

    /** HIBP aralık yanıtı: verilen parolanın özeti listede (ya da değil). */
    private function fakeHibp(?string $breached = self::BREACHED, int $count = 4021): void
    {
        $line = function (string $password, int $count): string {
            return substr(strtoupper(sha1($password)), 5).':'.$count;
        };

        Http::fake(['api.pwnedpasswords.com/range/*' => Http::response(implode("\r\n", array_filter([
            '0018A45C4D1DEF81644B54AB7F969B88D65:1',
            $breached !== null ? $line($breached, $count) : null,
            '00D4F6E8FA6EECAD2A3AA415EEC418D38EC:0', // dolgu satırı (Add-Padding)
        ])))]);
    }

    /** @return array<string, string> */
    private function registration(string $password): array
    {
        return [
            'name' => 'Deniz',
            'email' => 'deniz@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    public function test_registration_rejects_a_breached_password(): void
    {
        $this->fakeHibp();

        $this->postJson('/api/v1/register', $this->registration(self::BREACHED))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'deniz@example.test']);
    }

    public function test_registration_accepts_a_password_not_in_the_list(): void
    {
        $this->fakeHibp();

        $this->postJson('/api/v1/register', $this->registration(self::SAFE))->assertCreated();
    }

    public function test_only_a_five_character_hash_prefix_leaves_the_server(): void
    {
        $this->fakeHibp();

        $this->postJson('/api/v1/register', $this->registration(self::SAFE))->assertCreated();

        $hash = strtoupper(sha1(self::SAFE));
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($hash) {
            $url = $request->url();

            return $url === 'https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5)
                && $request->method() === 'GET'
                && $request->body() === ''
                && ! str_contains($url, substr($hash, 5))
                && ! str_contains($url, self::SAFE)
                && $request->hasHeader('Add-Padding', 'true');
        });
    }

    public function test_unreachable_service_does_not_block_registration(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('Service Unavailable', 503)]);

        $this->postJson('/api/v1/register', $this->registration(self::SAFE))->assertCreated();
    }

    public function test_connection_failure_does_not_block_registration(): void
    {
        Http::fake(fn () => throw new ConnectionException('Zaman aşımı'));

        $this->postJson('/api/v1/register', $this->registration(self::SAFE))->assertCreated();
    }

    public function test_service_waits_at_most_a_few_seconds(): void
    {
        $verifier = app(UncompromisedVerifier::class);
        $this->assertInstanceOf(NotPwnedVerifier::class, $verifier);

        $timeout = (new \ReflectionProperty($verifier, 'timeout'))->getValue($verifier);
        $this->assertSame(3, $timeout);
    }

    public function test_password_change_rejects_a_breached_password(): void
    {
        $this->fakeHibp();
        $user = User::factory()->create(['password' => 'eski-sifre-123']);

        $this->actingAs($user)->putJson('/api/v1/profile/password', [
            'current_password' => 'eski-sifre-123',
            'password' => self::BREACHED,
            'password_confirmation' => self::BREACHED,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('eski-sifre-123', $user->fresh()->password));
    }

    public function test_password_reset_rejects_a_breached_password(): void
    {
        $this->fakeHibp();
        Notification::fake();
        $user = User::factory()->create(['email' => 'ayse@example.test', 'password' => 'eski-sifre-123']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/reset-password', [
            'email' => 'ayse@example.test',
            'token' => $token,
            'password' => self::BREACHED,
            'password_confirmation' => self::BREACHED,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('eski-sifre-123', $user->fresh()->password));
    }

    public function test_error_message_follows_the_locale(): void
    {
        $this->fakeHibp();

        foreach (['tr' => 'sızıntı', 'en' => 'data leak'] as $locale => $expected) {
            config(['app.locale' => $locale]);
            app()->setLocale($locale);

            $message = $this->postJson('/api/v1/register', $this->registration(self::BREACHED))
                ->json('errors.password.0');

            $this->assertStringContainsString($expected, (string) $message, $locale);
        }
    }

    public function test_short_and_overlong_passwords_are_rejected_without_asking_the_service(): void
    {
        $this->fakeHibp();

        foreach (['kisa-1', str_repeat('a', 256)] as $password) {
            $this->postJson('/api/v1/register', $this->registration($password))
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }

        $this->assertDatabaseMissing('users', ['email' => 'deniz@example.test']);
        Http::assertNothingSent();
    }

    public function test_check_can_be_turned_off(): void
    {
        config(['auth.password_policy.check_breached' => false]);
        Http::fake();

        $this->postJson('/api/v1/register', $this->registration(self::BREACHED))->assertCreated();
        Http::assertNothingSent();
    }
}
