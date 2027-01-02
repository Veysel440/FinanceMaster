<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Rakam olmayan kayıt numarası sunucu hatası vermez. */
class RouteIdTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['transactions'])]
    #[TestWith(['accounts'])]
    #[TestWith(['recurring-rules'])]
    #[TestWith(['categories'])]
    #[TestWith(['budgets'])]
    #[TestWith(['goals'])]
    public function test_an_invalid_id_is_not_found(string $resource): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        foreach (['undefined', '1abc', str_repeat('9', 30)] as $id) {
            $this->getJson("/api/v1/$resource/$id")->assertNotFound();
        }
        $this->deleteJson("/api/v1/$resource/undefined")->assertNotFound();
    }
}
