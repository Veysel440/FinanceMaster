<?php

namespace Tests\Feature\Web;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Categorization\CategoryUsage;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kategoriler sayfası: listeleme, ekleme, yeniden adlandırma, silme ve yetki. */
class CategoryPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
    }

    private function own(string $name): Category
    {
        return Category::factory()->create(['user_id' => $this->user->id, 'name' => $name]);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/categories')->assertRedirect('/login');
        $this->post('/categories', ['name' => 'X'])->assertRedirect('/login');
        $this->assertSame(0, Category::count());
    }

    public function test_list_sorts_in_turkish_alphabet_and_hides_other_users_categories(): void
    {
        foreach (['Zeytin', 'Şarküteri', 'Sinema', 'İlaç', 'Ilık', 'Çiçek', 'Cami'] as $name) {
            $this->own($name);
        }
        Category::factory()->default()->create(['name' => 'Market']);
        Category::factory()->create(['name' => 'Başkasının Gizli Kategorisi']);

        $response = $this->actingAs($this->user)->get('/categories')->assertOk()
            ->assertSee('Market')
            ->assertDontSee('Başkasının Gizli Kategorisi');

        // Türkçe sıra: C < Ç < I < İ < S < Ş < Z
        $response->assertSeeInOrder(['Cami', 'Çiçek', 'Ilık', 'İlaç', 'Sinema', 'Şarküteri', 'Zeytin']);
    }

    public function test_create_rename_and_delete(): void
    {
        $this->actingAs($this->user)->post('/categories', ['name' => '  Spor salonu  '])
            ->assertRedirect('/categories')->assertSessionHas('status');
        $category = Category::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame('Spor salonu', $category->name);

        $this->get('/categories?duzenle='.$category->id)->assertOk()->assertSee('value="Spor salonu"', false)->assertSee('name="_method" value="PUT"', false);

        $this->put('/categories/'.$category->id, ['name' => 'Yüzme'])->assertRedirect('/categories');
        $this->assertSame('Yüzme', $category->fresh()->name);

        $this->delete('/categories/'.$category->id)->assertRedirect('/categories')->assertSessionHas('status');
        $this->assertModelMissing($category);
    }

    public function test_names_are_shown_as_text_never_as_html(): void
    {
        $this->own('<img src=x onerror=alert(1)>');

        $this->actingAs($this->user)->get('/categories')->assertOk()
            ->assertDontSee('<img src=x', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }

    public function test_duplicate_name_is_rejected_with_a_field_error(): void
    {
        $this->own('Kira');

        $this->actingAs($this->user)->from('/categories')->post('/categories', ['name' => 'Kira'])
            ->assertRedirect('/categories')->assertSessionHasErrors('name');
        $this->assertSame(1, Category::where('user_id', $this->user->id)->count());
    }

    public function test_category_in_use_cannot_be_deleted_and_has_no_delete_button(): void
    {
        $used = $this->own('Market alışverişi');
        $free = $this->own('Boşta');
        Transaction::factory()->create(['user_id' => $this->user->id, 'category_id' => $used->id]);

        $page = $this->actingAs($this->user)->get('/categories')->assertOk();
        $page->assertSee(route('categories.destroy', $free->id, false), false);
        $page->assertDontSee(route('categories.destroy', $used->id, false), false);

        $this->delete('/categories/'.$used->id)->assertRedirect('/categories')->assertSessionHasErrors('category');
        $this->assertModelExists($used);
    }

    public function test_foreign_key_race_is_reported_as_in_use_not_as_a_server_error(): void
    {
        $category = $this->own('Yarış');
        // Kullanım denetiminin kaçırdığı bir kaydı taklit et: denetim "boş" der,
        // veritabanı kısıtı silmeyi yine reddeder.
        $this->mock(CategoryService::class, function ($mock) use ($category) {
            $mock->shouldReceive('getCategory')->andReturn($category);
            $mock->shouldReceive('hasTransactions')->andReturn(false);
            $mock->shouldReceive('deleteCategory')->andReturnUsing(function () use ($category) {
                Transaction::factory()->create(['user_id' => $this->user->id, 'category_id' => $category->id]);

                return $category->delete();
            });
        });

        $this->actingAs($this->user)->delete('/categories/'.$category->id)
            ->assertRedirect('/categories')->assertSessionHasErrors('category');
        $this->assertModelExists($category);
    }

    public function test_signed_in_pages_share_the_per_user_api_limit(): void
    {
        $this->actingAs($this->user)->get('/categories')->assertOk()->assertHeader('X-RateLimit-Limit', '120');
    }

    public function test_default_categories_cannot_be_changed(): void
    {
        $default = Category::factory()->default()->create(['name' => 'Market']);

        $this->actingAs($this->user)->put('/categories/'.$default->id, ['name' => 'Benim'])->assertForbidden();
        $this->actingAs($this->user)->delete('/categories/'.$default->id)->assertForbidden();
        $this->assertSame('Market', $default->fresh()->name);
    }

    public function test_other_users_category_looks_like_it_does_not_exist(): void
    {
        $foreign = Category::factory()->create(['name' => 'Yabancı']);

        $this->actingAs($this->user)->put('/categories/'.$foreign->id, ['name' => 'Ele geçirildi'])->assertNotFound();
        $this->actingAs($this->user)->delete('/categories/'.$foreign->id)->assertNotFound();
        $this->assertSame('Yabancı', $foreign->fresh()->name);
    }

    public function test_editing_someone_elses_category_via_the_query_is_ignored(): void
    {
        $foreign = Category::factory()->create(['name' => 'Yabancı']);

        $this->actingAs($this->user)->get('/categories?duzenle='.$foreign->id)->assertOk()
            ->assertDontSee('Yabancı')->assertDontSee('name="_method" value="PUT"', false);
    }

    public function test_usage_lookup_is_a_single_query_covering_every_restricting_table(): void
    {
        $a = $this->own('A');
        $b = $this->own('B');
        $c = $this->own('C');
        Transaction::factory()->create(['user_id' => $this->user->id, 'category_id' => $a->id]);
        Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $b->id]);

        DB::enableQueryLog();
        $inUse = app(CategoryUsage::class)->inUse([$a->id, $b->id, $c->id]);
        $this->assertCount(1, DB::getQueryLog());

        $this->assertSame([$a->id => true, $b->id => true], $this->sorted($inUse));
        $this->assertSame([], app(CategoryUsage::class)->inUse([]));

        // API yalnızca oturumdaki kullanıcınınkileri verir.
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->actingAs($this->user)->getJson('/api/v1/categories/usage')->assertOk()->json('data'));
        $this->actingAs(User::factory()->create())->getJson('/api/v1/categories/usage')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_page_query_count_does_not_grow_with_the_number_of_categories(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/categories')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->own('Tek');
        $few = $count();
        for ($i = 0; $i < 30; $i++) {
            $this->own('Kategori '.$i);
        }

        $this->assertSame($few, $count());
        $this->assertLessThanOrEqual(3, $few);
    }

    public function test_usage_tables_match_every_restricting_foreign_key(): void
    {
        // Yeni bir tablo kategoriye RESTRICT ile bağlanırsa listeye de eklenmeli.
        $restricting = collect(DB::select(
            "SELECT TABLE_NAME AS t FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'categories' AND DELETE_RULE IN ('RESTRICT', 'NO ACTION')"
        ))->pluck('t')->sort()->values()->all();

        $listed = CategoryUsage::TABLES;
        sort($listed);
        $this->assertSame($listed, $restricting);
    }

    /** @param array<int, true> $set */
    private function sorted(array $set): array
    {
        ksort($set);

        return $set;
    }
}
