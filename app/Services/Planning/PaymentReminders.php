<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\RecurringRule;
use App\Services\Cards\CardOverview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Önümüzdeki günlerde ödenmesi gerekenler (ADR 0024).
 *
 * İki kaynak vardır ve ikisi çakışmaz:
 *  - Kredi kartı ekstresi: son ödeme günü penceredeyse. Taksitler ve kartla
 *    ödenen tekrarlayan giderler ekstrenin içindedir; ayrıca sayılmaz.
 *  - Tekrarlayan gider: kart dışındaki hesaplardan (kira, abonelik).
 *
 * Kesilmiş ekstrede kesimden sonra karta yapılan ödemeler düşülür: tamamı
 * ödenmiş ekstre hatırlatılmaz, kısmen ödenmişte kalan tutar bildirilir.
 * Açık dönemdeki (henüz kesilmemiş) ekstrenin tutarı tahmindir.
 */
final class PaymentReminders
{
    public const KIND_CARD = 'card';

    public const KIND_RECURRING = 'recurring';

    /** Kullanıcının seçebileceği gün sayıları; 0 kapalı. */
    public const DAY_CHOICES = [0, 1, 2, 3, 5, 7];

    public function __construct(private CardOverview $cards) {}

    /**
     * $today dahil, $days gün sonrasına kadar (dahil) ödenecekler; tarihe göre sıralı.
     * $cards / $recurring false ise o kaynak hiç sorgulanmaz (kullanıcıda yoktur).
     *
     * @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}>
     */
    public function upcoming(int $userId, int $days, CarbonImmutable $today, bool $cards = true, bool $recurring = true): array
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
                    'estimated' => false,
                ];
            }
        }

        return $items;
    }
}
