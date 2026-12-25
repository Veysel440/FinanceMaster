<?php

namespace Tests\Feature\Web;

use App\Http\Requests\Web\PreviewSmsForm;
use App\Models\Account;
use App\Models\Category;
use App\Models\SmsPattern;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SMS ile kayıt (web): önizleme, OTP gizliliği, yeniden çizim, tek kayıt, yetki. Bütün SMS'ler uydurmadır. */
class SmsPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PURCHASE = 'Sayin AYSE KAYA, ****1234 kartinizla 19.03.2026 MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapilmistir. Kullanilabilir limitiniz 4.900,00 TL.';

    private const OTP = 'MIGROS alisverisiniz icin dogrulama kodunuz: 482913. Kimseyle paylasmayin.';

    private User $user;

    private Account $card;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');
        $this->user = User::factory()->create();
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', 'card_last_four' => '1234',
        ]);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $overrides */
    private function row(array $overrides = []): array
    {
        return [
            'message' => self::PURCHASE, 'include' => '1', 'action' => 'record', 'type' => 'expense',
            'amount_index' => '0', 'amount' => '', 'account_id' => (string) $this->card->id,
            'category_id' => (string) $this->category->id, 'date' => '2026-03-19', 'description' => 'Market alışverişi',
            ...$overrides,
        ];
    }

    public function test_split_uses_blank_lines(): void
    {
        $this->assertSame(['a b', "c\nd", 'e'], PreviewSmsForm::split("a b\n\n c\nd \r\n  \r\ne\n\n\n"));
        $this->assertSame([], PreviewSmsForm::split("\n \n"));
    }

    public function test_preview_reads_and_never_echoes_otp(): void
    {
        $html = $this->actingAs($this->user)->post('/sms/oku', ['text' => self::PURCHASE."\n\n".self::OTP])
            ->assertOk()->getContent();

        $this->assertStringContainsString('MIGROS KADIKOY', $html);
        $this->assertStringContainsString(__('sms.items.reason.otp'), $html);
        $this->assertStringNotContainsString('482913', $html);
        $this->assertStringContainsString('name="sms[0][message]"', $html);
        $this->assertStringNotContainsString('name="sms[1][message]"', $html);
        // Önizleme hiçbir şey yazmaz.
        $this->assertSame(0, Transaction::count());
    }

    public function test_commit_writes_once_and_learns_pattern(): void
    {
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row()]])
            ->assertRedirect(route('transactions.index'));

        $tx = Transaction::where('user_id', $this->user->id)->sole();
        $this->assertSame(123456, $tx->amount_minor);
        $this->assertSame('Market alışverişi', $tx->description);
        $this->assertSame(1, SmsPattern::where('user_id', $this->user->id)->count());

        // Aynı SMS ikinci kez: yazılmaz, önizleme hatayla yeniden çizilir.
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row()]])
            ->assertStatus(422)->assertSee(__('sms.items.status.duplicate'));
        $this->assertSame(1, Transaction::count());
    }

    public function test_manual_amount_is_normalized_and_unchecked_rows_are_ignored(): void
    {
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [
            $this->row(['amount' => '1.000,50', 'amount_index' => '']),
            $this->row(['include' => '0', 'message' => 'baska bir sms']),
        ]])->assertRedirect();

        $this->assertSame([100050], Transaction::pluck('amount_minor')->all());
    }

    public function test_validation_error_redraws_with_choices_and_field_error(): void
    {
        $other = User::factory()->create();
        $theirs = Category::factory()->create(['user_id' => $other->id]);

        $response = $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [
            3 => $this->row(['category_id' => (string) $theirs->id, 'description' => 'Benim notum']),
        ]])->assertStatus(422);

        $html = $response->getContent();
        $this->assertStringContainsString('value="Benim notum"', $html);
        // API hatası (items.0.category_id) formdaki satıra (sms.0) taşınır.
        $this->assertMatchesRegularExpression('/sms-0-kategori.*?text-danger/s', $html);
        $this->assertSame(0, Transaction::count());
    }

    public function test_nothing_selected_shows_form_error(): void
    {
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row(['include' => '0'])]])
            ->assertStatus(422)->assertSee(trans_choice('sms.summary.selected', 0, ['count' => 0]));
    }

    public function test_foreign_account_is_rejected(): void
    {
        $theirs = Account::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row(['account_id' => (string) $theirs->id])]])
            ->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }

    public function test_pattern_delete_is_owner_only(): void
    {
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row()]]);
        $pattern = SmsPattern::where('user_id', $this->user->id)->sole();

        $this->actingAs(User::factory()->create())->delete('/sms/bicim/'.$pattern->id)->assertNotFound();
        $this->actingAs($this->user)->get('/sms')->assertOk()->assertSee(__('sms.patterns.title'));
        $this->actingAs($this->user)->delete('/sms/bicim/'.$pattern->id)->assertSessionHas('status');
        $this->assertSame(0, SmsPattern::count());
    }

    public function test_sms_is_escaped_and_privacy_masks_amounts(): void
    {
        $sms = str_replace('MIGROS KADIKOY', '<b>MIGROS</b>', self::PURCHASE);
        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->post('/sms/oku', ['text' => $sms])->assertOk()->getContent();

        $this->assertStringNotContainsString('<b>MIGROS</b>', $html);
        $this->assertStringNotContainsString('1.234,56', $html);

        // Gizli alandaki şifreli metin kayıtta çözülür; değiştirilmişi doğrulamadan geçmez.
        $this->assertSame(1, preg_match('/name="sms\[0\]\[message\]" value="([^"]+)"/', $html, $m));
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row(['message' => substr_replace($m[1], 'AAAA', 60, 4)])]])->assertStatus(422);
        $this->assertSame(0, Transaction::count());
        $this->actingAs($this->user)->post('/sms/kaydet', ['sms' => [$this->row(['message' => $m[1]])]])->assertRedirect(route('transactions.index'));
        $this->assertSame(123456, Transaction::sole()->amount_minor);
    }

    public function test_guest_is_redirected(): void
    {
        $this->post('/sms/oku', ['text' => self::PURCHASE])->assertRedirect('/login');
    }

    /** Önizlemeden sonra aynı kayıt eklendiyse form uyarıyla ve seçimi kaldırılmış olarak döner; ikinci onay kaydeder. */
    public function test_a_record_added_after_the_preview_asks_again(): void
    {
        $asOf = fn (string $html): string => preg_match('/name="as_of" value="(\d+)"/', $html, $m) === 1 ? $m[1] : $this->fail('as_of yok');
        $first = $asOf($this->actingAs($this->user)->post('/sms/oku', ['text' => self::PURCHASE])->assertOk()->getContent());
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => '1234.56', 'date' => '2026-03-19']);

        // Araya giren başka hata, yeni kaydın denetimini atlatmaz.
        $html = $this->post(route('sms.commit'), ['as_of' => $first, 'sms' => [$this->row(['category_id' => ''])]])->assertStatus(422)->getContent();
        $this->assertSame($first, $asOf($html));

        $html = $this->post(route('sms.commit'), ['as_of' => $first, 'sms' => [$this->row()]])->assertStatus(422)->assertSee(__('errors.sms.stale'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/type="checkbox" name="sms\[0\]\[include\]"[^>]*\bchecked\b/', $html);
        $this->assertSame(1, Transaction::count());

        $this->post(route('sms.commit'), ['as_of' => $asOf($html), 'sms' => [$this->row()]])->assertRedirect(route('transactions.index'));
        $this->assertSame(2, Transaction::count());
    }
}
