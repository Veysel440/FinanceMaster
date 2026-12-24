<?php

namespace Tests\Feature\Web;

use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Models\Project;
use App\Models\User;
use App\Services\Demo\DemoData;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Geri alınamayan silme, tarayıcı onayı çalışmasa da ayrı bir onay ister. */
class ConfirmDeletionTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{string, class-string<Model>, string}> */
    public static function deletions(): iterable
    {
        yield 'borç' => ['/debts/', PersonalDebt::class, '/debts'];
        yield 'kredi' => ['/debts/kredi/', Loan::class, '/debts'];
        yield 'proje' => ['/projects/', Project::class, '/projects'];
        yield 'varlık' => ['/net-worth/', NetWorthItem::class, '/net-worth'];
    }

    /** @param  class-string<Model>  $model */
    #[DataProvider('deletions')]
    public function test_deletion_is_confirmed_on_a_page_after_ownership(string $path, string $model, string $back): void
    {
        $this->withoutVite();
        $this->seed(CategorySeeder::class);
        $user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        app(DemoData::class)->populate($user, 1);
        $id = $model::query()->where('user_id', $user->id)->value('id');
        $url = $path.$id;
        $count = $model::query()->count();

        // Başkasının kaydı: onaydan önce de sonra da yok sayılır.
        $this->actingAs(User::factory()->create())->delete($url)->assertNotFound();
        $this->delete($url, ['_confirmed' => '1'])->assertNotFound();

        $this->actingAs($user)->from($url)->delete($url)->assertOk()
            ->assertSee(__('common.confirmDeletion.text'))->assertSee('name="_confirmed" value="1"', false)
            ->assertSee('action="'.url($url).'"', false)->assertSee('href="'.url($url).'"', false);
        $this->assertSame($count, $model::query()->count());

        $this->delete($url, ['_confirmed' => '1'])->assertRedirect($back);
        $this->assertNull($model::query()->find($id));
    }
}
