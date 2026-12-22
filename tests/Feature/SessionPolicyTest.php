<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Oturum kuralı web ve API'de aynı: öteki cihazlar kapanır, değişikliği yapan cihaz kalır (ADR 0049). */
class SessionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private const NEW = ['current_password' => self::PASSWORD, 'password' => 'Yeni-Parola-2026!z', 'password_confirmation' => 'Yeni-Parola-2026!z'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        config(['session.driver' => 'database']); // Canlıdaki sürücü; öteki oturumlar yalnızca burada silinebilir.
        $this->user = User::factory()->create(['password' => self::PASSWORD]);
        $this->user->createToken('tablet');
        DB::table('sessions')->insert(['id' => 'baska-cihaz', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);
        $other = User::factory()->create();
        $other->createToken('baskasi');
        DB::table('sessions')->insert(['id' => 'baska-kullanici', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()]);
    }

    /** @return array<string, array{string}> */
    public static function changes(): array
    {
        return ['şifre' => ['password'], '2FA açma' => ['enable'], '2FA kapatma' => ['disable']];
    }

    #[DataProvider('changes')]
    public function test_web_change_ends_every_other_device(string $change): void
    {
        $data = $this->prepare($change);
        $this->actingAs($this->user)->get('/profile')->assertOk();
        $before = session()->getId();

        $response = match ($change) {
            'password' => $this->put('/profile/sifre', $data),
            'enable' => $this->post('/profile/iki-adim/onay', $data),
            'disable' => $this->delete('/profile/iki-adim', $data),
        };
        $response->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([], $this->user->tokens()->pluck('name')->all());
        $this->assertOnlySessionLeft(session()->getId());
        $this->assertNotSame($before, session()->getId(), 'Oturum kimliği yenilenmeli.');
        $this->get('/profile')->assertOk();
    }

    #[DataProvider('changes')]
    public function test_api_token_change_keeps_only_that_token(string $change): void
    {
        $data = $this->prepare($change);
        $this->withToken($this->user->createToken('bu-cihaz')->plainTextToken);

        $this->api($change, $data)->assertOk();

        $this->assertSame(['bu-cihaz'], $this->user->tokens()->pluck('name')->all());
        $this->assertSame(['baska-kullanici'], DB::table('sessions')->pluck('id')->all());
    }

    #[DataProvider('changes')]
    public function test_spa_change_keeps_only_that_session(string $change): void
    {
        $data = $this->prepare($change);
        $this->withHeaders(['Origin' => config('app.url'), 'Referer' => config('app.url')]);
        $this->actingAs($this->user, 'web');

        $this->api($change, $data)->assertOk();

        $this->assertSame([], $this->user->tokens()->pluck('name')->all());
        $this->assertOnlySessionLeft(session()->getId());
    }

    /** @return array<string, string> */
    private function prepare(string $change): array
    {
        if ($change === 'password') {
            return self::NEW;
        }
        $totp = app(Totp::class);
        $secret = $totp->generateSecret();
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => $change === 'disable' ? now() : null])->save();

        return ['password' => self::PASSWORD, 'code' => $totp->codeAt($secret, $totp->step())];
    }

    /** @param  array<string, string>  $data */
    private function api(string $change, array $data): TestResponse
    {
        return match ($change) {
            'password' => $this->putJson('/api/v1/profile/password', $data),
            'enable' => $this->postJson('/api/v1/profile/two-factor/confirm', $data),
            'disable' => $this->deleteJson('/api/v1/profile/two-factor', $data),
        };
    }

    private function assertOnlySessionLeft(string $current): void
    {
        $left = DB::table('sessions')->where('user_id', $this->user->id)->pluck('id')->all();
        $this->assertNotContains('baska-cihaz', $left);
        $this->assertSame([], array_values(array_diff($left, [$current])));
        $this->assertTrue(DB::table('sessions')->where('id', 'baska-kullanici')->exists(), 'Başka kullanıcıya dokunulmaz.');
        $this->assertTrue(Str::length($current) === 40);
    }
}
