<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\ImportTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\ImportDraft;
use App\Services\Import\ImportGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** İçe aktarma: sunucu taslağı, açıklama öbekleri, tutarın istemciden alınmaması, tek kayıt, yetki. */
class ImportPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'name' => 'Banka']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function upload(string $csv, ?Account $account = null): TestResponse
    {
        return $this->actingAs($this->user)->post('/import/onizleme', [
            'account_id' => ($account ?? $this->bank)->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
        ]);
    }

    private function draft(): ?array
    {
        return ImportDraft::get($this->user->id);
    }

    private const CSV = "Tarih;Açıklama;Tutar\n01.03.2026;MIGROS 1234 KADIKOY;-150,25\n02.03.2026;MIGROS 5678 ATASEHIR;-80,00\n03.03.2026;Maaş;25000\n04.03.2026;Bozuk;abc\n";

    // --- Algoritma ---

    public function test_groups_merge_same_merchant_and_pick_majority_category(): void
    {
        $this->assertSame(ImportGroups::key('MIGROS 1234 KADIKOY'), ImportGroups::key('Migros-9999 Kadikoy'));
        $this->assertNotSame(ImportGroups::key('MIGROS KADIKOY'), ImportGroups::key('A101 KADIKOY'));
        // Şube ya da semt öbeği bölmez; banka öneki atılır; kısa adlar ikinci sözcükle ayrılır.
        $this->assertSame(ImportGroups::key('MIGROS 1234 KADIKOY'), ImportGroups::key('MIGROS 5678 ATASEHIR'));
        $this->assertSame(ImportGroups::key('SHELL 22 MASLAK'), ImportGroups::key('POS HARCAMA SHELL LEVENT'));
        $this->assertNotSame(ImportGroups::key('A101 KADIKOY'), ImportGroups::key('A101 ATASEHIR'));

        $rows = [
            ['line' => 1, 'description' => 'MIGROS 1 KADIKOY', 'error' => null, 'category_id' => 7],
            ['line' => 2, 'description' => 'MIGROS 2 KADIKOY', 'error' => null, 'category_id' => 5],
            ['line' => 3, 'description' => 'MIGROS 3 KADIKOY', 'error' => null, 'category_id' => 5],
            ['line' => 4, 'description' => 'Kahve', 'error' => null, 'category_id' => null],
            ['line' => 5, 'description' => 'Bozuk', 'error' => 'amount_invalid', 'category_id' => 1],
        ];
        $groups = ImportGroups::groups($rows);
        $this->assertSame([3, 1], array_column($groups, 'count'));
        $this->assertSame(5, $groups[0]['category_id']);
        $this->assertNull($groups[1]['category_id']);
    }

    public function test_plan_flips_defaults_and_applies_only_changed_group_choices(): void
    {
        $row = fn (int $line, string $desc, ?int $cat, bool $dup = false, ?string $err = null) => ['line' => $line, 'date' => '2026-03-01', 'description' => $desc, 'type' => 'expense', 'amount' => '10.00', 'error' => $err, 'duplicate' => $dup, 'category_id' => $cat];
        $rows = [$row(1, 'MIGROS 11', 7), $row(2, 'MIGROS 22', 5), $row(3, 'Kahve', null), $row(4, 'Eski', 5, true), $row(5, 'Bozuk', 5, false, 'amount_invalid')];
        $key = ImportGroups::key('MIGROS 11');
        $this->assertSame($key, ImportGroups::key('MIGROS 22'));

        // Öbek değişmedi: satırlar kendi önerisini korur; kategorisiz satır varsayılana düşer.
        $plan = ImportGroups::plan($rows, [], [$key => 5], [$key => 5], 9);
        $this->assertSame([7, 5, 9], array_column($plan['rows'], 'category_id'));

        // Öbek değişti: bütün öbeğe uygulanır. Mükerrer satır tersine çevrilince alınır; hatalı satır asla.
        $plan = ImportGroups::plan($rows, [4, 5, 3], [$key => 8], [$key => 5], 9);
        $this->assertSame([8, 8, 5], array_column($plan['rows'], 'category_id'));

        $this->assertSame(1, ImportGroups::plan($rows, [], [], [], null)['missing']);
    }

    // --- Akış ---

    public function test_preview_stores_draft_and_commit_uses_server_amounts(): void
    {
        $this->upload(self::CSV)->assertRedirect(route('import.index').'#onizleme');
        $d = $this->draft();
        $this->assertCount(4, $d['rows']);

        $this->actingAs($this->user)->get('/import')->assertOk()
            ->assertSee('MIGROS 1234 KADIKOY')
            ->assertSee(trans_choice('web.import.errorRows', 1, ['count' => 1]));

        // Kötü niyetli istemci tutar ve tarih gönderse de yok sayılır.
        $this->actingAs($this->user)->post('/import/kaydet', [
            'token' => $d['token'], 'default_category' => $this->market->id,
            'rows' => [['amount' => '999999', 'date' => '1999-01-01']], 'amount' => '1',
        ])->assertRedirect(route('transactions.index'));

        $this->assertSame([2500000, 15025, 8000], Transaction::where('user_id', $this->user->id)->orderBy('amount_minor', 'desc')->pluck('amount_minor')->all());
        $this->assertNull($this->draft());
        // Kullanılan eşleme şablon olarak öğrenildi.
        $this->assertSame(1, ImportTemplate::where('user_id', $this->user->id)->count());
    }

    public function test_commit_twice_writes_once(): void
    {
        $this->upload(self::CSV);
        $token = $this->draft()['token'];
        $form = ['token' => $token, 'default_category' => $this->market->id];

        $this->actingAs($this->user)->post('/import/kaydet', $form);
        $this->actingAs($this->user)->post('/import/kaydet', $form)->assertSessionHasErrors('form');
        $this->assertSame(3, Transaction::where('user_id', $this->user->id)->count());
    }

    public function test_rows_added_after_the_preview_are_shown_again_before_saving(): void
    {
        $this->upload(self::CSV);
        $form = ['token' => $this->draft()['token'], 'default_category' => $this->market->id];
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => '150.25', 'date' => '2026-03-01', 'description' => 'Migros']);

        $this->actingAs($this->user)->post('/import/kaydet', $form)->assertRedirect(route('import.index').'#onizleme')->assertSessionHasErrors(['form' => __('import.stale')]);
        $this->assertSame(1, Transaction::count());
        $this->assertTrue($this->draft()['rows'][0]['duplicate']);

        $this->actingAs($this->user)->post('/import/kaydet', [...$form, 'token' => $this->draft()['token']])->assertRedirect(route('transactions.index'));
        $this->assertSame(3, Transaction::count());
    }

    public function test_stale_token_and_missing_category_write_nothing(): void
    {
        $this->upload(self::CSV);
        $old = $this->draft()['token'];
        $this->upload(self::CSV);

        $this->actingAs($this->user)->post('/import/kaydet', ['token' => $old, 'default_category' => $this->market->id])->assertSessionHasErrors('form');
        $this->actingAs($this->user)->post('/import/kaydet', ['token' => $this->draft()['token']])->assertSessionHasErrors('form');
        $this->assertSame(0, Transaction::where('user_id', $this->user->id)->count());
        $this->assertNotNull($this->draft());
    }

    public function test_foreign_account_and_category_are_rejected(): void
    {
        $other = User::factory()->create();
        $theirAccount = Account::factory()->create(['user_id' => $other->id]);
        $theirCategory = Category::factory()->create(['user_id' => $other->id]);

        $this->upload(self::CSV, $theirAccount)->assertSessionHasErrorsIn('upload', 'account_id');
        $this->assertNull(ImportDraft::get($this->user->id));

        $this->upload(self::CSV);
        $this->actingAs($this->user)->post('/import/kaydet', ['token' => $this->draft()['token'], 'default_category' => $theirCategory->id])->assertSessionHasErrors('form');
        $this->assertSame(0, Transaction::count());
    }

    public function test_draft_is_encrypted_and_per_user(): void
    {
        $this->upload(self::CSV);
        $raw = (string) Cache::get('import-draft:'.$this->user->id);
        $this->assertStringNotContainsString('MIGROS', $raw);

        $other = User::factory()->create();
        $this->actingAs($other)->get('/import')->assertOk()->assertDontSee('MIGROS');
        $this->actingAs($other)->post('/import/kaydet', ['token' => $this->draft()['token']])->assertSessionHasErrors('form');
    }

    public function test_bad_file_shows_message(): void
    {
        $this->upload("\x00\x01\x02binary")->assertSessionHasErrorsIn('upload', 'file');
    }

    public function test_template_delete_is_owner_only(): void
    {
        $this->upload(self::CSV);
        $this->actingAs($this->user)->post('/import/kaydet', ['token' => $this->draft()['token'], 'default_category' => $this->market->id]);
        $template = ImportTemplate::where('user_id', $this->user->id)->sole();

        $this->actingAs(User::factory()->create())->delete('/import/sablon/'.$template->id)->assertNotFound();
        $this->actingAs($this->user)->delete('/import/sablon/'.$template->id)->assertSessionHas('status');
        $this->assertSame(0, ImportTemplate::count());
    }

    public function test_privacy_and_escaping(): void
    {
        $this->upload("Tarih;Açıklama;Tutar\n01.03.2026;<script>alert(1)</script>;-4321,98\n");

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/import')->assertOk()->getContent();
        $this->assertStringNotContainsString('4.321,98', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
