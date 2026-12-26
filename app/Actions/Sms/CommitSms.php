<?php

namespace App\Actions\Sms;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Actions\Recurring\SettleOccurrence;
use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Project;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Sms\InvalidSms;
use App\Services\Sms\SmsKeys;
use App\Services\Sms\SmsParse;
use App\Services\Sms\SmsParser;
use App\Services\Sms\SmsPreview;
use App\Services\Sms\SmsText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Onaylanan SMS'leri yazar (ADR 0021). Hepsi tek veritabanı işlemindedir:
 * bir kalem hata verirse hiçbiri yazılmaz.
 *
 * İstemciye körü körüne güvenilmez: her SMS sunucuda yeniden çözümlenir.
 * Doğrulama kodu ve işlem olmayan SMS reddedilir; tutar ya SMS'teki bir
 * tutarın sırasıdır (para birimi hesapla aynı olmalı) ya da kullanıcının
 * hesabın biriminde girdiği tutardır. Her kalem için:
 *
 * - record: işlem (kaynak: sms); beklenen bir ödemeyi karşılıyorsa o tekrar kapanır (ADR 0054).
 * - installment: kredi kartında taksit planı (ADR 0018).
 * - reverse: provizyon iptali; eşleşen harcama silinmez, ters kaydı yazılır (ADR 0071).
 * - correct: düzenli kuralın yazdığı kaydın tutarı SMS'tekiyle düzeltilir (ADR 0053).
 *
 * Önizlemeden sonra aynı hesaba aynı kayıt eklendiyse (ekstre, elle giriş) hiçbir
 * şey yazılmaz; kullanıcı yeni önizlemede yeniden karar verir.
 *
 * Aynı işlemde SMS'in izi yazılır (aynı SMS ikinci kez kaydedilemez) ve
 * kalıp öğrenilir. İşlem geri alınırsa ikisi de yazılmaz.
 */
class CommitSms
{
    public function __construct(
        private SmsParser $parser,
        private SmsKeys $keys,
        private CreateTransaction $create,
        private ReverseTransaction $reverse,
        private SaveInstallmentPlan $plans,
        private UpdateTransaction $update,
        private SettleOccurrence $settle,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $items  CommitSmsRequest'in doğruladığı kalemler.
     * @param  int|null  $asOf  Önizlemedeki son işlem (SmsPreview::asOf). Verilirse sonradan eklenmiş aynı kayıt aranır.
     * @return array{recorded: int, installments: int, reversed: int, corrected: int}
     */
    public function handle(int $userId, array $items, ?CarbonImmutable $today = null, ?int $asOf = null): array
    {
        $today ??= SmsPreview::today();
        $prepared = $this->prepare($userId, $items);

        try {
            return DB::transaction(function () use ($userId, $prepared, $today, $asOf) {
                // Önce hesaplar, sonra kullanıcı: içe aktarmayla aynı sıra. Hesap kilitliyken süren
                // içe aktarma biter ve yazdıkları aşağıdaki denetimde görülür.
                Account::where('user_id', $userId)->whereIn('id', array_map(fn (array $p) => (int) $p['item']['account_id'], $prepared))
                    ->orderBy('id')->lockForUpdate()->get(['id']);
                // Kalıp sınırı ve eşzamanlı iki kayıt için kullanıcı satırı kilitlenir.
                User::whereKey($userId)->lockForUpdate()->first();

                $accounts = Account::where('user_id', $userId)->whereNull('archived_at')->get()->keyBy('id');
                $recorded = SmsReceipt::where('user_id', $userId)
                    ->whereIn('digest', array_column($prepared, 'digest'))
                    ->pluck('digest')->flip();
                $patterns = SmsPattern::where('user_id', $userId)
                    ->whereIn('fingerprint', array_unique(array_column($prepared, 'fingerprint')))
                    ->get()->keyBy('fingerprint');
                // Önizlemede kullanılan kalıplar: aynı listede öğrenilen kalıp,
                // kullanıcının gördüğü okumayı sonradan değiştirmesin.
                $known = $patterns->map(fn (SmsPattern $p) => ['class' => $p->class, 'roles' => (array) $p->roles])->all();
                $fingerprints = array_values(array_unique(array_column($prepared, 'fingerprint')));

                $result = ['recorded' => 0, 'installments' => 0, 'reversed' => 0, 'corrected' => 0];
                $receipts = [];
                $now = now();
                $lines = [];
                foreach ($prepared as $k => $entry) {
                    $item = $entry['item'];
                    $parse = $entry['parse'];
                    if ($recorded->has($entry['digest'])) {
                        $this->fail($k, 'message', __('errors.sms.duplicate'));
                    }
                    $account = $accounts->get((int) $item['account_id']);
                    if ($account === null) {
                        $this->fail($k, 'account_id', __('Hesap bulunamadı.'));
                    }

                    $seen = $known[$entry['fingerprint']] ?? null;
                    if ($seen !== null && in_array($parse->class, SmsParse::RECORDABLE, true)) {
                        $parse->applyPattern($seen['class'], $seen['roles']);
                    }
                    if ($item['action'] === 'record') {
                        $lines[$k] = [$account->id, $this->type($k, $parse, $item), $this->money($k, $account, $parse, $item)->minor, (string) $item['date']];
                    }
                }
                if ($asOf !== null) {
                    $this->ensureNoneAddedSince($userId, $asOf, $lines);
                }

                foreach ($prepared as $k => $entry) {
                    $item = $entry['item'];
                    $parse = $entry['parse'];
                    /** @var Account $account İlk döngüde bulundu. */
                    $account = $accounts->get((int) $item['account_id']);

                    $receipt = ['user_id' => $userId, 'digest' => $entry['digest'], 'transaction_id' => null, 'installment_plan_id' => null, 'created_at' => $now];
                    switch ($item['action']) {
                        case 'reverse':
                            $receipt['transaction_id'] = $this->reverse($k, $userId, $account, $parse, $item)->id;
                            $result['reversed']++;
                            break;
                        case 'installment':
                            $receipt['installment_plan_id'] = $this->installment($k, $userId, $account, $parse, $item, $today)->id;
                            $result['installments']++;
                            break;
                        case 'correct':
                            $receipt['transaction_id'] = $this->correct($k, $userId, $account, $parse, $item)->id;
                            $result['corrected']++;
                            break;
                        default:
                            $receipt['transaction_id'] = $this->record($k, $userId, $account, $parse, $item)->id;
                            $result['recorded']++;
                    }
                    $receipts[] = $receipt;

                    if ($item['action'] !== 'reverse') {
                        // Aynı biçimde birden çok SMS: ilki kalıbı açar, sonrakiler günceller.
                        $patterns->put($entry['fingerprint'], $this->learn($entry['fingerprint'], $parse, $item, $patterns->get($entry['fingerprint']), $userId, $now));
                    }
                }

                // İzler tek sorguda; benzersizlik dizini eşzamanlı ikinci kaydı yine durdurur.
                // Harcamanın izi iptalden sonra da durur; iptal SMS'inin izi ters kayda bağlıdır.
                SmsReceipt::insert($receipts);
                $this->makeRoom($userId, $patterns->filter(fn (SmsPattern $p) => ! $p->exists)->count(), $fingerprints);
                $patterns->each(fn (SmsPattern $p) => $p->isDirty() ? $p->save() : null);

                return $result;
            }, attempts: 3); // Ekstre içe aktarma hesabı önce kilitler: kilitlenme yeniden denenir.
        } catch (UniqueConstraintViolationException) {
            // Aynı SMS'i aynı anda kaydeden iki istek: ikincisi tekrar sayılır.
            throw ValidationException::withMessages(['items' => __('errors.sms.duplicate')]);
        }
    }

    /**
     * Önizlemenin göremediği aynı kayıt: önizlemedeki "olası tekrar" ile aynı ölçü
     * (hesap, tür, tutar, ±1 gün), yalnızca sonradan eklenenlerde. Hepsi birden bildirilir.
     *
     * @param  array<int, array{0: int, 1: string, 2: int, 3: string}>  $lines  Kalem => [hesap, tür, tutar, gün].
     */
    private function ensureNoneAddedSince(int $userId, int $asOf, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $added = Transaction::where('user_id', $userId)->where('id', '>', $asOf)
            // $asOf istemciden gelir, küçük olabilir: yalnızca kalemlerin günü ve tutarı okunur, bütün geçmiş değil.
            ->where(function ($q) use ($lines) {
                foreach ($lines as [$accountId, , $minor, $day]) {
                    $date = CarbonImmutable::parse($day);
                    $q->orWhere(fn ($w) => $w->where('account_id', $accountId)->whereIn('amount_minor', [$minor, -$minor])
                        ->whereBetween('date', [$date->subDay()->toDateString(), $date->addDay()->toDateString()]));
                }
            })
            ->where(fn ($q) => $q->where('amount_minor', '<', 0)->orWhere(fn ($w) => Transaction::standing($w->getQuery())))
            ->get(['id', 'account_id', 'type', 'amount_minor', 'currency', 'date']);
        $errors = [];
        foreach ($lines as $k => [$accountId, $type, $minor, $day]) {
            if ($added->contains(fn (Transaction $t) => SmsPreview::sameRecord($t, $accountId, $type, $minor, $day))) {
                $errors["items.$k.as_of"] = __('errors.sms.stale');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Her SMS yeniden çözümlenir; doğrulama kodu ve işlem olmayan SMS reddedilir.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{item: array<string, mixed>, parse: SmsParse, digest: string, fingerprint: string}>
     */
    private function prepare(int $userId, array $items): array
    {
        $prepared = [];
        $seen = [];
        foreach ($items as $k => $item) {
            try {
                $normalized = SmsText::normalize((string) $item['message']);
            } catch (InvalidSms) {
                $this->fail($k, 'message', __('SMS okunamadı.'));
            }
            $parse = $this->parser->parse($normalized);
            if ($parse->class === SmsParse::OTP) {
                $this->fail($k, 'message', __('Doğrulama kodu içeren SMS kaydedilmez.'));
            }
            if (in_array($parse->class, SmsParse::IGNORED, true)) {
                $this->fail($k, 'message', __('Bu SMS bir işlem bildirmiyor.'));
            }
            $isReversal = $parse->class === SmsParse::REVERSAL;
            if ($isReversal !== ($item['action'] === 'reverse')) {
                $this->fail($k, 'action', $isReversal ? __('İptal SMS\'i yalnızca harcamayı geri almak için kullanılabilir.') : __('Bu SMS bir iptal bildirmiyor.'));
            }

            $digest = $this->keys->digest($userId, $normalized);
            if (isset($seen[$digest])) {
                $this->fail($k, 'message', __('Aynı SMS listede iki kez var.'));
            }
            $seen[$digest] = true;

            $prepared[$k] = [
                'item' => $item,
                'parse' => $parse,
                'digest' => $digest,
                'fingerprint' => $this->keys->fingerprint($userId, $parse->shape),
            ];
        }

        return $prepared;
    }

    /** @param  array<string, mixed>  $item */
    private function record(int $k, int $userId, Account $account, SmsParse $parse, array $item): Transaction
    {
        $ruleId = isset($item['recurring_rule_id']) ? (int) $item['recurring_rule_id'] : null;
        $dueOn = $ruleId === null ? null : (string) $item['recurring_occurrence_on'];
        $projectId = $item['project_id'] ?? null;
        $type = $this->type($k, $parse, $item);
        if ($ruleId !== null) {
            try {
                $rule = $this->settle->claim($userId, $ruleId, (string) $dueOn);
            } catch (DomainConflict $e) {
                $this->fail($k, 'recurring_rule_id', $e->getMessage());
            }
            if ($rule->account_id !== $account->id || $rule->type !== $type) {
                $this->fail($k, 'recurring_rule_id', __('errors.sms.otherAccount'));
            }
            if (! array_key_exists('project_id', $item)) {
                $projectId = Project::idFor($rule->project, (string) $item['date']);
            }
        }

        $transaction = $this->create->handle($userId, [
            'account_id' => $account->id,
            'category_id' => (int) $item['category_id'],
            'type' => $type,
            'amount' => $this->money($k, $account, $parse, $item)->toDecimal(),
            'date' => (string) $item['date'],
            'description' => $this->description($parse, $item),
            'source' => Transaction::SOURCE_SMS,
            'recurring_rule_id' => $ruleId,
            'recurring_occurrence_on' => $dueOn,
            'project_id' => $projectId,
        ]);
        if ($ruleId !== null) {
            $this->settle->learn([$ruleId]);
        }

        return $transaction;
    }

    /** @param  array<string, mixed>  $item */
    private function installment(int $k, int $userId, Account $account, SmsParse $parse, array $item, CarbonImmutable $today): InstallmentPlan
    {
        if (! $account->isCreditCard()) {
            $this->fail($k, 'account_id', __('Taksit yalnızca kredi kartına eklenebilir.'));
        }
        if ($this->type($k, $parse, $item) !== 'expense') {
            $this->fail($k, 'type', __('Taksit yalnızca harcama olabilir.'));
        }
        $count = isset($item['installment_count']) ? (int) $item['installment_count'] : $parse->installments;
        if ($count === null || $count < 2 || $count > 36) {
            $this->fail($k, 'installment_count', __('Taksit sayısı 2 ile 36 arasında olmalı.'));
        }

        return $this->plans->create($userId, [
            'account_id' => $account->id,
            'category_id' => (int) $item['category_id'],
            'amount' => $this->money($k, $account, $parse, $item)->toDecimal(),
            'installment_count' => $count,
            'purchase_date' => (string) $item['date'],
            'description' => $this->description($parse, $item),
        ], $today);
    }

    /** @param  array<string, mixed>  $item */
    private function correct(int $k, int $userId, Account $account, SmsParse $parse, array $item): Transaction
    {
        $transaction = Transaction::whereKey((int) $item['transaction_id'])->where('user_id', $userId)->where('account_id', $account->id)
            ->where('source', Transaction::SOURCE_RECURRING)->where('type', $this->type($k, $parse, $item))->first();
        if ($transaction === null) {
            $this->fail($k, 'transaction_id', __('errors.sms.noRecurring'));
        }

        return $this->update->handle($transaction, ['amount' => $this->money($k, $account, $parse, $item)->toDecimal()]);
    }

    /** @param  array<string, mixed>  $item */
    private function reverse(int $k, int $userId, Account $account, SmsParse $parse, array $item): Transaction
    {
        $amount = $this->money($k, $account, $parse, $item);
        $date = CarbonImmutable::parse((string) $item['date']);
        // Önizlemede gösterilen harcama verildiyse o geri alınır (arada aynı tutarda
        // yeni bir harcama girilmiş olsa da); yine aynı kurallardan geçer:
        // kullanıcının, aynı hesabın, aynı tutarlı, taksitsiz, süre içindeki gideri.
        // Daha önce iptal ya da kısmen iade edilmiş harcama aday değildir; kesin denetim kilit altında ReverseTransaction'dadır.
        $candidates = Transaction::where('user_id', $userId)
            ->where('account_id', $account->id)
            ->when(isset($item['reversal_of']), fn ($q) => $q->whereKey((int) $item['reversal_of']))
            ->whereBetween('date', [$date->subDays(SmsPreview::REVERSAL_DAYS)->toDateString(), $date->toDateString()])
            ->where('amount_minor', '>', 0)->whereDoesntHave('reversals')
            ->orderByDesc('date')->orderByDesc('id')
            ->lockForUpdate()
            ->get()->all();
        $match = SmsPreview::findReversal($candidates, $account->id, [], ['minor' => $amount->minor, 'currency' => $account->currency], $date->toDateString());
        if ($match === null) {
            $this->fail($k, 'message', __('İptal edilen harcama bulunamadı.'));
        }
        try {
            return $this->reverse->handle($match, $amount, $date, ReversalReason::BankCancellation);
        } catch (DomainConflict $e) {
            $this->fail($k, 'message', $e->getMessage());
        }
    }

    /**
     * Kalıbı öğrenir: hangi işyeri grubu, hangi tutar ve sınıf. Yalnızca
     * bellekte günceller; kayıtların sonunda her kalıp bir kez yazılır.
     *
     * @param  array<string, mixed>  $item
     */
    private function learn(string $fingerprint, SmsParse $parse, array $item, ?SmsPattern $pattern, int $userId, CarbonInterface $now): SmsPattern
    {
        $type = $this->type(0, $parse, $item);
        $class = in_array($parse->class, SmsParse::LEARNABLE, true) && $parse->type() === $type
            ? $parse->class
            : ($type === 'expense' ? SmsParse::OUTGOING : SmsParse::INCOMING);
        $merchant = isset($item['merchant_group']) ? (int) $item['merchant_group'] : $parse->merchantIndex;
        $amount = isset($item['amount']) ? null : (isset($item['amount_index']) ? (int) $item['amount_index'] : $parse->amountIndex);

        if ($pattern === null) {
            $pattern = new SmsPattern;
            $pattern->forceFill(['user_id' => $userId, 'fingerprint' => $fingerprint, 'uses' => 0]);
        }
        $pattern->fill([
            'class' => $class,
            'roles' => [
                'merchant' => $merchant !== null && isset($parse->groups[$merchant]) ? $merchant : null,
                'amount' => $amount !== null && isset($parse->amounts[$amount]) ? $amount : null,
            ],
        ]);
        $pattern->forceFill(['uses' => $pattern->uses + 1, 'last_used_at' => $now]);

        return $pattern;
    }

    /**
     * Kullanıcı başına en fazla 50 kalıp: yeni kalıplara yer açmak için en
     * uzun süredir kullanılmayanlar silinir. Bu listede kullanılanlar silinmez;
     * bir listede en fazla 50 SMS olduğundan silinecek kadar kalıp hep vardır.
     *
     * @param  list<string>  $batch
     */
    private function makeRoom(int $userId, int $new, array $batch): void
    {
        if ($new === 0) {
            return;
        }
        $overflow = SmsPattern::where('user_id', $userId)->count() + $new - SmsPattern::MAX_PER_USER;
        if ($overflow > 0) {
            SmsPattern::where('user_id', $userId)
                ->whereNotIn('fingerprint', $batch)
                ->orderByRaw('last_used_at IS NULL DESC')
                ->orderBy('last_used_at')->orderBy('id')
                ->limit($overflow)
                ->delete();
        }
    }

    /** @param  array<string, mixed>  $item */
    private function type(int $k, SmsParse $parse, array $item): string
    {
        $type = $item['type'] ?? $parse->type();
        if ($type !== 'income' && $type !== 'expense') {
            $this->fail($k, 'type', __('İşlem türünü seçin.'));
        }

        return $type;
    }

    /**
     * Elle girilen tutar (hesabın biriminde) ya da SMS'teki bir tutar.
     *
     * @param  array<string, mixed>  $item
     */
    private function money(int $k, Account $account, SmsParse $parse, array $item): Money
    {
        $currency = Currency::from($account->currency);
        if (isset($item['amount'])) {
            return Money::of((string) $item['amount'], $currency);
        }
        $index = isset($item['amount_index']) ? (int) $item['amount_index'] : $parse->amountIndex;
        $amount = $index === null ? null : ($parse->amounts[$index] ?? null);
        if ($amount === null || $amount['minor'] <= 0) {
            $this->fail($k, 'amount', __('Tutarı girin.'));
        }
        if ($amount['currency'] !== $account->currency) {
            $this->fail($k, 'amount', __('SMS\'teki tutar :from; hesabın biriminde (:to) tutar girin.', ['from' => $amount['currency'], 'to' => $account->currency]));
        }

        return Money::ofMinor($amount['minor'], $currency);
    }

    /** @param  array<string, mixed>  $item */
    private function description(SmsParse $parse, array $item): ?string
    {
        if (array_key_exists('description', $item)) {
            return $item['description'] === null ? null : mb_substr((string) $item['description'], 0, 255);
        }
        $group = isset($item['merchant_group']) ? ($parse->groups[(int) $item['merchant_group']]['text'] ?? null) : $parse->merchant();

        return $group === null ? null : mb_substr($group, 0, 255);
    }

    private function fail(int $k, string $field, string $message): never
    {
        throw ValidationException::withMessages(["items.$k.$field" => $message]);
    }
}
