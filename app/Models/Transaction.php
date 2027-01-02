<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyMismatch;
use App\Domain\Money\Money;
use App\Exceptions\DepositManaged;
use App\Exceptions\DomainConflict;
use App\Exceptions\InstallmentManaged;
use App\Exceptions\LoanManaged;
use App\Exceptions\ZakatManaged;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;

/**
 * Gelir ya da gider. Para birimi her zaman bağlı olduğu hesabınkidir;
 * istekten alınmaz. Hesaplar arası para hareketi Transfer'dir, işlem değil.
 * Tutar artıdır; yalnızca ters kayıt (iade ya da banka iptali) eksi tutarlı giderdir (ADR 0071).
 *
 * @property Money $amount
 * @property string $currency ISO 4217 kodu; hesabın para birimi.
 * @property string|null $expense_class Yalnızca bu işlem için kategorinin gider sınıfını ezer (ADR 0058).
 * @property int|null $project_id Ait olduğu proje (ADR 0066).
 * @property int|null $reverses_transaction_id Ters kayıtsa geri aldığı işlem; yalnızca ReverseTransaction yazar.
 * @property string $source Kaydın kaynağı (SOURCES); istekten alınmaz, kodda verilir.
 */
class Transaction extends Model
{
    use HasFactory;

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_IMPORT = 'import';

    public const SOURCE_SMS = 'sms';

    public const SOURCE_RECURRING = 'recurring';

    public const SOURCE_INSTALLMENT = 'installment';

    public const SOURCE_LOAN = 'loan';

    public const SOURCE_DEPOSIT = 'deposit';

    public const SOURCE_ZAKAT = 'zakat';

    public const SOURCES = [self::SOURCE_MANUAL, self::SOURCE_IMPORT, self::SOURCE_SMS, self::SOURCE_RECURRING, self::SOURCE_INSTALLMENT, self::SOURCE_LOAN, self::SOURCE_DEPOSIT, self::SOURCE_ZAKAT];

    /**
     * Geri alınan tutar bu dizinden okunur. Dizin zorlanmazsa MySQL, hiç iade yokken (bütün değerler boş)
     * onu işe yaramaz sayıp her satır için bütün tabloyu tarar.
     */
    private const REVERSAL_INDEX = 'transactions_reverses_transaction_id_foreign';

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'expense_class', 'type', 'amount', 'date', 'description', 'source',
        'recurring_rule_id', 'recurring_occurrence_on',
        'installment_plan_id', 'installment_number', 'loan_id', 'term_deposit_id', 'zakat_payment_id', 'project_id', 'reverses_transaction_id',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'date' => 'date',
        'recurring_occurrence_on' => 'date',
        'installment_number' => 'integer',
    ];

    protected static function booted(): void
    {
        // Kaynak verilmediyse bağlantıdan çıkarılır (tekrarlayan kural, taksit planı).
        static::creating(function (Transaction $transaction) {
            if ($transaction->getAttribute('source') !== null) {
                return;
            }
            $transaction->source = match (true) {
                $transaction->getAttribute('recurring_rule_id') !== null => self::SOURCE_RECURRING,
                $transaction->getAttribute('installment_plan_id') !== null => self::SOURCE_INSTALLMENT,
                $transaction->getAttribute('loan_id') !== null => self::SOURCE_LOAN,
                $transaction->getAttribute('term_deposit_id') !== null => self::SOURCE_DEPOSIT,
                $transaction->getAttribute('zakat_payment_id') !== null => self::SOURCE_ZAKAT,
                default => self::SOURCE_MANUAL,
            };
        });

        static::saving(function (Transaction $transaction) {
            // Gider sınıfı gelirde anlamsızdır; türü değişen işlemde kalmasın.
            if ($transaction->type === 'income' && ($transaction->getAttributes()['expense_class'] ?? null) !== null) {
                $transaction->expense_class = null;
            }

            if ($transaction->getAttribute('account_id') === null) {
                $transaction->account_id = app(AccountService::class)->defaultFor($transaction->user_id)->id;
            }

            $accountCurrency = Currency::from((string) Account::whereKey($transaction->account_id)->value('currency'));

            // Money nesnesiyle başka birimde tutar verildiyse sessizce yeniden etiketlenmez.
            $given = $transaction->getAttribute('currency'); // Yeni kayıtta henüz boş olabilir.
            if ($transaction->isDirty('currency') && $given !== null && $given !== $accountCurrency->value) {
                throw CurrencyMismatch::between(Currency::from($given), $accountCurrency);
            }

            $minor = $transaction->getAttributes()['amount_minor'] ?? null;
            if ($minor !== null) {
                $transaction->amount = Money::ofMinor((int) $minor, $accountCurrency);
            } else {
                $transaction->currency = $accountCurrency->value;
            }
        });
    }

    /** Taksit planından, krediden, vadeli hesaptan ya da zekât sayfasından yazılan işlem oradan yönetilir; değilse null. */
    public function managedBy(): ?DomainConflict
    {
        return match (true) {
            $this->installment_plan_id !== null => new InstallmentManaged,
            $this->loan_id !== null => new LoanManaged,
            $this->term_deposit_id !== null => new DepositManaged,
            $this->zakat_payment_id !== null => new ZakatManaged,
            default => null,
        };
    }

    /** Başka bir işlemi geri alan kayıt mı (ADR 0071)? */
    public function isReversal(): bool
    {
        return $this->reverses_transaction_id !== null;
    }

    /**
     * Yalnızca gerçekleşmiş hareketler: ters kayıtlar ve tümüyle geri alınan işlemler
     * düşer. Toplamlar için gerekmez (onlar kendiliğinden netleşir); tek tek
     * kayda bakan kurallar (tekrar, düzenli ödeme, olağandışı harcama) kullanır.
     * Kısmen iade edilen alışveriş yapılmıştır: kendi tutarıyla kalır.
     *
     * Ters kayıt işaretinden tanınır: "IS NULL" koşulu MySQL'e yanlış dizin seçtiriyor (bkz. RecurringDetector).
     */
    public static function standing(Builder $query, string $table = 'transactions'): Builder
    {
        return $query->where("{$table}.amount_minor", '>', 0)->whereRaw(self::remaining($table).' > 0');
    }

    /** Geri alınmamış tutarın SQL'i. */
    public static function remaining(string $table = 'transactions'): string
    {
        return "{$table}.amount_minor + COALESCE((SELECT SUM(reversal.amount_minor) FROM transactions reversal FORCE INDEX (".self::REVERSAL_INDEX.") WHERE reversal.reverses_transaction_id = {$table}.id), 0)";
    }

    /**
     * reversedMinor() için geri alınmış tutarı satırla birlikte yükler.
     *
     * @param  EloquentBuilder<Transaction>  $query
     */
    public function scopeWithReversed(EloquentBuilder $query): void
    {
        $query->withSum(['reversals' => fn (EloquentBuilder $q) => $q->forceIndex(self::REVERSAL_INDEX)], 'amount_minor');
    }

    /** Geri alınmış tutar (artı sayı). Liste sorgusu withReversed ile yükler; yoksa ayrıca sorulur. */
    public function reversedMinor(): int
    {
        $attributes = $this->getAttributes();

        return -(int) (array_key_exists('reversals_sum_amount_minor', $attributes) ? $attributes['reversals_sum_amount_minor'] : $this->reversals()->sum('amount_minor'));
    }

    /** Tümüyle ya da kalan bölümüyle iade edilebilir mi? */
    public function isRefundable(): bool
    {
        return $this->type === 'expense' && ! $this->isReversal() && $this->managedBy() === null && $this->reversedMinor() < $this->amount->minor;
    }

    /** @return HasMany<Transaction, $this> */
    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reverses_transaction_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Yakıt alışının litresi ve kilometresi (ADR 0090).
     *
     * @return HasOne<FuelFill, $this>
     */
    public function fuel(): HasOne
    {
        return $this->hasOne(FuelFill::class);
    }

    /**
     * Ana kategoriden başka kategorilere ayrılan paylar (ADR 0038); kalan ana kategorinindir.
     *
     * @return HasMany<TransactionSplit, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(TransactionSplit::class)->orderByDesc('amount_minor')->orderBy('id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
