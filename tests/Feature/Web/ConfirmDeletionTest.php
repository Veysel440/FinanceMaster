<?php

namespace Tests\Feature\Web;

use App\Models\PersonalDebt;
use App\Models\User;
use App\Services\Debts\PersonalDebts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Geri alınamayan silme, tarayıcı onayı çalışmasa da ayrı bir onay ister. */
class ConfirmDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deletion_without_javascript_asks_on_a_page_first(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $debt = app(PersonalDebts::class)->create($user->id, ['person' => 'Elif', 'direction' => 'lent', 'amount_minor' => 1000, 'currency' => 'TRY', 'opened_on' => '2026-11-01', 'due_on' => null, 'note' => null], null);
        $url = '/debts/'.$debt->id;

        $this->actingAs($user)->from($url)->delete($url)->assertOk()
            ->assertSee(__('common.confirmDeletion.text'))->assertSee('name="_confirmed" value="1"', false)
            ->assertSee('action="'.url($url).'"', false)->assertSee('href="'.url($url).'"', false);
        $this->assertSame(1, PersonalDebt::count());

        $this->delete($url, ['_confirmed' => '1'])->assertRedirect('/debts');
        $this->assertSame(0, PersonalDebt::count());
    }

    public function test_someone_elses_record_is_not_found_before_any_confirmation(): void
    {
        $this->withoutVite();
        $debt = app(PersonalDebts::class)->create(User::factory()->create()->id, ['person' => 'Elif', 'direction' => 'lent', 'amount_minor' => 1000, 'currency' => 'TRY', 'opened_on' => '2026-11-01', 'due_on' => null, 'note' => null], null);

        $this->actingAs(User::factory()->create())->delete('/debts/'.$debt->id)->assertNotFound();
        $this->assertSame(1, PersonalDebt::count());
    }
}
