<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tanıtım sunucusunda yeni kayıt kapatılır (REGISTRATION_ENABLED=false):
 * ziyaretçiler yalnızca demo hesabıyla dener, gerçek finansal veri girilmez.
 */
class RegistrationToggleTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $email = 'yeni@example.test'): array
    {
        return [
            'name' => 'Yeni Kullanıcı',
            'email' => $email,
            'password' => 'uzun-ve-guvenli-bir-parola',
            'password_confirmation' => 'uzun-ve-guvenli-bir-parola',
        ];
    }

    public function test_registration_is_open_by_default(): void
    {
        $this->getJson('/api/v1/registration')->assertOk()->assertExactJson(['data' => ['enabled' => true]]);
        $this->postJson('/api/v1/register', $this->payload())->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'yeni@example.test']);
    }

    public function test_status_reports_closed_registration(): void
    {
        config(['accounts.registration_enabled' => false]);

        $this->getJson('/api/v1/registration')->assertOk()->assertExactJson(['data' => ['enabled' => false]]);
    }

    public function test_closed_registration_rejects_new_accounts(): void
    {
        config(['accounts.registration_enabled' => false]);
        app()->setLocale('tr');

        $this->postJson('/api/v1/register', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Yeni hesap açma bu sunucuda kapalı.');

        $this->assertDatabaseMissing('users', ['email' => 'yeni@example.test']);
        $this->assertGuest('web');
    }

    public function test_closed_registration_does_not_reveal_existing_emails(): void
    {
        User::factory()->create(['email' => 'var@example.test']);
        config(['accounts.registration_enabled' => false]);

        // Kayıtlı ve kayıtsız adres aynı yanıtı alır; doğrulama hatası (422) dönmez.
        $known = $this->postJson('/api/v1/register', $this->payload('var@example.test'));
        $unknown = $this->postJson('/api/v1/register', $this->payload('yok@example.test'));
        $invalid = $this->postJson('/api/v1/register', []);

        foreach ([$known, $unknown, $invalid] as $response) {
            $response->assertForbidden();
            $this->assertArrayNotHasKey('errors', $response->json());
        }
        // request_id her istekte farklıdır; geri kalan yanıt birebir aynı.
        $this->assertSame(
            collect($known->json())->except('request_id')->all(),
            collect($unknown->json())->except('request_id')->all(),
        );
    }

    public function test_existing_users_can_still_log_in_when_registration_is_closed(): void
    {
        User::factory()->create(['email' => 'eski@example.test', 'password' => Hash::make('eski-kullanici-parolasi')]);
        config(['accounts.registration_enabled' => false]);

        $this->postJson('/api/v1/login', ['email' => 'eski@example.test', 'password' => 'eski-kullanici-parolasi'])
            ->assertOk();
    }

    public function test_demo_still_works_when_registration_is_closed(): void
    {
        config(['accounts.registration_enabled' => false, 'demo.enabled' => true, 'demo.max_active' => 10]);

        $this->postJson('/api/v1/demo')->assertCreated();
        $this->assertSame(1, User::where('is_demo', true)->count());
    }
}
