<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\ImportTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Import\Templates\TemplateBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Ekstre şablonları: parmak izi, öğrenme, hazır şablonlar, benzerlik (ADR 0020). */
class StatementTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    /** Bankanın iki tutar sütunu var; tahmin "Tutar"ı seçer, kullanıcı "İşlem Tutarı"nı ister. */
    private const HEADERS = ['Tarih', 'Açıklama', 'Tutar', 'İşlem Tutarı', 'Kanal'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    /** @param  array<string, mixed>  $extra */
    private function preview(string $csv, array $extra = [], ?User $as = null, ?Account $account = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->post('/api/v1/imports/preview', [
            'account_id' => ($account ?? $this->account)->id,
            'file' => UploadedFile::fake()->createWithContent('ekstre.csv', $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);
    }

    /** @param  array<string, mixed>|null  $template */
    private function import(?array $template, array $rows = []): TestResponse
    {
        return $this->actingAs($this->user)->postJson('/api/v1/imports', [
            'account_id' => $this->account->id,
            'rows' => $rows ?: [['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10.00', 'description' => 'Kahve', 'category_id' => $this->category->id]],
            ...($template === null ? [] : ['template' => $template]),
        ]);
    }

    private function learn(array $headers = self::HEADERS, array $mapping = ['date_column' => 0, 'description_column' => 1, 'amount_column' => 3, 'invert' => true]): void
    {
        $this->import(['headers' => $headers, 'mapping' => $mapping])->assertCreated();
    }

    public function test_fingerprint_ignores_order_case_turkish_letters_and_blank_columns(): void
    {
        $a = TemplateBook::fingerprint(['İşlem Tarihi', 'Açıklama', 'Tutar']);

        $this->assertSame($a, TemplateBook::fingerprint(['TUTAR', '', 'islem  tarihi', 'aciklama']));
        $this->assertSame($a, TemplateBook::fingerprint(['Tutar', 'Açıklama', 'İşlem Tarihi', 'Tutar']));
        $this->assertNotSame($a, TemplateBook::fingerprint(['İşlem Tarihi', 'Açıklama', 'Tutar', 'Bakiye']));
        $this->assertNull(TemplateBook::fingerprint(['Tarih', '', '']));
    }

    public function test_mapping_chosen_on_import_is_used_for_the_next_file(): void
    {
        $csv = implode(';', self::HEADERS)."\n01.03.2026;KAHVE;-99,00;10,00;POS\n";

        $this->preview($csv)->assertOk()
            ->assertJsonPath('data.template.source', 'guess')
            ->assertJsonPath('data.mapping.amount_column', 2);

        $this->learn();

        $this->preview($csv)->assertOk()
            ->assertJsonPath('data.template.source', 'user')
            ->assertJsonPath('data.template.id', ImportTemplate::sole()->id)
            ->assertJsonPath('data.mapping.amount_column', 3)
            ->assertJsonPath('data.mapping.invert', true)
            ->assertJsonPath('data.rows.0.type', 'expense')
            ->assertJsonPath('data.rows.0.amount', '10.00');
    }

    public function test_template_follows_column_names_when_the_bank_reorders_columns(): void
    {
        $this->learn();
        $reordered = "Kanal;İşlem Tutarı;Tarih;Tutar;Açıklama\nPOS;10,00;01.03.2026;-99,00;KAHVE\n";

        $this->preview($reordered)->assertOk()
            ->assertJsonPath('data.template.source', 'user')
            ->assertJsonPath('data.mapping.date_column', 2)
            ->assertJsonPath('data.mapping.amount_column', 1)
            ->assertJsonPath('data.mapping.description_column', 4);
    }

    public function test_similar_header_reuses_the_learned_template(): void
    {
        $this->learn();
        // Banka "Kanal"ı kaldırıp "Bakiye" ekledi: 4/6 ortak ad.
        $changed = "Tarih;Açıklama;Tutar;İşlem Tutarı;Bakiye\n01.03.2026;KAHVE;-99,00;10,00;5,00\n";

        $this->preview($changed)->assertOk()
            ->assertJsonPath('data.template.source', 'similar')
            ->assertJsonPath('data.mapping.amount_column', 3);

        // Ortak ad az olan dosyaya uygulanmaz.
        $this->preview("Tarih;Tutar;Bakiye;Valör\n01.03.2026;-5,00;1,00;01.03.2026\n")->assertOk()
            ->assertJsonPath('data.template.source', 'guess');
    }

    public function test_learned_template_is_not_applied_if_its_amount_column_is_gone(): void
    {
        $this->learn();
        // Benzer ama öğrenilen "İşlem Tutarı" yok: şablon uymaz, tahmine düşülür.
        $this->preview("Tarih;Açıklama;Tutar;Kanal\n01.03.2026;KAHVE;-99,00;POS\n")->assertOk()
            ->assertJsonPath('data.template.source', 'guess')
            ->assertJsonPath('data.mapping.amount_column', 2);
    }

    public function test_builtin_bank_template_matches_only_exactly(): void
    {
        $ziraat = "Tarih;Fiş No;Açıklama;Borç;Alacak;Bakiye\n01.03.2026;1;KIRA;12.500,00;;20.000,00\n";

        $this->preview($ziraat)->assertOk()
            ->assertJsonPath('data.template.source', 'bank')
            ->assertJsonPath('data.template.name', 'Ziraat Bankası hesap hareketleri')
            ->assertJsonPath('data.mapping.debit_column', 3)
            ->assertJsonPath('data.mapping.credit_column', 4)
            ->assertJsonPath('data.rows.0.type', 'expense');

        // Bir sütun farklıysa banka adıyla etiketlenmez.
        $this->preview("Tarih;Fiş No;Açıklama;Borç;Alacak\n01.03.2026;1;KIRA;12.500,00;\n")->assertOk()
            ->assertJsonPath('data.template.source', 'guess')
            ->assertJsonPath('data.template.name', null);
    }

    public function test_learned_template_beats_the_builtin_one(): void
    {
        $headers = ['Tarih', 'Fiş No', 'Açıklama', 'Borç', 'Alacak', 'Bakiye'];
        $this->learn($headers, ['date_column' => 0, 'description_column' => 1, 'debit_column' => 3, 'credit_column' => 4]);

        $this->preview(implode(';', $headers)."\n01.03.2026;1;KIRA;12.500,00;;20.000,00\n")->assertOk()
            ->assertJsonPath('data.template.source', 'user')
            ->assertJsonPath('data.mapping.description_column', 1);
    }

    public function test_explicit_mapping_in_the_request_wins(): void
    {
        $this->learn();
        $csv = implode(';', self::HEADERS)."\n01.03.2026;KAHVE;-99,00;10,00;POS\n";

        $this->preview($csv, ['amount_column' => 2])->assertOk()
            ->assertJsonPath('data.template.source', 'manual')
            ->assertJsonPath('data.mapping.amount_column', 2)
            ->assertJsonPath('data.mapping.invert', false);
    }

    public function test_templates_are_private_to_their_owner(): void
    {
        $this->learn();
        $other = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $other->id]);
        $csv = implode(';', self::HEADERS)."\n01.03.2026;KAHVE;-99,00;10,00;POS\n";

        $this->preview($csv, as: $other, account: $account)->assertOk()
            ->assertJsonPath('data.template.source', 'guess')
            ->assertJsonPath('data.mapping.amount_column', 2);

        $this->actingAs($other)->getJson('/api/v1/import-templates')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->deleteJson('/api/v1/import-templates/'.ImportTemplate::sole()->id)->assertNotFound();
        $this->assertSame(1, ImportTemplate::count());
    }

    public function test_same_file_updates_its_template_instead_of_adding(): void
    {
        $this->learn();
        $this->learn(mapping: ['date_column' => 0, 'description_column' => 1, 'amount_column' => 2, 'invert' => false]);

        $template = ImportTemplate::sole();
        $this->assertSame(2, $template->uses);
        $this->assertSame(['name' => 'tutar', 'index' => 2], $template->mapping['amount']);
        $this->assertFalse($template->invert);
        $this->assertSame('Tarih · Açıklama · Tutar · İşlem Tutarı', $template->name);
    }

    public function test_template_count_is_capped_by_dropping_the_least_recently_used(): void
    {
        for ($i = 0; $i < ImportTemplate::MAX_PER_USER; $i++) {
            $this->travelTo(now()->addMinute());
            $this->learn(['Tarih', 'Tutar', "Sütun {$i}"], ['date_column' => 0, 'amount_column' => 1]);
        }
        $oldest = ImportTemplate::orderBy('last_used_at')->first();

        $this->travelTo(now()->addMinute());
        $this->learn(['Tarih', 'Tutar', 'Yeni'], ['date_column' => 0, 'amount_column' => 1]);

        $this->assertSame(ImportTemplate::MAX_PER_USER, ImportTemplate::where('user_id', $this->user->id)->count());
        $this->assertNull(ImportTemplate::find($oldest->id));
    }

    public function test_template_input_is_validated(): void
    {
        $rows = [['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10.00', 'category_id' => $this->category->id]];

        $this->import(['headers' => ["Ta\x1Brih", 'Tutar'], 'mapping' => ['date_column' => 0, 'amount_column' => 1]], $rows)
            ->assertUnprocessable()->assertJsonValidationErrors('template.headers.0');
        $this->import(['headers' => ['Tarih', 'Tutar'], 'mapping' => ['date_column' => 99, 'amount_column' => 1]], $rows)
            ->assertUnprocessable()->assertJsonValidationErrors('template.mapping.date_column');
        $this->import(['headers' => array_fill(0, 51, 'x'), 'mapping' => ['date_column' => 0]], $rows)
            ->assertUnprocessable()->assertJsonValidationErrors('template.headers');
        $this->import(['headers' => ['Tarih', 'Tutar'], 'mapping' => ['date_column' => 0, 'amount_column' => 1, 'secret' => 1]], $rows)
            ->assertUnprocessable()->assertJsonValidationErrors('template.mapping');
        $this->assertSame(0, Transaction::count());

        // Tutar sütunu olmayan ya da sütun dışını gösteren eşleme öğrenilmez; içe aktarma yine yapılır.
        $this->import(['headers' => ['Tarih', 'Açıklama'], 'mapping' => ['date_column' => 0, 'description_column' => 1]], $rows)->assertCreated();
        $this->import(['headers' => ['Tarih', 'Tutar'], 'mapping' => ['date_column' => 0, 'amount_column' => 7]], $rows)->assertCreated();
        $this->assertSame(0, ImportTemplate::count());
    }

    public function test_failed_import_does_not_learn_a_template(): void
    {
        $this->import(
            ['headers' => self::HEADERS, 'mapping' => ['date_column' => 0, 'amount_column' => 3]],
            [['date' => '2026-03-01', 'type' => 'expense', 'amount' => '10.00', 'category_id' => 999999]],
        )->assertUnprocessable();

        $this->assertSame(0, ImportTemplate::count());
    }

    public function test_templates_can_be_listed_and_deleted(): void
    {
        $this->learn();
        $id = ImportTemplate::sole()->id;

        $this->actingAs($this->user)->getJson('/api/v1/import-templates')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.headers', self::HEADERS)
            ->assertJsonPath('data.0.mapping.amount_column', 3)
            ->assertJsonPath('data.0.invert', true)
            ->assertJsonPath('data.0.uses', 1);

        $this->actingAs($this->user)->deleteJson("/api/v1/import-templates/{$id}")->assertNoContent();
        $this->assertSame(0, ImportTemplate::count());
    }
}
