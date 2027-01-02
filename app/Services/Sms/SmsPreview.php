<?php

namespace App\Services\Sms;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;
use App\Services\Planning\ExpectedPayments;
use App\Services\Planning\RecurringMatcher;
use App\Services\Rules\TransactionRules;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * SMS önizlemesi (ADR 0021, aşama 5–6). Hiçbir şey yazmaz.
 *
 * Her SMS çözümlenir, sonra kullanıcının verisine oturtulur. SMS sayısı
 * ne olursa olsun sorgu sayısı sabittir (en çok 11): kalıplar, izler,
 * hesaplar, kurallar, geçmiş, kategoriler, son kullanılan hesap ve
 * tekrar/iptal için tarih penceresindeki işlemler, beklenen düzenli ödemeler.
 *
 * - Hesap: SMS'teki kartın son dört hanesi hesabın `card_last_four` alanıyla
 *   eşleşir. Tek hesap varsa o; birden çok eşleşme belirsizdir.
 * - Kategori: kural → geçmiş → "Diğer" → kullanıcı seçer.
 * - Tarih: yıl yoksa bugünü (+1 gün) geçmeyen en yakın tarih; tarih yoksa bugün.
 * - Para birimi hesabınkinden farklıysa kayıt kapalı: tutar hesabın biriminde girilir.
 * - Tekrar: aynı SMS daha önce kaydedildiyse ya da bu listede iki kez geçiyorsa
 *   tekrar; aynı hesap, tür ve tutarda ±1 gün içinde kayıt varsa "olası tekrar".
 * - Düzenli kural (ADR 0053): kuralın yazdığı kayıt SMS'ten birkaç gün önce ya da
 *   farklı tutarda olabilir. O da olası tekrardır; tutar farklıysa kayıt `recurring`
 *   ile döner ve kullanıcı tutarı düzeltmeyi seçebilir.
 * - Beklenen ödeme (ADR 0054): bekleyen fatura ya da kuralın sıradaki tekrarı `expected`
 *   ile döner; SMS kaydedilince o tekrar kapanır.
 */
class SmsPreview
{
    /** Tarihi yazmayan SMS'te "bugün"ün bir gün sonrasına kadar kabul edilir (saat dilimi farkı). */
    public const FUTURE_DAYS = 1;

    /** Provizyon iptali, harcamadan en çok bu kadar gün sonra gelir. */
    public const REVERSAL_DAYS = 7;

    /** "Diğer" kategorisi olarak tanınan adlar (sadeleştirilmiş). */
    private const FALLBACK_CATEGORIES = ['diger', 'other', 'genel', 'diger giderler', 'diger gelirler'];

    public function __construct(
        private SmsParser $parser,
        private SmsKeys $keys,
        private TransactionRules $rules,
        private CategorySuggester $suggester,
    ) {}

    /**
     * Kullanıcının son işlem kimliği. Önizlemeden önce okunur; kaydederken bundan
     * sonra eklenen aynı kayıtlar aranır (CommitSms).
     * shortcut: tam o anda commit edilmemiş bir ekleme görülmez, sıra numarası gerekirse değişir.
     */
    public function asOf(int $userId): int
    {
        return (int) Transaction::where('user_id', $userId)->max('id');
    }

    /**
     * @param  list<string>  $messages
     * @return list<array<string, mixed>>
     */
    public function preview(int $userId, array $messages, ?CarbonImmutable $today = null): array
    {
        $today ??= self::today();
        $items = [];
        $parsed = [];

        foreach ($messages as $index => $message) {
            try {
                $normalized = SmsText::normalize($message);
            } catch (InvalidSms $e) {
                $items[$index] = self::rejected($index, $e->reason);

                continue;
            }
            $parse = $this->parser->parse($normalized);
            if ($parse->class === SmsParse::OTP) {
                // Doğrulama kodu: içeriğinden hiçbir şey geri dönmez.
                $items[$index] = self::rejected($index, SmsParse::OTP);

                continue;
            }
            $parsed[$index] = [
                'parse' => $parse,
                'digest' => $this->keys->digest($userId, $normalized),
                'fingerprint' => $this->keys->fingerprint($userId, $parse->shape),
            ];
        }

        if ($parsed !== []) {
            $this->applyPatterns($userId, $parsed);
            $items += $this->annotate($userId, $parsed, $today);
        }
        ksort($items);

        return array_values($items);
    }

    /**
     * @param  array<int, array{parse: SmsParse, digest: string, fingerprint: string}>  $parsed
     * @return array<int, array<string, mixed>>
     */
    private function annotate(int $userId, array $parsed, CarbonImmutable $today): array
    {
        $recorded = array_flip(SmsReceipt::where('user_id', $userId)
            ->whereIn('digest', array_column($parsed, 'digest'))
            ->pluck('digest')->all());
        $accounts = Account::where('user_id', $userId)->whereNull('archived_at')
            ->get(['id', 'name', 'type', 'currency', 'card_last_four']);

        $items = [];
        $seen = [];
        foreach ($parsed as $index => $entry) {
            $parse = $entry['parse'];
            if (in_array($parse->class, SmsParse::IGNORED, true)) {
                $items[$index] = ['index' => $index, 'status' => 'ignored', 'reason' => $parse->class, 'class' => $parse->class];

                continue;
            }
            if (isset($recorded[$entry['digest']]) || isset($seen[$entry['digest']])) {
                $items[$index] = [
                    'index' => $index, 'status' => 'duplicate',
                    'reason' => isset($recorded[$entry['digest']]) ? 'recorded' : 'batch',
                    'class' => $parse->class,
                ];

                continue;
            }
            $seen[$entry['digest']] = true;

            [$date, $guessed] = self::resolveDate($parse->date, $today);
            [$account, $match] = self::matchAccount($accounts->all(), $parse->last4);

            $items[$index] = [
                'index' => $index,
                'class' => $parse->class,
                'account' => $account,
                'account_match' => $match,
                'date' => $date,
                'date_guessed' => $guessed,
                'parse' => $parse,
            ];
        }

        $this->fillLastUsedAccount($userId, $items, $accounts->all());
        $this->resolveMoney($items);
        $unmatched = $this->markDuplicatesAndReversals($userId, $items, $accounts->all());
        $this->categorize($userId, $items);
        $this->markRecurring($userId, $items, $unmatched);
        $this->fillProjects($items);

        return array_map(fn (array $item) => isset($item['parse']) ? $this->present($item) : $item, $items);
    }

    /** Kural proje vermediyse karşılanan düzenli ödemenin projesi (ADR 0067). @param  array<int, array<string, mixed>>  $items */
    private function fillProjects(array &$items): void
    {
        $paying = array_filter($items, fn ($i) => ($i['expected'] ?? null) !== null && ($i['project_id'] ?? null) === null);
        if ($paying === []) {
            return;
        }
        $rules = RecurringRule::with('project')->whereIn('id', array_map(fn (array $i) => $i['expected']['rule_id'], $paying))->get()->keyBy('id');
        foreach ($paying as $index => $item) {
            $items[$index]['project_id'] = Project::idFor($rules->get($item['expected']['rule_id'])?->project, (string) $item['date']);
        }
    }

    /** @param  array<int, array{parse: SmsParse, digest: string, fingerprint: string}>  $parsed */
    private function applyPatterns(int $userId, array $parsed): void
    {
        $patterns = SmsPattern::where('user_id', $userId)
            ->whereIn('fingerprint', array_unique(array_column($parsed, 'fingerprint')))
            ->get(['fingerprint', 'class', 'roles'])
            ->keyBy('fingerprint');
        foreach ($parsed as $entry) {
            $pattern = $patterns->get($entry['fingerprint']);
            // Kesin sınıflar (iptal, reddedilen, kart ödemesi…) kalıpla ezilmez.
            if ($pattern !== null && in_array($entry['parse']->class, SmsParse::RECORDABLE, true)) {
                $entry['parse']->applyPattern($pattern->class, (array) $pattern->roles);
            }
        }
    }

    /**
     * @param  list<Account>  $accounts
     * @return array{0: Account|null, 1: 'card'|'single'|'ambiguous'|null}
     */
    public static function matchAccount(array $accounts, ?string $last4): array
    {
        if ($last4 !== null) {
            $matches = array_values(array_filter($accounts, fn (Account $a) => $a->card_last_four === $last4));
            if (count($matches) === 1) {
                return [$matches[0], 'card'];
            }
            if (count($matches) > 1) {
                return [null, 'ambiguous'];
            }
        }
        if (count($accounts) === 1) {
            return [$accounts[0], 'single'];
        }

        return [null, null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<Account>  $accounts
     */
    private function fillLastUsedAccount(int $userId, array &$items, array $accounts): void
    {
        $needs = array_filter($items, fn ($i) => isset($i['parse']) && $i['account'] === null && $i['account_match'] === null);
        if ($needs === []) {
            return;
        }
        $lastId = Transaction::where('user_id', $userId)
            ->whereIn('account_id', array_map(fn (Account $a) => $a->id, $accounts))
            ->latest('id')->value('account_id');
        $last = null;
        foreach ($accounts as $account) {
            if ($account->id === $lastId) {
                $last = $account;
            }
        }
        if ($last === null) {
            return;
        }
        foreach (array_keys($needs) as $index) {
            $items[$index]['account'] = $last;
            $items[$index]['account_match'] = 'last_used';
        }
    }

    /** Tutar, para birimi ve işlem türü. @param  array<int, array<string, mixed>>  $items */
    private function resolveMoney(array &$items): void
    {
        foreach ($items as $index => $item) {
            if (! isset($item['parse'])) {
                continue;
            }
            /** @var SmsParse $parse */
            $parse = $item['parse'];
            $amount = $parse->amount();
            /** @var Account|null $account */
            $account = $item['account'];
            $items[$index]['amount'] = $amount;
            $items[$index]['currency_mismatch'] = $amount !== null && $account !== null && $amount['currency'] !== $account->currency;
            $items[$index]['money'] = $amount !== null && $account !== null && ! $items[$index]['currency_mismatch']
                ? Money::ofMinor($amount['minor'], Currency::from($account->currency))
                : null;
            $items[$index]['type'] = $parse->type();
        }
    }

    /**
     * Olası tekrar (±1 gün, aynı hesap/tür/tutar) ve iptal edilen harcama, tek sorguyla.
     * Tümüyle iptal edilmiş harcama aranmaz: yeniden yapılan alışveriş tekrar değildir.
     * Elle yazılmış iade, bankanın iade SMS'inin tekrarıdır (ADR 0071).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<Account>  $accounts
     * @return list<Transaction> Hiçbir SMS'le eşleşmeyen kayıtlar.
     */
    private function markDuplicatesAndReversals(int $userId, array &$items, array $accounts): array
    {
        $dates = [];
        foreach ($items as $item) {
            if (isset($item['parse']) && $item['amount'] !== null) {
                $dates[] = $item['date'];
            }
        }
        $existing = [];
        if ($dates !== [] && $accounts !== []) {
            $from = CarbonImmutable::parse(min($dates))->subDays(self::REVERSAL_DAYS)->toDateString();
            $to = CarbonImmutable::parse(max($dates))->addDays(RecurringMatcher::DAYS)->toDateString();
            $existing = Transaction::where('user_id', $userId)
                ->whereIn('account_id', array_map(fn (Account $a) => $a->id, $accounts))
                ->whereBetween('date', [$from, $to])
                ->where(fn ($q) => $q->where('amount_minor', '<', 0)->orWhere(fn ($w) => Transaction::standing($w->getQuery())))
                ->orderByDesc('date')->orderByDesc('id')
                ->select(['id', 'account_id', 'type', 'amount_minor', 'currency', 'date', 'description', 'installment_plan_id', 'loan_id', 'term_deposit_id', 'zakat_payment_id', 'source'])
                ->withReversed()->get()
                ->all();
        }
        $currencies = [];
        foreach ($accounts as $account) {
            $currencies[$account->id] = $account->currency;
        }

        $used = [];
        $unmatched = [];
        foreach ($items as $index => $item) {
            if (! isset($item['parse'])) {
                continue;
            }
            /** @var SmsParse $parse */
            $parse = $item['parse'];
            $items[$index]['possible_duplicate'] = false;
            $items[$index]['recurring'] = $items[$index]['expected'] = null;
            $items[$index]['reversal_of'] = null;
            if ($item['amount'] === null) {
                continue;
            }

            if ($parse->class === SmsParse::REVERSAL) {
                $items[$index]['reversal_plan_id'] = null;
                $match = self::findReversal($existing, $item['account']?->id, $currencies, $item['amount'], $item['date'], $used);
                if ($match !== null) {
                    $used[$match->id] = true;
                    $items[$index]['reversal_of'] = $match;
                } else {
                    $unmatched[] = $index;
                }

                continue;
            }

            $account = $item['account'];
            $type = $item['type'];
            if ($account === null || $type === null || $item['currency_mismatch']) {
                continue;
            }
            foreach ($existing as $transaction) {
                if (! isset($used[$transaction->id]) && self::sameRecord($transaction, $account->id, $type, $item['amount']['minor'], $item['date'])) {
                    $used[$transaction->id] = true;
                    $items[$index]['possible_duplicate'] = true;
                    break;
                }
            }
        }

        $this->markInstallmentReversals($userId, $items, $unmatched, $currencies);

        return array_values(array_filter($existing, fn (Transaction $t) => ! isset($used[$t->id])));
    }

    /** Aynı hesap, tür ve tutarda, en çok bir gün arayla kayıt mı? Ters kayıt para girişidir. */
    public static function sameRecord(Transaction $transaction, int $accountId, string $type, int $minor, string $day): bool
    {
        return $transaction->account_id === $accountId
            && ($transaction->amount->isNegative() ? 'income' : $transaction->type) === $type
            && abs($transaction->amount->minor) === $minor
            && abs(CarbonImmutable::parse($transaction->date)->diffInDays(CarbonImmutable::parse($day))) <= 1;
    }

    /**
     * Düzenli kuralın yazdığı kayıtla ya da henüz yazmadığı ödemeyle eşleşen SMS. Taksitli alışveriş kural kaydı olamaz.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<Transaction>  $transactions
     */
    private function markRecurring(int $userId, array &$items, array $transactions): void
    {
        $written = array_filter($transactions, fn (Transaction $t) => $t->source === Transaction::SOURCE_RECURRING);
        $lines = [];
        foreach ($items as $index => $item) {
            if (isset($item['parse']) && $item['parse']->class !== SmsParse::REVERSAL && $item['parse']->installments === null
                && $item['money'] !== null && $item['type'] !== null && ! $item['possible_duplicate']) {
                $lines[$index] = [
                    'account_id' => $item['account']->id, 'type' => $item['type'], 'date' => $item['date'], 'minor' => $item['money']->minor,
                    'texts' => [$item['description'], $item['original_description']],
                ];
            }
        }
        $records = array_map(fn (Transaction $t) => [
            'account_id' => $t->account_id, 'type' => $t->type, 'date' => CarbonImmutable::parse($t->date)->toDateString(),
            'minor' => $t->amount->minor, 'text' => $t->description,
        ], $written);
        foreach (RecurringMatcher::match($lines, $records) as $index => $match) {
            $items[$index]['possible_duplicate'] = true;
            if (! $match['same_amount']) {
                $items[$index]['recurring'] = self::reference($written[$match['record']]);
            }
            unset($lines[$index]);
        }
        foreach (ExpectedPayments::match($userId, $lines) as $index => $match) {
            $items[$index]['expected'] = $match['payment'];
            if (in_array($items[$index]['category_source'], ['fallback', null], true)) {
                $items[$index]['category_id'] = $match['category_id'];
                $items[$index]['category_source'] = 'history';
            }
        }
    }

    /** @return array{transaction_id: int, date: string, description: string|null, amount: string} */
    private static function reference(Transaction $transaction): array
    {
        return [
            'transaction_id' => $transaction->id,
            'date' => CarbonImmutable::parse($transaction->date)->toDateString(),
            'description' => $transaction->description,
            'amount' => $transaction->amount->toDecimal(),
        ];
    }

    /**
     * Eşleşmeyen iptal taksitli alışverişin olabilir: taksitler tek tek
     * silinemez (planın parçası), ama kullanıcı hangi planın iptal edildiğini
     * görmeli. Aynı hesapta (ya da aynı birimde), toplamı iptal tutarına eşit,
     * iptalden en çok REVERSAL_DAYS önce başlamış etkin plan aranır; tek sorgu.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<int>  $indexes  Eşleşmeyen iptal kalemleri.
     * @param  array<int, string>  $currencies  Hesap → para birimi.
     */
    private function markInstallmentReversals(int $userId, array &$items, array $indexes, array $currencies): void
    {
        if ($indexes === [] || $currencies === []) {
            return;
        }
        $dates = array_map(fn (int $i) => (string) $items[$i]['date'], $indexes);
        $plans = InstallmentPlan::where('user_id', $userId)
            ->whereIn('account_id', array_keys($currencies))
            ->where('status', InstallmentPlan::ACTIVE)
            ->whereBetween('purchase_date', [
                CarbonImmutable::parse(min($dates))->subDays(self::REVERSAL_DAYS)->toDateString(),
                max($dates),
            ])
            ->orderByDesc('purchase_date')->orderByDesc('id')
            ->get(['id', 'account_id', 'total_minor', 'currency', 'purchase_date'])
            ->all();

        $used = [];
        foreach ($indexes as $index) {
            $item = $items[$index];
            $until = CarbonImmutable::parse((string) $item['date']);
            $since = $until->subDays(self::REVERSAL_DAYS);
            foreach ($plans as $plan) {
                $sameAccount = $item['account'] !== null
                    ? $plan->account_id === $item['account']->id
                    : ($currencies[$plan->account_id] ?? null) === $item['amount']['currency'];
                if (isset($used[$plan->id]) || ! $sameAccount || $plan->currency !== $item['amount']['currency']
                    || $plan->total->minor !== $item['amount']['minor'] || ! $plan->purchase_date->betweenIncluded($since, $until)) {
                    continue;
                }
                $used[$plan->id] = true;
                $items[$index]['reversal_plan_id'] = (int) $plan->id;
                break;
            }
        }
    }

    /**
     * İptal edilen harcama: aynı hesap (ya da hesap bilinmiyorsa aynı para
     * birimindeki herhangi bir hesap), gider, aynı tutar, iptalden en çok 7 gün
     * önce; taksit planından yazılmamış. En yenisi seçilir.
     *
     * @param  list<Transaction>  $existing  Tarihe göre yeniden eskiye.
     * @param  array<int, string>  $currencies  Hesap → para birimi.
     * @param  array{minor: int, currency: string}  $amount
     * @param  array<int, true>  $used
     */
    public static function findReversal(array $existing, ?int $accountId, array $currencies, array $amount, string $date, array $used = []): ?Transaction
    {
        $until = CarbonImmutable::parse($date);
        $since = $until->subDays(self::REVERSAL_DAYS);
        foreach ($existing as $transaction) {
            if (isset($used[$transaction->id]) || $transaction->type !== 'expense' || $transaction->managedBy() !== null
                || ($transaction->getAttributes()['reversals_sum_amount_minor'] ?? null) !== null) {
                continue;
            }
            $sameAccount = $accountId !== null
                ? $transaction->account_id === $accountId
                : ($currencies[$transaction->account_id] ?? null) === $amount['currency'];
            if (! $sameAccount || $transaction->amount->minor !== $amount['minor'] || $transaction->currency !== $amount['currency']) {
                continue;
            }
            $on = CarbonImmutable::parse($transaction->date);
            if ($on->betweenIncluded($since, $until)) {
                return $transaction;
            }
        }

        return null;
    }

    /** Kural → geçmiş → "Diğer". @param  array<int, array<string, mixed>>  $items */
    private function categorize(int $userId, array &$items): void
    {
        $recordable = array_filter($items, fn ($i) => isset($i['parse']) && $i['parse']->class !== SmsParse::REVERSAL);
        if ($recordable === []) {
            return;
        }
        $rules = $this->rules->forUser($userId);
        $history = $this->suggester->history($userId);
        $fallback = $this->fallbackCategory($userId);

        foreach (array_keys($recordable) as $index) {
            $item = $items[$index];
            /** @var SmsParse $parse */
            $parse = $item['parse'];
            $merchant = $parse->merchant();
            $items[$index] += ['category_id' => null, 'category_source' => null, 'project_id' => null, 'rule_id' => null, 'description' => $merchant, 'original_description' => null];

            $rule = $merchant === null ? null : $rules->match($merchant, $item['type'], $item['account']?->id, $item['money']);
            if ($rule !== null) {
                $items[$index]['category_id'] = $rule->category_id;
                $items[$index]['category_source'] = 'rule';
                $items[$index]['rule_id'] = (int) $rule->id;
                $items[$index]['project_id'] = Project::idFor($rule->project, (string) $item['date']);
                if ($rule->rename_to !== null) {
                    $items[$index]['description'] = $rule->rename_to;
                    $items[$index]['original_description'] = $merchant;
                }

                continue;
            }
            $match = $merchant === null ? null : $history->match($merchant, $item['type']);
            if ($match !== null && $match['match'] !== 'prefix') {
                $items[$index]['category_id'] = $match['category_id'];
                $items[$index]['category_source'] = 'history';
            } elseif ($fallback !== null) {
                $items[$index]['category_id'] = $fallback;
                $items[$index]['category_source'] = 'fallback';
            }
        }
    }

    /** Kullanıcının "Diğer" kategorisi; yoksa varsayılanlardan biri. */
    private function fallbackCategory(int $userId): ?int
    {
        $own = null;
        $default = null;
        Category::where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))
            ->get(['id', 'name', 'user_id'])
            ->each(function (Category $category) use (&$own, &$default, $userId) {
                if (! in_array(CategorySuggester::normalize($category->name), self::FALLBACK_CATEGORIES, true)) {
                    return;
                }
                if ($category->user_id === $userId) {
                    $own ??= $category->id;
                } else {
                    $default ??= $category->id;
                }
            });

        return $own ?? $default;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function present(array $item): array
    {
        /** @var SmsParse $parse */
        $parse = $item['parse'];
        /** @var Account|null $account */
        $account = $item['account'];
        $amount = $item['amount'];

        $base = [
            'index' => $item['index'],
            'class' => $parse->class,
            'amounts' => array_map(fn (array $a, int $k) => [
                'index' => $k,
                'amount' => self::decimal($a['minor']),
                'currency' => $a['currency'],
                'excluded' => $a['excluded'],
            ], $parse->amounts, array_keys($parse->amounts)),
            'amount_index' => $parse->amountIndex,
            'amount' => $amount === null ? null : self::decimal($amount['minor']),
            'currency' => $amount['currency'] ?? null,
            'account_id' => $account?->id,
            'account_match' => $item['account_match'],
            'card_last_four' => $parse->last4,
            'date' => $item['date'],
            'date_guessed' => $item['date_guessed'],
            'confidence' => [
                'class' => round($parse->classConfidence, 2),
                'amount' => round($parse->amountConfidence, 2),
                'merchant' => round($parse->merchantConfidence, 2),
            ],
            'from_pattern' => $parse->fromPattern,
        ];

        if ($parse->class === SmsParse::REVERSAL) {
            /** @var Transaction|null $of */
            $of = $item['reversal_of'];
            if ($of === null && ($item['reversal_plan_id'] ?? null) !== null) {
                // Taksitli alışveriş: plan, taksit planları sayfasından iptal edilir.
                return [...$base, 'status' => 'ignored', 'reason' => 'reversal_installment', 'action' => null, 'installment_plan_id' => $item['reversal_plan_id']];
            }
            if ($of === null) {
                return [...$base, 'status' => 'ignored', 'reason' => 'reversal_unmatched', 'action' => null];
            }

            return [
                ...$base,
                'status' => 'ready',
                'reason' => null,
                'action' => 'reverse',
                'account_id' => $of->account_id,
                'reversal_of' => self::reference($of),
            ];
        }

        $missing = [];
        if ($account === null) {
            $missing[] = 'account';
        }
        if ($item['category_id'] === null) {
            $missing[] = 'category';
        }
        if ($item['type'] === null) {
            $missing[] = 'type';
        }
        if ($amount === null) {
            $missing[] = 'amount';
        } elseif ($item['currency_mismatch']) {
            $missing[] = 'currency';
        }

        $installment = $parse->installments !== null && $account !== null && $account->isCreditCard();

        return [
            ...$base,
            'status' => $missing === [] ? 'ready' : 'needs_input',
            'reason' => null,
            'action' => $installment ? 'installment' : 'record',
            'missing' => $missing,
            'type' => $item['type'],
            'category_id' => $item['category_id'],
            'category_source' => $item['category_source'],
            'project_id' => $item['project_id'] ?? null,
            'rule_id' => $item['rule_id'],
            'description' => $item['description'],
            'original_description' => $item['original_description'],
            'merchants' => array_map(fn (array $g, int $k) => ['index' => $k, 'text' => $g['text']], $parse->groups, array_keys($parse->groups)),
            'merchant_group' => $parse->merchantIndex,
            'installment_count' => $parse->installments,
            'possible_duplicate' => $item['possible_duplicate'],
            'recurring' => $item['recurring'],
            'expected' => $item['expected'],
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int|null}|null  $date
     * @return array{0: string, 1: bool} [Y-m-d, tahmin mi]
     */
    public static function resolveDate(?array $date, CarbonImmutable $today): array
    {
        $latest = $today->addDays(self::FUTURE_DAYS);
        if ($date === null) {
            return [$today->toDateString(), true];
        }
        [$day, $month, $year] = $date;
        if ($year === null) {
            foreach ([$today->year, $today->year - 1] as $candidate) {
                if (checkdate($month, $day, $candidate)) {
                    $on = CarbonImmutable::create($candidate, $month, $day, 0, 0, 0, $today->timezone);
                    if ($on !== null && $on->lessThanOrEqualTo($latest)) {
                        return [$on->toDateString(), false];
                    }
                }
            }

            return [$today->toDateString(), true];
        }
        $on = CarbonImmutable::create($year, $month, $day, 0, 0, 0, $today->timezone);
        if ($on === null || $on->greaterThan($latest)) {
            return [$today->toDateString(), true];
        }

        return [$on->toDateString(), false];
    }

    public static function today(): CarbonImmutable
    {
        return BusinessDate::today();
    }

    /** @return array<string, mixed> */
    private static function rejected(int $index, string $reason): array
    {
        return ['index' => $index, 'status' => 'rejected', 'reason' => $reason, 'class' => $reason === SmsParse::OTP ? SmsParse::OTP : null];
    }

    private static function decimal(int $minor): string
    {
        return Money::ofMinor($minor, Currency::TRY)->toDecimal();
    }
}
