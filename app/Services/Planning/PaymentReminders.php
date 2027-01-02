<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\RecurringRule;
use App\Models\SalaryLink;
use App\Models\SavingsCircle;
use App\Models\StockDay;
use App\Models\TermDeposit;
use App\Models\Vehicle;
use App\Services\Cards\CardOverview;
use App\Services\Salary\SalaryNets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Önümüzdeki günlerde ödenmesi gerekenler (ADR 0024).
 *
 * Kaynaklar çakışmaz:
 *  - Kredi kartı ekstresi: son ödeme günü penceredeyse. Taksitler ve kartla
 *    ödenen tekrarlayan giderler ekstrenin içindedir; ayrıca sayılmaz.
 *  - Tekrarlayan gider: kart dışındaki hesaplardan (kira, abonelik).
 *  - İptal için son gün (ADR 0057): karttan ödenen abonelik de girer.
 *  - Kredi taksiti, elden borç ve alacağın günü (ADR 0043). Yalnızca kullanıcıya
 *    yazılır; borçlu ya da alacaklı kişiye hiçbir şey gönderilmez.
 *  - Altın ya da para gününün toplanması ve kullanıcının sırası (ADR 0094); altında tutarsızdır.
 *  - Vadeli hesabın vadesi (ADR 0096): ödeme değildir, ele geçecek tutarı yazar.
 *  - Net maaşın değişeceği ödeme (ADR 0101): gider değildir, yeni tutarı onaylamak için.
 *  - Kira yenilemesi, iadenin ve garantinin son günü (ADR 0087), zekât günü (ADR 0103): ödeme değildir, tutarsızdır.
 *
 * Kesilmiş ekstrede kesimden sonra karta yapılan ödemeler düşülür: tamamı
 * ödenmiş ekstre hatırlatılmaz, kısmen ödenmişte kalan tutar bildirilir.
 * Açık dönemdeki (henüz kesilmemiş) ekstrenin tutarı tahmindir.
 */
final class PaymentReminders
{
    public const KIND_CARD = 'card';

    public const KIND_RECURRING = 'recurring';

    public const KIND_CANCEL = 'cancel_by';

    public const KIND_LOAN = 'loan';

    public const KIND_DEBT = 'debt';

    public const KIND_RECEIVABLE = 'receivable';

    /** Gün takibi (ADR 0094): verilecek dönem ve kullanıcının sırası. */
    public const KIND_CIRCLE = 'circle';

    public const KIND_CIRCLE_TURN = 'circle_turn';

    /** Vadeli hesabın vadesi (ADR 0096). */
    public const KIND_DEPOSIT = 'deposit';

    /** Yeni kira artık onaylanabilir (ADR 0088): yenilemenin ikinci ve son hatırlatması. */
    public const KIND_RENT_CHANGE = 'rent_change';

    /** Net maaş sıradaki ödemede değişiyor, yeni tutar onaylanabilir (ADR 0101). */
    public const KIND_SALARY = 'salary_change';

    /** Zekât gününün kendisi (ADR 0103): yaklaşırken bir kez, o gün bir kez daha. */
    public const KIND_ZAKAT_TODAY = 'zakat_today';

    /** Kullanıcının seçebileceği gün sayıları; 0 kapalı. */
    public const DAY_CHOICES = [0, 1, 2, 3, 5, 7];

    /**
     * Seçilen günden bağımsız süreler: garantide servise gidecek, kirada m. 345'teki
     * 30 günlük bildirimi yapacak, araçta randevu alacak ve teklif toplayacak vakit kalmalı.
     */
    public const RENT_DAYS = 35;

    public const WARRANTY_DAYS = 30;

    public const VEHICLE_DAYS = 30;

    /** Beyanname 1 Mart'ta verilmeye başlar. */
    public const RENT_TAX_DAYS = 30;

    /** Kalemleri gözden geçirip zekâtı ayıracak vakit. */
    public const ZAKAT_DAYS = 15;

    public function __construct(private CardOverview $cards, private Deadlines $deadlines) {}

    /**
     * $today dahil, $days gün sonrasına kadar (dahil) ödenecekler; tarihe göre sıralı.
     * $cards / $recurring / $debts false ise o kaynak hiç sorgulanmaz (kullanıcıda yoktur).
     * $deadlines ödeme olmayan son günleri de ekler; onların penceresi türe göredir.
     *
     * @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}>
     */
    public function upcoming(int $userId, int $days, CarbonImmutable $today, bool $cards = true, bool $recurring = true, bool $debts = true, bool $deadlines = false): array
    {
        if ($days <= 0) {
            return [];
        }
        // İş günü, saat dilimi ne olursa olsun UTC gece yarısı olarak kullanılır
        // (ADR 0022): kural tarihleri öyle saklanır. İstanbul gece yarısı (UTC 21:00)
        // kalsaydı pencerenin son günündeki tekrar dışarıda kalırdı.
        $today = CarbonImmutable::parse($today->toDateString());
        $until = $today->addDays($days);

        $items = [
            ...($cards ? $this->cardStatements($userId, $today, $until) : []),
            ...($recurring ? $this->recurringExpenses($userId, $today, $until) : []),
            ...($recurring ? $this->cancellations($userId, $today, $until) : []),
            ...($debts ? $this->debts($userId, $today, $until) : []),
            ...($deadlines ? $this->deadlines($userId, $days, $today) : []),
            ...($deadlines ? $this->salary($userId, $today, $until) : []),
        ];
        usort($items, fn ($a, $b) => [$a['due_on'], $a['kind'], $a['ref_id']] <=> [$b['due_on'], $b['kind'], $b['ref_id']]);

        return $items;
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}> */
    private function deadlines(int $userId, int $days, CarbonImmutable $today): array
    {
        $lead = [
            Deadlines::RENT => self::RENT_DAYS, Deadlines::RETURN => $days, Deadlines::WARRANTY => self::WARRANTY_DAYS,
            Deadlines::RENT_TAX => self::RENT_TAX_DAYS, Deadlines::RENT_TAX_SECOND => $days, Deadlines::ZAKAT => self::ZAKAT_DAYS,
            Deadlines::VEHICLE_TAX => $days, ...array_fill_keys(Vehicle::DATES, self::VEHICLE_DAYS),
            ...array_fill_keys(StockDay::KINDS, $days),
        ];
        $items = [];
        foreach ($this->deadlines->between($userId, $today, $today->addDays(max($lead))) as $d) {
            $kind = $d['kind'];
            // Bildirim metinleri Türkçedir; başlık da uygulamanın dilinden bağımsız kalır.
            if (in_array($kind, [Deadlines::RENT_TAX, Deadlines::RENT_TAX_SECOND], true)) {
                $d['title'] = __('rentTax.reminder', ['year' => $d['ref_id']], 'tr');
            }
            if ($kind === Deadlines::ZAKAT) {
                $d['title'] = __('zakat.reminder', [], 'tr');
                $kind = $d['date']->equalTo($today) ? self::KIND_ZAKAT_TODAY : $kind;
            }
            if (isset($d['rent'])) {
                if ($d['rent']->isRaisedFor($d['date'])) {
                    continue;
                }
                $kind = $d['date']->lessThanOrEqualTo($today->addDays($days)) && $d['rent']->canRaiseFor($d['date']) ? self::KIND_RENT_CHANGE : $kind;
            }
            if ($d['date']->lessThanOrEqualTo($today->addDays($lead[$d['kind']]))) {
                $items[] = ['kind' => $kind, 'ref_id' => $d['ref_id'], 'due_on' => $d['date']->toDateString(), 'title' => self::title($d['title']), 'amount_minor' => $d['amount_minor'] ?? null, 'currency' => 'TRY', 'estimated' => false];
            }
        }

        return $items;
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}> */
    private function salary(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $link = SalaryLink::with('rule.category:id,name')->where('user_id', $userId)
            ->whereHas('rule', fn (Builder $q) => $q->whereNull('paused_at')->whereBetween('next_run_on', [$today->toDateString(), $until->toDateString()])
                ->whereHas('account', fn (Builder $a) => $a->whereNull('archived_at')))->first();
        $net = $link === null ? null : SalaryNets::of($userId)?->firstChange($link->rule);

        return $net === null ? [] : [[
            'kind' => self::KIND_SALARY, 'ref_id' => $link->id, 'due_on' => (string) $link->rule->next_run_on?->toDateString(),
            'title' => self::title($link->rule->description ?: (string) $link->rule->category?->name), 'amount_minor' => $net, 'currency' => 'TRY', 'estimated' => true,
        ]];
    }

    /**
     * Kullanıcının yazdığı başlık e-posta konusuna ve satırına girer: kontrol
     * ve yön karakterleri (U+202E gibi, metni ters gösterip yanıltır) atılır,
     * satır sonları birleşir, uzunluk sınırlanır.
     */
    public static function title(string $text): string
    {
        return Str::limit(Str::squish((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $text)), 60, '…');
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}> */
    private function cardStatements(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];
        foreach ($this->cards->dueDates($userId, $today, $until, $today) as $d) {
            // Kesimden önce ya da sonra yapılan ödemeler düşülmüştür.
            $amount = $d['remaining_minor'];
            if ($amount <= 0) {
                continue;
            }
            $items[] = [
                'kind' => self::KIND_CARD,
                'ref_id' => $d['account_id'],
                'due_on' => $d['date'],
                'title' => self::title($d['name']),
                'amount_minor' => $amount,
                'currency' => $d['currency'],
                'estimated' => $d['estimated'],
            ];
        }

        return $items;
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}> */
    private function debts(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];
        $add = function (string $kind, int $id, CarbonImmutable $date, string $title, ?int $minor, string $currency) use (&$items, $today) {
            if ($date->greaterThanOrEqualTo($today)) {
                $items[] = ['kind' => $kind, 'ref_id' => $id, 'due_on' => $date->toDateString(), 'title' => self::title($title), 'amount_minor' => $minor, 'currency' => $currency, 'estimated' => false];
            }
        };

        $loans = Loan::where('user_id', $userId)->whereNotNull('next_due_on')->where('next_due_on', '<=', $until->toDateString())
            ->whereIn('account_id', Account::where('user_id', $userId)->active()->select('id'))->get();
        foreach ($loans as $loan) {
            foreach ($loan->pending($until) as $i) {
                $add(self::KIND_LOAN, $loan->id, $i['date'], $loan->label($i['number']), $i['amount_minor'], (string) $loan->currency);
            }
        }
        foreach ([self::KIND_DEBT => PersonalDebt::BORROWED, self::KIND_RECEIVABLE => PersonalDebt::LENT] as $kind => $direction) {
            foreach (PersonalDebt::unpaid($userId, $until, $direction) as $d) {
                $add($kind, $d['id'], $d['due_on'], $d['person'], $d['remaining'], $d['currency']);
            }
        }
        foreach (SavingsCircle::upcoming($userId, $today, $until) as $c) {
            $add($c['kind'], $c['ref_id'], $c['date'], $c['title'], $c['amount_minor'], $c['currency']);
        }
        foreach (TermDeposit::maturing($userId, $until) as $d) {
            $add(self::KIND_DEPOSIT, $d->id, $d->matures_on, $d->bank, $d->total(), $d->currency);
        }

        return $items;
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}> */
    private function cancellations(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        return array_values(RecurringRule::query()->cancelBetween($userId, $today, $until)->get()->map(fn (RecurringRule $rule) => [
            'kind' => self::KIND_CANCEL,
            'ref_id' => $rule->id,
            'due_on' => (string) $rule->cancel_by?->toDateString(),
            'title' => self::title($rule->description ?: (string) $rule->category?->name),
            'amount_minor' => $rule->amount->minor,
            'currency' => $rule->currency,
            'estimated' => (bool) $rule->amount_varies,
        ])->all());
    }

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}> */
    private function recurringExpenses(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $rules = RecurringRule::query()
            ->where('user_id', $userId)
            ->where('type', 'expense')
            ->whereNull('paused_at')
            ->whereNotNull('next_run_on')
            ->whereDate('next_run_on', '<=', $until->toDateString())
            ->whereIn('account_id', Account::where('user_id', $userId)->active()
                ->where('type', '!=', Account::CREDIT_CARD)->select('id'))
            ->get();
        // Kategori adı yalnızca açıklaması boş kuralın başlığı için gerekir.
        $rules->filter(fn (RecurringRule $r) => blank($r->description))->load('category:id,name');

        $items = [];
        foreach ($rules as $rule) {
            foreach ($rule->pendingOccurrencesUntil($until) as $date) {
                // Henüz yazılmamış geçmiş tekrar hatırlatılmaz: üretici onu kendisi yazar.
                if ($date->lessThan($today)) {
                    continue;
                }
                $items[] = [
                    'kind' => self::KIND_RECURRING,
                    'ref_id' => $rule->id,
                    'due_on' => $date->toDateString(),
                    'title' => self::title($rule->description ?: (string) $rule->category?->name),
                    'amount_minor' => $rule->amount->minor,
                    'currency' => $rule->currency,
                    'estimated' => (bool) $rule->amount_varies,
                ];
            }
        }

        return $items;
    }
}
