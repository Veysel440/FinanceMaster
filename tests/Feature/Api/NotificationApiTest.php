<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, string $title = 'Başlık'): string
    {
        $id = (string) Str::uuid();

        $user->notifications()->create([
            'id'   => $id,
            'type' => 'App\\Notifications\\BudgetLimitExceededNotification',
            'data' => ['title' => $title, 'body' => 'Gövde'],
        ]);

        return $id;
    }

    public function test_user_lists_only_own_notifications(): void
    {
        $alice = User::factory()->create();
        $bob   = User::factory()->create();
        $this->notify($alice, 'Alice bildirimi');
        $this->notify($bob, 'Bob bildirimi');

        Sanctum::actingAs($alice);

        $this->getJson('/api/v1/notifications')
             ->assertOk()
             ->assertJsonCount(1, 'data')
             ->assertJsonPath('data.0.title', 'Alice bildirimi')
             ->assertJsonPath('data.0.read', false)
             ->assertJsonPath('meta.unread', 1);
    }

    public function test_user_can_mark_own_notification_as_read(): void
    {
        $user = User::factory()->create();
        $id   = $this->notify($user);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/notifications/{$id}/read")->assertOk();

        $this->assertNotNull($user->notifications()->find($id)->read_at);
    }

    public function test_user_cannot_mark_another_users_notification(): void
    {
        $alice = User::factory()->create();
        $bob   = User::factory()->create();
        $id    = $this->notify($bob);

        Sanctum::actingAs($alice);

        $this->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
        $this->assertNull($bob->notifications()->find($id)->read_at);
    }

    public function test_mark_all_as_read(): void
    {
        $user = User::factory()->create();
        $this->notify($user);
        $this->notify($user);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/notifications/read-all')->assertOk();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }
}
