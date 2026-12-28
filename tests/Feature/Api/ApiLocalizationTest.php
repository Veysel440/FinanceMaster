<?php

namespace Tests\Feature\Api;

use App\Models\User;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/** API iletileri kullanıcının dilinde döner; Türkçe metin çeviri anahtarıdır. */
class ApiLocalizationTest extends TestCase
{
    use RefreshDatabase;

    /** Klasördeki PHP dosyalarının birleşik kaynağı. */
    private function source(string $directory): string
    {
        $code = '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
            $code .= file_get_contents((string) $file);
        }

        return $code;
    }

    public function test_every_turkish_key_has_an_english_text(): void
    {
        $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
        preg_match_all("/(?:\b__|notFound)\('((?:[^'\\\\]|\\\\.)+)'/u", $this->source(''), $found);
        $keys = array_unique(array_filter(array_map(stripslashes(...), $found[1]), fn (string $key) => preg_match('/[çğıöşüÇĞİÖŞÜ]| [^ ]+.*\.$/u', $key) === 1));

        $this->assertGreaterThan(150, count($keys));
        $this->assertSame([], array_values(array_diff($keys, array_keys($english))));
        foreach ($keys as $key) {
            preg_match_all('/:[a-z]+/', $key, $names);
            foreach ($names[0] as $name) {
                $this->assertStringContainsString($name, $english[$key]);
            }
        }
    }

    public function test_controllers_have_no_untranslated_message(): void
    {
        $this->assertDoesNotMatchRegularExpression("/'message' => ['\"]/", $this->source('Http/Controllers/Api'));
    }

    public function test_messages_follow_the_users_language(): void
    {
        $turkish = User::factory()->create(['locale' => 'tr']);
        $english = User::factory()->create(['locale' => 'en']);
        foreach ([[$turkish, 'Hesap eklendi.', 'Hesap bulunamadı.'], [$english, 'Account added.', 'Account not found.']] as [$user, $added, $missing]) {
            $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY'])->assertCreated()->assertJsonPath('message', $added);
            $this->putJson('/api/v1/accounts/999999', ['name' => 'X', 'type' => 'bank'])->assertNotFound()
                ->assertJsonPath('message', $missing)->assertJsonPath('code', 'not_found');
        }
    }

    /** Oturumsuz uçlar telefonun dilini istekten alır; söylenmezse sunucunun dili kalır. */
    public function test_guest_messages_follow_the_language_of_the_request(): void
    {
        $login = ['email' => 'yok@example.test', 'password' => 'yanlis'];
        app()->setLocale('tr');
        $this->postJson('/api/v1/login', $login)->assertJsonPath('errors.email.0', 'E-posta veya şifre hatalı.');
        $this->postJson('/api/v1/login', [...$login, 'locale' => 'en'])->assertJsonPath('errors.email.0', 'Wrong email or password.');
        app()->setLocale('tr');
        $this->postJson('/api/v1/forgot-password', ['locale' => 'en'])->assertJsonPath('errors.email.0', 'The email field is required.');
        app()->setLocale('tr');
        $this->postJson('/api/v1/login', [...$login, 'locale' => ['en']])->assertUnprocessable()->assertJsonValidationErrors('locale');

        $account = ['name' => 'Ada', 'password' => 'uzun-ve-guvenli-bir-parola', 'password_confirmation' => 'uzun-ve-guvenli-bir-parola'];
        $this->postJson('/api/v1/register', [...$account, 'email' => 'en@example.test', 'locale' => 'en'])->assertCreated()->assertJsonPath('data.user.locale', 'en');
        $this->postJson('/api/v1/register', [...$account, 'email' => 'tr@example.test'])->assertCreated()->assertJsonPath('data.user.locale', 'tr');
    }
}
