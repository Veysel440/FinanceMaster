<?php

namespace App\Models;

use App\Domain\Money\Money;
use App\Services\Categorization\CategorySuggester;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Otomatik kategori kuralı (ADR 0019). Açıklama koşulu her zaman vardır;
 * tür, hesap ve tutar aralığı isteğe bağlı daraltır. Uyan kayda kategori
 *, isteğe bağlı olarak temiz bir açıklama ve proje (ADR 0067) verilir.
 *
 * Açıklama karşılaştırması CategorySuggester::normalize ile yapılır:
 * büyük/küçük harf, i/ı/İ farkı, rakam ve noktalama yok sayılır; kelimeler
 * bütün olarak eşleşir ("bim" "ibimaks"ı yakalamaz).
 */
class TransactionRule extends Model
{
    use HasFactory;

    public const CONTAINS = 'contains';

    public const STARTS_WITH = 'starts_with';

    public const EQUALS = 'equals';

    public const MATCH_TYPES = [self::CONTAINS, self::STARTS_WITH, self::EQUALS];

    /** Kullanıcı başına en fazla kural. */
    public const MAX_PER_USER = 200;

    /** Sahip (user_id) ve last_applied_at toplu atamaya kapalıdır; kodda forceFill ile yazılır. */
    protected $fillable = [
        'name', 'priority', 'is_active', 'match_type', 'pattern', 'type',
        'account_id', 'amount_min_minor', 'amount_max_minor', 'currency', 'category_id', 'project_id', 'rename_to',
    ];

    protected $casts = [
        'priority' => 'integer',
        'is_active' => 'boolean',
        'account_id' => 'integer',
        'category_id' => 'integer',
        'project_id' => 'integer',
        'amount_min_minor' => 'integer',
        'amount_max_minor' => 'integer',
        'last_applied_at' => 'immutable_datetime',
    ];

    /**
     * Kayıt kurala uyuyor mu? Tutar koşulu olan kural, tutarı bilinmeyen ya da
     * başka para birimindeki kayda uymaz (kur bilinmeden karşılaştırılamaz).
     * Çok sayıda kayıtta RuleSet kullanılmalı: kalıbı bir kez normalleştirir.
     */
    public function matches(string $normalizedDescription, ?string $type, ?int $accountId, ?Money $amount): bool
    {
        return $this->conditionsMatch($type, $accountId, $amount)
            && self::textMatches($this->match_type, $this->normalizedPattern(), $normalizedDescription);
    }

    /** Açıklama dışındaki koşullar: tür, hesap, tutar aralığı. */
    public function conditionsMatch(?string $type, ?int $accountId, ?Money $amount): bool
    {
        // Türü bilinmeyen kayıt, türe bağlı kurala uymaz.
        if ($this->type !== null && $this->type !== $type) {
            return false;
        }
        if ($this->account_id !== null && $this->account_id !== $accountId) {
            return false;
        }
        if (! $this->hasAmountCondition()) {
            return true;
        }
        if ($amount === null || $amount->currency->value !== $this->currency) {
            return false;
        }
        $minor = abs($amount->minor);

        return ($this->amount_min_minor === null || $minor >= $this->amount_min_minor)
            && ($this->amount_max_minor === null || $minor <= $this->amount_max_minor);
    }

    public function normalizedPattern(): string
    {
        return CategorySuggester::normalize($this->pattern);
    }

    public static function textMatches(string $matchType, string $pattern, string $text): bool
    {
        if ($pattern === '' || $text === '') {
            return false;
        }

        return match ($matchType) {
            self::EQUALS => $text === $pattern,
            self::STARTS_WITH => str_starts_with($text.' ', $pattern.' '),
            default => str_contains(' '.$text.' ', ' '.$pattern.' '),
        };
    }

    public function hasAmountCondition(): bool
    {
        return $this->amount_min_minor !== null || $this->amount_max_minor !== null;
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
