<?php

namespace Tests\Feature\Console;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\SpendingAlertNotification;
use App\Services\Insights\SpendingAnomalies;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SpendingAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-20 12:00:00');
        $this->scan(); // imleç kurulur (henüz işlem yok)
        $this->user = User::factory()->create();
        $this->bank = Account::factory()->create(['user_id' => $this->user->id]);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function spend(string $amount, string $date, array $overrides = []): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'created_at' => now()->subMinutes(10), ...$overrides,
        ]);
    }

    /** Market'te ~600'lük on gider (son altı ay). */
    private function history(?User $user = null, ?Account $account = null, ?Category $category = null): void
    {
        foreach (['520', '610', '580', '700', '640', '560', '600', '590', '650', '620'] as $i => $amount) {
            Transaction::factory()->create([
                'user_id' => ($user ?? $this->user)->id, 'account_id' => ($account ?? $this->bank)->id,
                'category_id' => ($category ?? $this->market)->id, 'type' => 'expense', 'amount' => $amount,
                'date' => now()->subDays(15 + $i * 15)->toDateString(), 'created_at' => now()->subMinutes(10),
            ]);
        }
    }

    private function scan(): int
    {
        return app(SpendingAnomalies::class)->scan();
    }

    /** @return list<string> */
    private function notices(?User $user = null): array
    {
        return DB::table('notifications')->where('notifiable_id', ($user ?? $this->user)->id)
            ->pluck('data')->map(fn ($d) => json_decode($d, true)['body'])->all();
    }

    public function test_statistics_need_enough_history_and_a_real_outlier(): void
    {
        $normal = [500, 520, 580, 600, 600, 610, 640, 700];

        $this->assertNull(SpendingAnomalies::typicalIfUnusual(5000, array_slice($normal, 0, 7)));   // az geçmiş
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(900, $normal));                       // ortancanın 2 katı değil
        // Sıkı kategoride z puanı (5,6) eşiği aşar ama tutar 2 kata varmaz: uyarı yok.
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(1100, $normal));
        $this->assertSame(600, SpendingAnomalies::typicalIfUnusual(5000, $normal));
        // Dağınık kategoride 2 kat yetmez: z puanı düşük.
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(1300, [100, 200, 400, 600, 650, 900, 1200, 1500]));
        // Hep aynı tutar (MAD sıfır): taban ortancanın %10'u.
        $this->assertSame(100, SpendingAnomalies::typicalIfUnusual(200, array_fill(0, 8, 100)));
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(130, array_fill(0, 8, 100)));
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(500, array_fill(0, 8, 0)));
        // Oransal olarak olağandışı ama fark önemsiz: 5'lik yerine 20'lik gider (alt fark tabanı 15'ten büyük).
        $this->assertSame(5, SpendingAnomalies::typicalIfUnusual(20, array_fill(0, 8, 5)));
        $this->assertNull(SpendingAnomalies::typicalIfUnusual(20, array_fill(0, 8, 5), 16));
        $this->assertSame(5, SpendingAnomalies::typicalIfUnusual(20, array_fill(0, 8, 5), 15));
    }

    public function test_regularly_repeated_amounts_are_not_unusual(): void
    {
        $older = ['2026-03-01', '2026-03-12'];   // biri ≥7 gün önce
        // Farklı iki günde benzer tutar: düzenli büyük alışveriş.
        $this->assertTrue(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1100, $older[0], false], [2100, $older[1], false]]));
        // Benzerlik iki yönlü: çok büyük geçmiş tutar benzer değildir (1500 / 0,7 ≈ 2142).
        $this->assertFalse(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1100, $older[0], false], [2200, $older[1], false]]));
        $this->assertFalse(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1000, $older[0], false], [2100, $older[1], false]]));
        // Aynı gün iki kez sayılmaz.
        $this->assertFalse(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1500, $older[0], false], [1500, $older[0], false]]));
        // Uyarılmış tutar "normal" sayılmaz: tekrar çekim kendini normalleştirmez.
        $this->assertFalse(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1500, $older[0], true], [1500, $older[1], false]]));
        // Hepsi son yedi günde: aynı haftadaki tekrar düzenli sayılmaz.
        $this->assertFalse(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1500, '2026-03-14', false], [1500, '2026-03-16', false]]));
        $this->assertTrue(SpendingAnomalies::repeatsRegularly(1500, '2026-03-20', [[1500, '2026-03-13', false], [1500, '2026-03-16', false]]));
    }

    public function test_weekly_big_shopping_small_differences_and_repeated_charges(): void
    {
        // Market: her gün ~150, iki haftada bir ~1.500. Büyük alışveriş azınlıkta kaldığı için MAD onu aykırı bulur.
        foreach (range(1, 40) as $i) {
            $this->spend((string) (140 + $i % 5 * 5), now()->subDays($i * 2)->toDateString(), ['created_at' => now()->subDays(1)]);
        }
        foreach ([14, 28, 42] as $days) {
            $this->spend('1500', now()->subDays($days)->toDateString(), ['created_at' => now()->subDays(1)]);
        }
        DB::table('scan_cursors')->update(['last_id' => Transaction::max('id')]);

        // Düzenli büyük alışveriş uyarı üretmez.
        $this->spend('1550', '2026-03-20');
        $this->assertSame(0, $this->scan());

        // Küçük tutarlı kategoride oransal sıçrama ama 250 TRY'den az fark: uyarı yok.
        $coffee = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kahve']);
        foreach (range(1, 10) as $i) {
            $this->spend('60', now()->subDays($i * 3)->toDateString(), ['category_id' => $coffee->id, 'created_at' => now()->subDays(1)]);
        }
        DB::table('scan_cursors')->update(['last_id' => Transaction::max('id')]);
        $this->spend('300', '2026-03-20', ['category_id' => $coffee->id]);
        $this->assertSame(0, $this->scan());
        $this->spend('600', '2026-03-20', ['category_id' => $coffee->id]);
        $this->assertSame(1, $this->scan());

        // Aynı gün aynı büyük tutar iki kez çekilir: ikisi de uyarılır, ilki ikincisini "normal" yapmaz.
        $fuel = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Akaryakıt']);
        foreach (range(1, 10) as $i) {
            $this->spend('800', now()->subDays($i * 7)->toDateString(), ['category_id' => $fuel->id, 'created_at' => now()->subDays(1)]);
        }
        // Bir ay önce (özellik açılmadan) uyarılmamış tek bir büyük gider.
        $this->spend('6000', now()->subDays(30)->toDateString(), ['category_id' => $fuel->id, 'created_at' => now()->subDays(1)]);
        DB::table('scan_cursors')->update(['last_id' => Transaction::max('id')]);
        // Kimlik sırası tarih sırasından farklı: önce 19, sonra 14 Mart girilir.
        $this->spend('6000', '2026-03-19', ['category_id' => $fuel->id]);
        $this->spend('6000', '2026-03-14', ['category_id' => $fuel->id]);
        $this->assertSame(2, $this->scan());
    }

    public function test_history_does_not_depend_on_batch_boundaries(): void
    {
        $this->history();
        // Aynı gün: önce normal gider, sonra büyük gider. İkisi ayrı partilerde de aynı partide de aynı sonucu verir.
        $this->spend('640', '2026-03-20');
        $big = $this->spend('4200', '2026-03-20');
        // Aynı gün sonra girilen gider büyük giderin geçmişine girmez.
        $this->spend('700', '2026-03-20');
        $this->spend('710', '2026-03-20');
        $this->assertSame(1, $this->scan());
        $together = DB::table('spending_alerts')->where('transaction_id', $big->id)->value('typical_minor');

        DB::table('spending_alerts')->delete();
        DB::table('scan_cursors')->update(['last_id' => $big->id - 1]);
        $this->assertSame(1, $this->scan());
        $this->assertSame($together, DB::table('spending_alerts')->where('transaction_id', $big->id)->value('typical_minor'));
        $this->assertSame(61000, $together); // 640 de geçmişte: on bir örnek, ortanca 610
    }

    public function test_late_entries_and_scheduler_gaps(): void
    {
        $this->history();
        // Zamanlayıcı dört gün çalışmadı: 13 Mart'ta girilen 12 Mart tarihli gider 20 Mart'ta hâlâ adaydır.
        $this->spend('4200', '2026-03-12', ['created_at' => now()->subDays(7)]);
        // Bugün girilen ama on gün önce tarihli gider (eski döküm) aday değildir.
        $this->spend('4300', '2026-03-10');
        $this->assertSame(1, $this->scan());
    }

    /** Satırı gizler (henüz commit edilmemiş gibi); geri koymak için özniteliklerini döner. */
    private function hide(Transaction $t): array
    {
        $row = (array) DB::table('transactions')->find($t->id);
        DB::table('transactions')->delete($t->id);

        return $row;
    }

    public function test_rows_committed_late_behind_the_cursor_are_rescanned_for_an_hour(): void
    {
        $this->history();
        $this->scan();
        DB::table('scan_gaps')->delete(); // önceki testlerden kalan kimlik boşluğu
        // Tarama sırasında ortadaki iki satır görünmüyor (geç commit): imleç onları atlar.
        $this->spend('650', '2026-03-20');
        $late = $this->hide($this->spend('4200', '2026-03-20'));
        $later = $this->hide($this->spend('4300', '2026-03-20'));
        $this->spend('640', '2026-03-20');
        $this->assertSame(0, $this->scan());
        $this->assertSame(1, DB::table('scan_gaps')->count());

        // Satır commit edilince atlanan aralıktan okunur ve uyarılır; yeniden okunduğunda ikinci kez uyarılmaz.
        DB::table('transactions')->insert($late);
        $this->assertSame(1, $this->scan());
        $this->assertSame(0, $this->scan());
        $this->assertSame([$late['id']], json_decode(DB::table('notifications')->value('data'), true)['transaction_ids']);

        // Aralığın son kimliği de okunur; yeni yazılmış satır oturmasını bekler.
        DB::table('transactions')->insert(['created_at' => now()] + $later);
        $this->assertSame(0, $this->scan());
        $this->travel(6)->minutes();
        $this->assertSame(1, $this->scan());

        // Boşluksuz taramada aralık kaydı yok; bir saatten eski aralık silinir ve artık okunmaz.
        $this->spend('600', '2026-03-20');
        $this->scan();
        $this->assertSame(1, DB::table('scan_gaps')->count());
        $this->spend('650', '2026-03-20');
        $expired = $this->hide($this->spend('4400', '2026-03-20'));
        $this->spend('640', '2026-03-20');
        $this->scan();
        $this->assertSame(2, DB::table('scan_gaps')->count());
        $this->travel(61)->minutes();
        DB::table('transactions')->insert($expired);
        $this->assertSame(0, $this->scan());
        $this->assertSame(0, DB::table('scan_gaps')->count());
    }

    public function test_many_holes_in_one_batch_become_a_single_range(): void
    {
        $row = (array) DB::table('transactions')->find($this->spend('650', '2026-03-19')->id);
        // Geri alınan önceki testler kimlik sayacını ilerletir: imleç ilk satırın hemen önüne.
        DB::table('scan_cursors')->update(['last_id' => $row['id'] - 1]);
        DB::table('scan_gaps')->delete();
        $ids = [];
        foreach (range(1, 2 * SpendingAnomalies::MAX_GAPS + 3) as $_) {
            $ids[] = DB::table('transactions')->insertGetId(['id' => null] + $row);
        }
        // Tek numaralılar görünmüyor: MAX_GAPS'tan fazla delik.
        DB::table('transactions')->whereIn('id', array_filter($ids, fn ($i, $k) => $k % 2 === 1, ARRAY_FILTER_USE_BOTH))->delete();
        $this->scan();

        $gaps = DB::table('scan_gaps')->get();
        $this->assertCount(1, $gaps);
        $this->assertSame([$ids[1], $ids[count($ids) - 2]], [(int) $gaps[0]->from_id, (int) $gaps[0]->to_id]);
    }

    public function test_unusual_expense_is_alerted_once(): void
    {
        $this->history();
        $big = $this->spend('4200', '2026-03-20');
        $this->spend('650', '2026-03-19');

        $this->assertSame(1, $this->scan());
        // İmleç kaydedilir: sonraki tarama aynı satırları yeniden okumaz.
        $this->assertSame(Transaction::max('id'), (int) DB::table('scan_cursors')->where('name', SpendingAnomalies::CURSOR)->value('last_id'));
        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            $reads += (int) str_contains($query->sql, 'from `transactions` where `id` >');
        });
        $this->assertSame(0, $this->scan());
        $this->assertSame(1, $reads);

        // 19 Mart'taki 650'lik gider de (aynı partide, önceki gün) geçmişe girer: ortanca 610.
        $this->assertSame(['“Market” kategorisinde 4.200,00 TRY; bu kategoride genelde 610,00 TRY civarı harcıyorsun.'], $this->notices());
        $this->assertSame([$big->id], json_decode(DB::table('notifications')->value('data'), true)['transaction_ids']);
        $this->assertDatabaseHas('spending_alerts', ['transaction_id' => $big->id, 'amount_minor' => 420000, 'typical_minor' => 61000]);

        // İşlem silinince uyarı kaydı da gider.
        $big->delete();
        $this->assertSame(0, DB::table('spending_alerts')->count());
    }

    public function test_fresh_rows_wait_until_settled_and_bulk_inserts_are_seen(): void
    {
        $this->history();
        $this->spend('4200', '2026-03-20', ['created_at' => now()->subMinute()]);
        // İçe aktarma toplu insert kullanır: model olayı yok.
        DB::table('transactions')->insert([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->market->id, 'type' => 'expense',
            'amount_minor' => 390000, 'currency' => 'TRY', 'date' => '2026-03-18', 'source' => 'import',
            'created_at' => now()->subMinutes(10), 'updated_at' => now(),
        ]);

        // İlk satır yeni: tarama onda durur, sonrakini de okumaz.
        $this->assertSame(0, $this->scan());

        $this->travel(10)->minutes();
        $this->assertSame(2, $this->scan());
        $this->assertStringStartsWith('2 olağandışı harcama. En büyüğü: “Market” kategorisinde 4.200,00 TRY', $this->notices()[0]);

        // Zaman damgası yazılmamış satır taramayı takmaz.
        DB::table('transactions')->insert([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->market->id, 'type' => 'expense',
            'amount_minor' => 380000, 'currency' => 'TRY', 'date' => '2026-03-20', 'source' => 'import',
        ]);
        $this->spend('3700', '2026-03-20');
        $this->assertSame(2, $this->scan());
    }

    public function test_planned_income_old_and_history_free_rows_are_not_alerted(): void
    {
        $this->history();
        $this->spend('5000', '2026-03-20', ['source' => 'recurring']);
        $this->spend('5000', '2026-03-20', ['type' => 'income']);
        $this->spend('5000', '2026-03-10');                             // 7 günden eski tarih
        $this->spend('5000', '2026-03-22');                             // ileri tarihli
        $other = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);
        $this->spend('9000', '2026-03-20', ['category_id' => $other->id]); // geçmişi yok

        $this->assertSame(0, $this->scan());

        // Planlı kayıtlar geçmişe de girmez: büyük kira tekrarları "normal"i yükseltmez.
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Ev']);
        foreach (range(1, 10) as $i) {
            $this->spend('300', now()->subDays($i * 10)->toDateString(), ['category_id' => $rent->id]);
            $this->spend('20000', now()->subDays($i * 10 + 1)->toDateString(), ['category_id' => $rent->id, 'source' => 'installment']);
        }
        $this->spend('2500', '2026-03-20', ['category_id' => $rent->id]);
        $this->assertSame(1, $this->scan());
    }

    public function test_currencies_users_and_settings_are_kept_apart(): void
    {
        $this->history();
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id]);
        $this->spend('4000', '2026-03-20', ['account_id' => $usd->id]);   // USD'de geçmiş yok

        $silent = [];
        foreach ([['spending_alerts' => false], ['is_demo' => true], ['deletion_scheduled_at' => now()->addDays(7)]] as $attributes) {
            $other = User::factory()->create($attributes);
            $account = Account::factory()->create(['user_id' => $other->id]);
            $category = Category::factory()->create(['user_id' => $other->id]);
            $this->history($other, $account, $category);
            Transaction::factory()->create(['user_id' => $other->id, 'account_id' => $account->id, 'category_id' => $category->id,
                'type' => 'expense', 'amount' => '5000', 'date' => '2026-03-20', 'created_at' => now()->subMinutes(10)]);
            $silent[] = $other;
        }
        // Başka kullanıcının büyük gideri bu kullanıcının geçmişine karışmaz.
        $neighbour = User::factory()->create();
        $neighbourAccount = Account::factory()->create(['user_id' => $neighbour->id]);
        $neighbourCategory = Category::factory()->create(['user_id' => $neighbour->id]);
        $this->history($neighbour, $neighbourAccount, $neighbourCategory);
        Transaction::factory()->create(['user_id' => $neighbour->id, 'account_id' => $neighbourAccount->id, 'category_id' => $neighbourCategory->id,
            'type' => 'expense', 'amount' => '5000', 'date' => '2026-03-20', 'created_at' => now()->subMinutes(10)]);

        $this->assertSame(1, $this->scan());
        $this->assertSame([], $this->notices());
        $this->assertCount(1, $this->notices($neighbour));
        foreach ($silent as $other) {
            $this->assertSame([], $this->notices($other));
        }
    }

    public function test_bulk_notification_row_matches_the_framework_and_is_listed(): void
    {
        $this->history();
        $big = $this->spend('4200', '2026-03-20');
        $this->scan();
        $bulk = DB::table('notifications')->sole();

        // Aynı bildirimi Laravel'in kendi kanalıyla yaz ve karşılaştır.
        $this->user->notify(new SpendingAlertNotification([[
            'transaction_id' => $big->id, 'category' => 'Market', 'amount_minor' => 420000, 'typical_minor' => 60500, 'currency' => 'TRY', 'date' => '2026-03-20',
        ]]));
        $framework = DB::table('notifications')->where('id', '!=', $bulk->id)->sole();
        foreach (['type', 'notifiable_type', 'notifiable_id', 'read_at'] as $column) {
            $this->assertSame($framework->{$column}, $bulk->{$column}, $column);
        }
        $this->assertSame(json_decode($framework->data, true), json_decode($bulk->data, true));
        $this->assertTrue(Str::isUuid($bulk->id));

        $this->actingAs($this->user)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonFragment(['title' => 'Olağandışı harcama']);
    }

    public function test_alert_taken_by_a_concurrent_scan_is_not_sent_twice(): void
    {
        $this->history();
        $first = $this->spend('4200', '2026-03-20');
        $second = $this->spend('3900', '2026-03-19');
        // Başka bir tarama, bu tarama "önceden uyarılmış mı" diye baktıktan hemen sonra ilkini alır.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $first) {
            if (! $raced && str_starts_with($query->sql, 'select `transaction_id` from `spending_alerts`')) {
                $raced = true;
                DB::table('spending_alerts')->insert(['user_id' => $this->user->id, 'transaction_id' => $first->id, 'amount_minor' => 1, 'typical_minor' => 1, 'created_at' => now()]);
            }
        });

        $this->assertSame(1, $this->scan());

        $this->assertTrue($raced);
        $this->assertSame([$second->id], json_decode(DB::table('notifications')->value('data'), true)['transaction_ids']);
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(2, DB::table('spending_alerts')->count());
    }

    public function test_each_candidate_is_measured_against_its_own_window_and_names_are_cleaned(): void
    {
        $this->market->update(['name' => "Mar\u{202E}ket\nHafta"]);
        $this->history();
        // 15–19 Mart'ta büyük giderler (eski kayıtlar: imlecin gerisinde, aday değil).
        foreach (range(15, 19) as $day) {
            foreach ([1, 2] as $n) {
                $this->spend('5000', "2026-03-{$day}");
            }
        }
        DB::table('scan_cursors')->update(['last_id' => Transaction::max('id')]);

        // 14 Mart'taki aday yalnızca kendinden önceki geçmişle ölçülür; sonraki büyük giderler karışmaz.
        $early = $this->spend('4200', '2026-03-14');
        $this->spend('650', '2026-03-20');

        $this->assertSame(1, $this->scan());
        $data = json_decode(DB::table('notifications')->value('data'), true);
        $this->assertSame([$early->id], $data['transaction_ids']);
        // Yön ve kontrol karakterleri atılır.
        $this->assertStringStartsWith('“Mar ket Hafta” kategorisinde', $data['body']);
    }

    public function test_first_run_starts_after_existing_rows(): void
    {
        DB::table('scan_cursors')->delete();
        $this->history();
        $this->spend('4200', '2026-03-20');

        $this->assertSame(0, $this->scan());
        $this->assertSame(Transaction::max('id'), (int) DB::table('scan_cursors')->value('last_id'));

        $this->spend('4300', '2026-03-20');
        $this->assertSame(1, $this->scan());
    }

    public function test_setting_schedule_and_retention(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'spending_alerts' => 'evet'])
            ->assertUnprocessable()->assertJsonValidationErrors('spending_alerts');
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'spending_alerts' => false])->assertOk();
        $this->assertFalse($this->user->fresh()->spending_alerts);
        $this->actingAs($this->user->fresh())->getJson('/api/v1/profile')->assertJsonPath('data.spending_alerts', false);
        $this->actingAs($this->user->fresh())->getJson('/api/v1/settings')->assertJsonPath('data.spending_alerts', false);

        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_ends_with((string) $e->command, ' finance:scan-spending'));
        $this->assertCount(1, $events);
        $this->assertSame('*/15 * * * *', $events->first()->expression);

        $old = $this->spend('100', '2026-03-20');
        $new = $this->spend('100', '2026-03-20');
        foreach ([[$old, now()->subDays(181)], [$new, now()->subDays(179)]] as [$t, $at]) {
            DB::table('spending_alerts')->insert(['user_id' => $this->user->id, 'transaction_id' => $t->id, 'amount_minor' => 1, 'typical_minor' => 1, 'created_at' => $at]);
        }
        $this->artisan('finance:prune')->assertSuccessful();
        $this->assertSame([$new->id], DB::table('spending_alerts')->pluck('transaction_id')->all());
    }
}
