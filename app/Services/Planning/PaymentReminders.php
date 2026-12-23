<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\RecurringRule;
use App\Services\Cards\CardOverview;
use Carbon\CarbonImmutable;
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

    /** Kullanıcının seçebileceği gün sayıları; 0 kapalı. */
    public const DAY_CHOICES = [0, 1, 2, 3, 5, 7];

    public function __construct(private CardOverview $cards) {}

    /**
     * $today dahil, $days gün sonrasına kadar (dahil) ödenecekler; tarihe göre sıralı.
     * $cards / $recurring / $debts false ise o kaynak hiç sorgulanmaz (kullanıcıda yoktur).
     *
     * @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}>
     */
    public function upcoming(int $userId, int $days, CarbonImmutable $today, bool $cards = true, bool $recurring = true, bool $debts = true): array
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
        ];
        usort($items, fn ($a, $b) => [$a['due_on'], $a['kind'], $a['ref_id']] <=> [$b['due_on'], $b['kind'], $b['ref_id']]);

        return $items;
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
            // Kesimden sonra yapılan ödemeler düşülür (aynı defterden, ek sorgusuz).
            $amount = $d['amount_minor'] - $d['paid_after_closing'];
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

    /** @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}> */
    private function debts(int $userId, CarbonImmutable $today, CarbonImmutable $until): array
    {
        $items = [];
        $add = function (string $kind, int $id, CarbonImmutable $date, string $title, int $minor, string $currency) use (&$items, $today) {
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
