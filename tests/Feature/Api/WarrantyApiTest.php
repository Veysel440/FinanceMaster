<?php

namespace Tests\Feature\Api;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Garanti ve iade takibinin API'si (ADR 0086). */
class WarrantyApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/warranties';

    private const BODY = ['name' => 'Kulaklık', 'online' => true, 'delivered_on' => '2026-12-01', 'warranty_months' => '24'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function signIn(): void
    {
        Sanctum::actingAs($this->user, ['*']);
    }

    public function test_a_product_is_added_once_with_its_last_days(): void
    {
        $purchase = Transaction::factory()->create(['user_id' => $this->user->id, 'type' => 'expense']);
        $this->signIn();
        $body = [...self::BODY, 'transaction_id' => $purchase->id];
        $data = $this->postJson(self::URL, $body, ['Idempotency-Key' => 'urun-1'])->assertCreated()->json('data');
        $this->postJson(self::URL, $body, ['Idempotency-Key' => 'urun-1'])->assertCreated();

        $this->assertDatabaseCount('warranties', 1);
        $this->assertSame([
            'id' => $data['id'], 'name' => 'Kulaklık', 'seller' => null, 'online' => true, 'delivered_on' => '2026-12-01', 'return_days' => null,
            'warranty_months' => 24, 'repair_days' => 0, 'transaction_id' => $purchase->id, 'closed_on' => null,
            'return_until' => '2026-12-15', 'return_left' => 5, 'warranty_until' => '2028-12-01', 'warranty_left' => 722, 'seller_proves_until' => '2027-06-01',
        ], $data);
    }

    public function test_the_nearest_last_day_comes_first_and_closed_products_last(): void
    {
        $add = fn (string $name, array $more = []) => Warranty::create([...self::BODY, 'user_id' => $this->user->id, 'name' => $name, ...$more]);
        $add('bırakılan', ['closed_on' => '2026-12-09']);
        $add('garantisi süren', ['return_days' => 0]);
        $add('süresi dolan', ['delivered_on' => '2020-01-01']);
        $add('iadesi süren');
        $this->signIn();

        $data = $this->getJson(self::URL)->assertOk()->json('data');
        $this->assertSame(['iadesi süren', 'garantisi süren', 'süresi dolan', 'bırakılan'], array_column($data, 'name'));
        $this->assertLessThan(0, $data[2]['warranty_left']);
        $this->assertNull($data[2]['seller_proves_until']);
    }

    public function test_it_is_corrected_closed_reopened_and_deleted(): void
    {
        $purchase = Transaction::factory()->create(['user_id' => $this->user->id, 'type' => 'expense']);
        $warranty = Warranty::create([...self::BODY, 'user_id' => $this->user->id, 'transaction_id' => $purchase->id]);
        $url = self::URL.'/'.$warranty->id;
        $this->signIn();

        $this->putJson($url, [...self::BODY, 'online' => false, 'return_days' => '7', 'repair_days' => '10'])->assertOk()
            ->assertJsonPath('data.return_left', -2)->assertJsonPath('data.warranty_until', '2028-12-11')->assertJsonPath('data.transaction_id', $purchase->id);
        $this->putJson("$url/closed", ['closed' => true])->assertOk()->assertJsonPath('data.closed_on', '2026-12-10');
        $this->putJson("$url/closed", ['closed' => false])->assertOk()->assertJsonPath('data.closed_on', null);
        $this->putJson("$url/closed", [])->assertJsonValidationErrorFor('closed');
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('warranties', 0);
        $this->assertNotNull($purchase->fresh());
    }

    public function test_validation_and_ownership(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $stranger = User::factory()->create();
        $theirs = Warranty::create([...self::BODY, 'user_id' => $stranger->id]);
        $purchase = Transaction::factory()->create(['user_id' => $stranger->id, 'type' => 'expense']);
        $this->signIn();

        $this->getJson(self::URL)->assertJsonPath('data', []);
        $this->putJson(self::URL.'/'.$theirs->id, [...self::BODY, 'repair_days' => 0])->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->putJson(self::URL."/{$theirs->id}/closed", ['closed' => true])->assertNotFound();
        $this->deleteJson(self::URL.'/'.$theirs->id)->assertNotFound();
        foreach (['name' => '', 'delivered_on' => '2026-12-11', 'return_days' => 366, 'warranty_months' => 'x', 'repair_days' => 1, 'transaction_id' => $purchase->id] as $field => $bad) {
            $this->postJson(self::URL, [...self::BODY, $field => $bad])->assertUnprocessable()->assertJsonValidationErrorFor($field);
        }
        $this->assertDatabaseCount('warranties', 1);
    }
}
