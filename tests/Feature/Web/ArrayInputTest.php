<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Seçim alanına dizi gönderilince form, hata iletisiyle yeniden açılır (500 vermez). */
class ArrayInputTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function forms(): array
    {
        return [
            'bütçe' => ['/budgets', '/budgets', 'category_id'],
            'düzenli' => ['/recurring', '/recurring', 'category_id'],
            'işlem' => ['/transactions/yeni', '/transactions', 'category_id'],
            'kural' => ['/rules', '/rules', 'category_id'],
        ];
    }

    #[DataProvider('forms')]
    public function test_array_in_a_select_does_not_break_the_form(string $page, string $target, string $field): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        Account::factory()->create(['user_id' => $user->id]);
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->from($page)->post($target, [$field => [(string) $category->id], '_once' => str_repeat('a', 40)])
            ->assertRedirect($page)->assertSessionHasErrors($field);
        $this->get($page)->assertOk();
    }
}
