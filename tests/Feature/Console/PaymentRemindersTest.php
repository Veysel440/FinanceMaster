<?php

namespace Tests\Feature\Console;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Jobs\SendPaymentReminders;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\StockDay;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Notifications\PaymentReminderNotification;
use App\Services\Planning\PaymentReminders;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Ödeme hatırlatıcısı (ADR 0024): kart son ödemeleri ve tekrarlayan
 * giderler, her ödeme bir kez, kullanıcının seçtiği gün kadar önce.
 */
class PaymentRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $card;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->on('2026-03-20');
        Notification::fake();

        $this->user = User::factory()->create(['payment_reminder_days' => 7]);
        // Kesim 15'inde, son ödeme 10 gün sonra: 15 Mart ekstresinin son ödemesi 25 Mart.
        $this->card = Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000',
        ]);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '100000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function on(string $date): void
    {
        $this->travelTo($date.' 08:30:00');
        CarbonImmutable::setTestNow($date.' 08:30:00');
    }

    private function spend(Account $account, string $amount, string $date): void
    {
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date,
        ]);
    }

    private function payCard(string $amount, string $date): void
    {
        Transfer::create([
            'user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $this->card->id,
            'amount' => Money::of($amount, Currency::TRY), 'date' => $date,
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function rule(array $overrides = []): RecurringRule
    {
        return RecurringRule::create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => Money::of('12500', Currency::TRY), 'description' => 'Kira',
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-03-22',
            ...$overrides,
        ]);
    }

    private function sendReminders(): void
    {
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}> */
    private function remindedItems(?User $user = null): array
    {
        $items = [];
        Notification::assertSentTo($user ?? $this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) use (&$items) {
            array_push($items, ...$n->items);

            return true;
        });

        return $items;
    }

    public function test_card_statement_and_recurring_expense_are_reminded_once(): void
    {
        $this->spend($this->card, '1000', '2026-03-10');
        $this->payCard('400', '2026-03-18');
        $this->rule();

        $this->sendReminders();
        // Sonraki çalıştırma önceden hatırlatılanları tek okumayla eler: hiç yazma denemez.
        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            $writes += (int) str_starts_with($query->sql, 'insert');
        });
        $this->sendReminders();
        $this->assertSame(0, $writes);

        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        $items = $this->remindedItems();
        $this->assertSame(['2026-03-22', '2026-03-25'], array_column($items, 'due_on'));
        $this->assertSame(['recurring', 'card'], array_column($items, 'kind'));
        // Kesimden sonra ödenen 400 düşülür: kalan 600.
        $this->assertSame([1250000, 60000], array_column($items, 'amount_minor'));
        $this->assertSame(2, DB::table('payment_reminders')->count());
    }

    public function test_the_last_day_to_cancel_is_reminded_once_even_for_card_subscriptions(): void
    {
        $trial = $this->rule(['account_id' => $this->card->id, 'description' => 'Dizi', 'amount' => Money::of('199', Currency::TRY), 'start_date' => '2026-04-20', 'cancel_by' => '2026-03-27']);
        // Pencerenin dışında, geçmiş, durdurulmuş ve arşivli hesaptaki hatırlatılmaz.
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        foreach ([['cancel_by' => '2026-03-28'], ['cancel_by' => '2026-03-19'], ['cancel_by' => '2026-03-25', 'paused_at' => now()], ['cancel_by' => '2026-03-25', 'account_id' => $archived->id]] as $other) {
            $this->rule(['start_date' => '2026-04-20', ...$other]);
        }

        $this->sendReminders();
        $this->sendReminders();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        $this->assertSame([['cancel_by', $trial->id, '2026-03-27', 19900]], array_map(fn ($i) => [$i['kind'], $i['ref_id'], $i['due_on'], $i['amount_minor']], $this->remindedItems()));
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $mail = $n->toMail($this->user);

            return $mail->subject === 'İptal için son gün: Dizi' && $n->toArray($this->user)['title'] === 'İptal günü yaklaşıyor'
                && in_array('• Dizi: iptal için son gün 27.03.2026 (7 gün sonra); iptal etmezsen 199,00 TRY ödenecek', $mail->introLines, true);
        });

        // Tarih ertelenince yeniden hatırlatılır.
        $trial->update(['cancel_by' => '2026-03-26']);
        $this->sendReminders();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 2);
    }

    public function test_payments_and_cancellations_share_one_summary(): void
    {
        $this->rule(['cancel_by' => '2026-03-21']);
        $this->sendReminders();
        $this->assertSame(['cancel_by', 'recurring'], array_column($this->remindedItems(), 'kind'));
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, fn (PaymentReminderNotification $n) => $n->toMail($this->user)->subject === 'Yaklaşan ödemeler (2)'
            && str_starts_with($n->toArray($this->user)['body'], '2 hatırlatman var. İlki: Kira: iptal için son gün yarın; iptal etmezsen 12.500,00 TRY ödenecek'));
    }

    /** @param  array<string, mixed>  $overrides */
    private function product(array $overrides = []): Warranty
    {
        return Warranty::create(['user_id' => $this->user->id, 'name' => 'Kulaklık', 'online' => true, 'delivered_on' => '2026-03-13', 'warranty_months' => 24, ...$overrides]);
    }

    /** @return list<array{string, int, string}> */
    private function deadlines(): array
    {
        return array_map(fn ($i) => [$i['kind'], $i['ref_id'], $i['due_on']], $this->remindedItems());
    }

    public function test_return_warranty_and_lease_days_are_reminded_once_each_with_its_own_lead(): void
    {
        // Seçilen süre 7 gün: iade 27 Mart'ta. Garanti 30, kira 35 gün önce; hepsi pencerenin son gününde.
        $phone = $this->product();
        $old = $this->product(['name' => 'Fırın', 'delivered_on' => '2024-04-09', 'repair_days' => 10]);
        $rent = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule(['start_date' => '2026-04-24'])->id, 'started_on' => '2024-04-24']);
        // Bir gün uzaktakiler, izlenmeyen ürün ve başkasının ürünü girmez.
        $this->product(['delivered_on' => '2026-03-14']);
        $this->product(['delivered_on' => '2024-04-20']);
        $this->product(['closed_on' => '2026-03-15']);
        Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule(['start_date' => '2026-04-25'])->id, 'started_on' => '2024-04-25']);
        $this->product(['user_id' => User::factory()->create(['payment_reminder_days' => 0])->id]);

        $this->sendReminders();
        $this->sendReminders();

        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        $this->assertSame([['return_by', $phone->id, '2026-03-27'], ['warranty_end', $old->id, '2026-04-19'], ['rent_renewal', $rent->id, '2026-04-24']], $this->deadlines());
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $mail = $n->toMail($this->user);
            $data = $n->toArray($this->user);
            $this->assertSame('Yaklaşan son günler (3)', $mail->subject);
            $this->assertSame('Yaklaşan son günler', $data['title']);
            $this->assertSame('3 hatırlatman var. İlki: Kulaklık: iade süresinin son günü 27.03.2026 (7 gün sonra)', $data['body']);
            $this->assertSame('/calendar?ay=2026-03&gun=2026-03-27', $data['url']);
            $this->assertContains('• Fırın: garantinin son günü 19.04.2026 (30 gün sonra)', $mail->introLines);
            $this->assertContains('• Kira: sözleşme 24.04.2026 (35 gün sonra) yenileniyor', $mail->introLines);

            return true;
        });
    }

    public function test_vehicle_days_are_reminded_with_their_own_lead_and_a_paid_tax_is_not(): void
    {
        // 31 Temmuz 2027 cumartesidir: MTV 2 Ağustos'ta biter, ödeme gibi 7 gün kala hatırlatılır. Öbürleri 30 gün.
        $this->on('2027-07-26');
        $car = Vehicle::create(['user_id' => $this->user->id, 'name' => 'Araba', 'mtv' => true, 'mtv_minor' => 285000, 'inspection_on' => '2027-08-25', 'insurance_on' => '2027-08-26', 'casco_on' => '2027-07-25']);
        Vehicle::create(['user_id' => $this->user->id, 'name' => 'Ödenmiş', 'mtv' => true, 'mtv_paid_due' => '2027-08-02']);
        Vehicle::create(['user_id' => $this->user->id, 'name' => 'Muaf', 'mtv' => false]);
        Vehicle::create(['user_id' => $this->user->id, 'name' => 'Satılan', 'mtv' => true, 'exhaust_on' => '2027-08-01', 'closed_on' => '2027-07-01']);

        $this->sendReminders();
        $this->sendReminders();

        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        $this->assertSame([['vehicle_tax', $car->id, '2027-08-02'], ['inspection_end', $car->id, '2027-08-25']], $this->deadlines());
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $this->assertSame(['• Araba MTV taksiti: 2.850,00 TRY, 02.08.2027 (7 gün sonra)', '• Araba: muayenenin son günü 25.08.2027 (30 gün sonra)'], array_slice($n->toMail($this->user)->introLines, 1));

            return true;
        });
    }

    public function test_stock_days_are_reminded_only_while_the_section_is_open(): void
    {
        $add = fn (string $kind, string $date, array $with = []) => StockDay::create([...['user_id' => $this->user->id, 'kind' => $kind, 'name' => 'Yeni AŞ', 'on_date' => $date], ...$with]);
        $last = $add(StockDay::IPO, '2026-03-27');
        $add(StockDay::REPORT, '2026-03-28');
        $add(StockDay::DIVIDEND, '2026-03-19');
        $add(StockDay::DIVIDEND, '2026-03-21', ['user_id' => User::factory()->create(['payment_reminder_days' => 0])->id]);

        config(['stocks.enabled' => false]);
        $this->sendReminders();
        Notification::assertNothingSent();

        config(['stocks.enabled' => true]);
        $this->sendReminders();
        $this->sendReminders();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        $this->assertSame([['stock_ipo', $last->id, '2026-03-27']], $this->deadlines());
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $this->assertSame('Talep toplamanın son günü: Yeni AŞ', $n->toMail($this->user)->subject);
            $this->assertSame(['Halka arzda talep toplama bitiyor', 'Yeni AŞ: talep toplamanın son günü 27.03.2026 (7 gün sonra)'], [$n->toArray($this->user)['title'], $n->toArray($this->user)['body']]);

            return true;
        });
    }

    public function test_a_single_deadline_names_itself_and_mixes_with_payments(): void
    {
        $item = fn (string $kind, ?int $minor = null) => ['kind' => $kind, 'ref_id' => 1, 'due_on' => '2026-03-20', 'title' => 'Ev', 'amount_minor' => $minor, 'currency' => 'TRY', 'estimated' => false];
        foreach (['rent_renewal' => ['Kira yenilemesi: Ev', 'Kira yenilemesi yaklaşıyor'], 'rent_change' => ['Yeni kirayı onayla: Ev', 'Yeni kirayı onayla'], 'return_by' => ['İade için son gün: Ev', 'İade süresi bitiyor'], 'warranty_end' => ['Garantinin son günü: Ev', 'Garanti süresi bitiyor'], 'vehicle_tax' => ['MTV için son gün: Ev', 'MTV ödemesi yaklaşıyor'], 'inspection_end' => ['Araç muayenesi: Ev', 'Araç muayenesi yaklaşıyor'], 'exhaust_end' => ['Egzoz ölçümü: Ev', 'Egzoz ölçümü yaklaşıyor'], 'insurance_end' => ['Trafik sigortası bitiyor: Ev', 'Trafik sigortası bitiyor'], 'casco_end' => ['Kasko bitiyor: Ev', 'Kasko bitiyor'], 'rent_tax_filing' => ['Beyanname için son gün: Ev', 'Kira beyannamesi yaklaşıyor'], 'rent_tax_second' => ['İkinci taksit için son gün: Ev', 'Kira vergisinin ikinci taksidi yaklaşıyor']] as $kind => $texts) {
            $one = new PaymentReminderNotification([$item($kind)], '2026-03-20');
            $this->assertSame($texts, [$one->toMail($this->user)->subject, $one->toArray($this->user)['title']]);
        }

        $mixed = new PaymentReminderNotification([$item('return_by'), $item('recurring', 5000)], '2026-03-20');
        $this->assertSame(['Yaklaşan ödemeler (2)', 'Yaklaşan ödemeler'], [$mixed->toMail($this->user)->subject, $mixed->toArray($this->user)['title']]);
        $this->assertSame(['• Ev: iade süresinin son günü bugün', '• Ev: 50,00 TRY, bugün'], array_slice($mixed->toMail($this->user)->introLines, 1));
    }

    public function test_the_renewal_is_reminded_again_when_the_new_rent_can_be_approved(): void
    {
        $rent = Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule(['start_date' => '2026-03-25'])->id, 'started_on' => '2024-04-05']);
        $deadlines = fn () => array_values(array_filter(array_map(fn ($i) => $i['kind'].' '.$i['due_on'], $this->remindedItems()), fn ($i) => str_starts_with($i, 'rent')));
        // 16 gün kala ilki; eski dönemin 25 Mart ödemesi hâlâ bekliyor.
        $this->sendReminders();
        $this->assertSame(['rent_renewal 2026-04-05'], $deadlines());

        // 7 gün kala, ödeme yazılmışsa ikincisi; her biri bir kez.
        $this->on('2026-03-29');
        $this->artisan('finance:generate-recurring')->assertSuccessful();
        $this->sendReminders();
        $this->sendReminders();
        $this->assertSame(['rent_renewal 2026-04-05', 'rent_change 2026-04-05'], $deadlines());

        // Onaylanan yenileme hatırlatılmaz.
        DB::table('payment_reminders')->delete();
        $rent->update(['raised_for' => '2026-04-05', 'raised_from_minor' => 1250000]);
        $this->assertSame([], app(PaymentReminders::class)->upcoming($this->user->id, 7, CarbonImmutable::parse('2026-03-29'), false, false, false, true));
    }

    public function test_a_lease_that_ends_or_stops_is_not_reminded(): void
    {
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        foreach ([['paused_at' => now()], ['end_date' => '2026-04-19'], ['account_id' => $archived->id]] as $other) {
            Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule(['start_date' => '2026-04-05', ...$other])->id, 'started_on' => '2024-04-20']);
        }
        // Bu yıl başlayan sözleşmenin ilk günü yenileme değildir.
        Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->rule(['start_date' => '2026-04-05'])->id, 'started_on' => '2026-03-25']);

        $this->sendReminders();
        Notification::assertNothingSent();
    }

    public function test_paid_statements_and_charges_inside_the_card_are_not_reminded(): void
    {
        $this->spend($this->card, '1000', '2026-03-10');
        $this->payCard('1000', '2026-03-16');
        // Kartla ödenen abonelik zaten ekstrede; gelir ve durdurulmuş gider hatırlatılmaz.
        $this->rule(['account_id' => $this->card->id, 'description' => 'Dizi']);
        $this->rule(['type' => 'income', 'description' => 'Maaş']);
        $this->rule(['description' => 'Spor', 'paused_at' => now()]);

        $this->sendReminders();

        Notification::assertNothingSent();
    }

    public function test_window_follows_the_users_choice_and_each_payment_is_reminded_once(): void
    {
        $this->user->update(['payment_reminder_days' => 3]);
        $this->spend($this->card, '1000', '2026-03-10');
        $this->rule();

        // 20 Mart, 3 gün: kira (22) var, kart (25) yok.
        $this->sendReminders();
        $this->assertSame(['recurring'], array_column($this->remindedItems(), 'kind'));

        // 22 Mart: kart pencereye girer; kira ikinci kez gelmez.
        $this->on('2026-03-22');
        $this->sendReminders();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 2);
        $this->assertSame(['recurring', 'card'], array_column($this->remindedItems(), 'kind'));
    }

    public function test_payment_on_the_last_day_of_the_window_is_reminded_on_time(): void
    {
        // Pencerenin son günü dahil: 20 Mart + 3 gün = 23 Mart'taki tekrar bugün hatırlatılır.
        // İş günü İstanbul saatinde okunsa da tarih UTC gece yarısı olarak karşılaştırılır.
        $this->user->update(['payment_reminder_days' => 3]);
        $this->rule(['start_date' => '2026-03-23', 'description' => 'İnternet']);

        $this->sendReminders();

        $this->assertSame([['recurring', '2026-03-23']], array_map(fn ($i) => [$i['kind'], $i['due_on']], $this->remindedItems()));
        $this->assertCount(1, app(PaymentReminders::class)->upcoming($this->user->id, 3, CarbonImmutable::parse('2026-03-20', 'Europe/Istanbul')));
    }

    public function test_open_period_amount_is_marked_as_estimate(): void
    {
        // Son ödeme kesimden 3 gün sonra: 22 Mart kesimi, 25 Mart son ödeme; dönem açık.
        $this->card->update(['statement_day' => 22, 'payment_due_days' => 3]);
        $this->spend($this->card, '250', '2026-03-18');

        $this->sendReminders();

        [$item] = $this->remindedItems();
        $this->assertTrue($item['estimated']);
        $this->assertSame(25000, $item['amount_minor']);
        $mail = (new PaymentReminderNotification([$item], '2026-03-20'))->toMail($this->user)->render();
        $this->assertStringContainsString('(tahmini)', (string) $mail);
        $this->assertStringContainsString('25.03.2026 (5 gün sonra)', (string) $mail);
    }

    public function test_titles_are_cleaned_and_fall_back_to_the_category(): void
    {
        $this->rule(['description' => "Kira\r\nBcc: x@example.test \u{202E}gpj.exe"]);
        $this->rule(['description' => null, 'start_date' => '2026-03-23']);

        $this->sendReminders();

        $titles = array_column($this->remindedItems(), 'title');
        $this->assertSame('Kira Bcc: x@example.test gpj.exe', $titles[0]);
        $this->assertSame('Market', $titles[1]);
        $subject = (new PaymentReminderNotification([$this->remindedItems()[0]], '2026-03-20'))->toMail($this->user)->subject;
        $this->assertStringNotContainsString("\n", (string) $subject);
        // Uzun başlık 60 karakter ve üç nokta.
        $this->assertSame(str_repeat('ş', 60).'…', PaymentReminders::title(str_repeat('ş', 100)));
    }

    /** Ekstresi borçlu kartı olan başka bir kullanıcı. @param  array<string, mixed>  $attributes */
    private function userWithCardDebt(array $attributes = []): User
    {
        $other = User::factory()->create(['payment_reminder_days' => 7, ...$attributes]);
        $card = Account::factory()->create(['user_id' => $other->id, 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => 10]);
        Transaction::factory()->create(['user_id' => $other->id, 'account_id' => $card->id, 'type' => 'expense', 'amount' => '100', 'date' => '2026-03-10',
            'category_id' => Category::factory()->create(['user_id' => $other->id])->id]);

        return $other;
    }

    public function test_command_queues_only_users_who_can_have_a_reminder(): void
    {
        Queue::fake();
        $this->spend($this->card, '1000', '2026-03-10');
        $renter = User::factory()->create(['payment_reminder_days' => 7]);
        $renterBank = Account::factory()->create(['user_id' => $renter->id]);
        RecurringRule::create(['user_id' => $renter->id, 'account_id' => $renterBank->id, 'category_id' => Category::factory()->create(['user_id' => $renter->id])->id,
            'type' => 'expense', 'amount' => Money::of('100', Currency::TRY), 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-03-22']);
        User::factory()->create(['payment_reminder_days' => 7]);   // kartı da kuralı da yok
        $this->userWithCardDebt(['is_demo' => true]);
        $this->userWithCardDebt(['payment_reminder_days' => 0]);
        $this->userWithCardDebt(['deletion_scheduled_at' => now()->addDays(7)]);

        $owner = User::factory()->create(['payment_reminder_days' => 7]);
        $this->product(['user_id' => $owner->id]);
        $this->product(['user_id' => User::factory()->create(['payment_reminder_days' => 7])->id, 'closed_on' => '2026-03-15']);

        $this->sendReminders();

        $pushed = [];
        Queue::assertPushed(SendPaymentReminders::class, function (SendPaymentReminders $job) use (&$pushed) {
            $pushed[$job->userId] = [$job->cards, $job->recurring, $job->deadlines];

            return true;
        });
        ksort($pushed);
        $this->assertSame([$this->user->id => [true, false, false], $renter->id => [false, true, false], $owner->id => [false, false, true]], $pushed);
    }

    public function test_job_itself_skips_disabled_demo_and_leaving_users(): void
    {
        // Komut onları seçmez; iş yine de (kuyrukta beklerken ayar değişmiş olabilir) göndermez.
        $users = [
            $this->userWithCardDebt(['payment_reminder_days' => 0]),
            $this->userWithCardDebt(['is_demo' => true]),
            $this->userWithCardDebt(['deletion_scheduled_at' => now()->addDays(7)]),
        ];
        foreach ($users as $other) {
            (new SendPaymentReminders($other->id, '2026-03-20'))->handle(app(PaymentReminders::class));
        }

        Notification::assertNothingSent();
        // Aynı kurulum hatırlatmayı açık, gerçek bir kullanıcıda bildirim üretir.
        (new SendPaymentReminders($this->userWithCardDebt()->id, '2026-03-20'))->handle(app(PaymentReminders::class));
        Notification::assertSentTimes(PaymentReminderNotification::class, 1);
    }

    public function test_concurrent_job_cannot_send_the_same_payment_twice(): void
    {
        $rule = $this->rule();
        // Başka bir iş, bu iş okuduktan hemen sonra aynı kalemi alır.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $rule) {
            if (! $raced && str_starts_with($query->sql, 'select `kind`, `ref_id`, `due_on` from `payment_reminders`')) {
                $raced = true;
                DB::table('payment_reminders')->insert(['user_id' => $this->user->id, 'kind' => 'recurring', 'ref_id' => $rule->id, 'due_on' => '2026-03-22', 'created_at' => now()]);
            }
        });

        (new SendPaymentReminders($this->user->id, '2026-03-20'))->handle(app(PaymentReminders::class));

        $this->assertTrue($raced);
        Notification::assertNothingSent();
    }

    public function test_unwritten_past_occurrences_and_zero_days_are_not_reminded(): void
    {
        // 18 Mart'taki tekrar henüz yazılmamış (üretici yazacak); hatırlatılmaz.
        $this->rule(['start_date' => '2026-03-18']);
        $this->sendReminders();
        Notification::assertNothingSent();

        // Gün sayısı 0 ise bugün olan ödeme bile listelenmez.
        $this->rule(['start_date' => '2026-03-20', 'description' => 'Bugün']);
        $this->assertSame([], app(PaymentReminders::class)->upcoming($this->user->id, 0, CarbonImmutable::parse('2026-03-20')));
        $this->assertCount(1, app(PaymentReminders::class)->upcoming($this->user->id, 1, CarbonImmutable::parse('2026-03-20')));
    }

    public function test_failed_send_releases_the_claims_so_a_retry_can_send(): void
    {
        $this->rule();
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('posta sunucusu yok'));

        try {
            (new SendPaymentReminders($this->user->id, '2026-03-20'))->handle(app(PaymentReminders::class));
            $this->fail('Hata yukarı iletilmeli (iş yeniden denensin).');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, DB::table('payment_reminders')->count());
    }

    public function test_reminder_days_setting_accepts_only_the_offered_choices(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 4])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_reminder_days');

        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 0])->assertOk();
        // actingAs bellekteki nesneyi kullanır; gerçek istek kullanıcıyı veritabanından okur.
        $this->actingAs($this->user->fresh())->getJson('/api/v1/settings')->assertJsonPath('data.payment_reminder_days', 0);

        // Alan verilmezse değişmez (eski istemciler).
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'USD', 'locale' => 'tr'])->assertOk();
        $this->assertSame(0, $this->user->fresh()->payment_reminder_days);
    }

    public function test_reminders_are_scheduled_and_pruned(): void
    {
        $commands = array_map(fn ($e) => (string) $e->command, app(Schedule::class)->events());
        $this->assertNotEmpty(preg_grep('/finance:send-payment-reminders$/', $commands));

        DB::table('payment_reminders')->insert([
            ['user_id' => $this->user->id, 'kind' => 'card', 'ref_id' => 1, 'due_on' => '2025-11-25', 'created_at' => now()->subDays(120)],
            ['user_id' => $this->user->id, 'kind' => 'card', 'ref_id' => 1, 'due_on' => '2026-03-25', 'created_at' => now()],
        ]);
        $this->artisan('finance:prune')->assertSuccessful();
        $this->assertSame(['2026-03-25'], DB::table('payment_reminders')->pluck('due_on')->map(fn ($d) => substr((string) $d, 0, 10))->all());
    }
}
