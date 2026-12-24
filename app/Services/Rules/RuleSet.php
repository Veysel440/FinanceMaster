<?php

namespace App\Services\Rules;

use App\Domain\Money\Money;
use App\Models\TransactionRule;
use App\Services\Categorization\CategorySuggester;

/**
 * Kullanıcının etkin kuralları, derlenmiş ve dizinlenmiş hâlde (ADR 0019).
 *
 * Algoritma: her kuralın kalıbı bir kez normalleştirilir ve ilk kelimesine
 * göre dizine konur ("aynısı" kuralları tam metne göre). Bir açıklama için
 * yalnızca açıklamadaki kelimelerle başlayan kurallar aday olur; adaylar
 * öncelik sırasıyla tam koşullarla denenir, ilk uyan kazanır. Böylece
 * satır başına maliyet kural sayısıyla değil, açıklamanın kelime sayısıyla
 * büyür. Aynı açıklamanın aday listesi bellekte tutulur (ekstrede aynı
 * market onlarca kez geçer).
 */
final class RuleSet
{
    /** Bellekte tutulan en fazla farklı açıklama. */
    private const MEMO_LIMIT = 4096;

    /** @var list<TransactionRule> Öncelik sırasıyla. */
    private array $rules = [];

    /** @var list<string> Kuralların normalleştirilmiş kalıpları (aynı sırayla). */
    private array $patterns = [];

    /** @var array<string, list<int>> Tam metin → "aynısı" kuralları. */
    private array $equals = [];

    /** @var array<string, list<int>> İlk kelime → "ile başlar" kuralları. */
    private array $prefix = [];

    /** @var array<string, list<int>> İlk kelime → "içerir" kuralları. */
    private array $contains = [];

    /** @var array<string, array{string, list<int>}> Ham açıklama → normalleştirilmiş metin ve sıralı aday kurallar. */
    private array $memo = [];

    /** @param  list<TransactionRule>  $rules  Öncelik sırasıyla. */
    public function __construct(array $rules)
    {
        foreach ($rules as $rule) {
            $pattern = $rule->normalizedPattern();
            if ($pattern === '') {
                continue;
            }
            $i = count($this->rules);
            $this->rules[] = $rule;
            $this->patterns[] = $pattern;

            $first = strtok($pattern, ' ');
            match ($rule->match_type) {
                TransactionRule::EQUALS => $this->equals[$pattern][] = $i,
                TransactionRule::STARTS_WITH => $this->prefix[$first][] = $i,
                default => $this->contains[$first][] = $i,
            };
        }
    }

    public function match(?string $description, ?string $type = null, ?int $accountId = null, ?Money $amount = null): ?TransactionRule
    {
        if ($this->rules === [] || $description === null) {
            return null;
        }
        // Normalleştirme satır başına en pahalı adımdır; aynı açıklama bir kez işlenir.
        if (! isset($this->memo[$description])) {
            if (count($this->memo) >= self::MEMO_LIMIT) {
                $this->memo = [];
            }
            $text = CategorySuggester::normalize($description);
            $this->memo[$description] = [$text, $text === '' ? [] : $this->candidates($text)];
        }
        [$text, $candidates] = $this->memo[$description];

        foreach ($candidates as $i) {
            $rule = $this->rules[$i];
            if ($rule->conditionsMatch($type, $accountId, $amount)
                && TransactionRule::textMatches($rule->match_type, $this->patterns[$i], $text)) {
                return $rule;
            }
        }

        return null;
    }

    public function isEmpty(): bool
    {
        return $this->rules === [];
    }

    /** @return list<int> Öncelik sırasıyla aday kural sıraları. */
    private function candidates(string $text): array
    {
        $words = array_unique(explode(' ', $text));
        $found = [...($this->equals[$text] ?? []), ...($this->prefix[$words[0]] ?? [])];
        foreach ($words as $word) {
            foreach ($this->contains[$word] ?? [] as $i) {
                $found[] = $i;
            }
        }
        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }
}
