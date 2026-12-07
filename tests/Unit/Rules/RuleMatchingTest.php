<?php

namespace Tests\Unit\Rules;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\TransactionRule;
use App\Services\Rules\RuleSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Kural eşleştirme: banka metinlerindeki harf, rakam ve noktalama farkları
 * eşleşmeyi bozmamalı; kelimeler bütün olarak eşleşmeli; tür, hesap ve tutar
 * koşulları daraltmalı, ilk uyan (en küçük öncelik) kazanmalı.
 */
class RuleMatchingTest extends TestCase
{
    /** @param  array<string, mixed>  $attributes */
    private function rule(array $attributes): TransactionRule
    {
        $rule = new TransactionRule;
        $rule->forceFill([
            'id' => 1, 'user_id' => 1, 'name' => 'Kural', 'priority' => 100, 'is_active' => true,
            'match_type' => 'contains', 'pattern' => 'migros', 'type' => null, 'account_id' => null,
            'amount_min_minor' => null, 'amount_max_minor' => null, 'currency' => null,
            'category_id' => 7, 'rename_to' => null, ...$attributes,
        ]);

        return $rule;
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function texts(): array
    {
        return [
            'büyük harf ve şube numarası' => ['contains', 'migros', 'MİGROS ŞUBE 1234', true],
            'noktalı ı ve I farkı' => ['contains', 'Migros', 'MIGROS', true],
            'yıldızlı kart numarası' => ['contains', 'migros', 'POS *4411 MIGROS SANAL', true],
            'kelimenin parçası eşleşmez' => ['contains', 'bim', 'IBIMAKS LTD', false],
            'çok kelimeli kalıp' => ['contains', 'türk telekom', 'TURK TELEKOM FATURA', true],
            'kelimeler bitişikse eşleşmez' => ['contains', 'türk telekom', 'TURKTELEKOM', false],
            'ile başlar' => ['starts_with', 'kahve', 'KAHVE DÜNYASI 12', true],
            'ile başlar ortada değil' => ['starts_with', 'kahve', 'TÜRK KAHVESİ', false],
            'ile başlar kelime parçası değil' => ['starts_with', 'kah', 'KAHVE', false],
            'aynısı' => ['equals', 'netflix com', 'NETFLIX.COM', true],
            'aynısı fazlası olmaz' => ['equals', 'netflix', 'NETFLIX.COM', false],
            'yalnızca rakam eşleşmez' => ['contains', '1234', '1234', false],
        ];
    }

    #[DataProvider('texts')]
    public function test_description_matching(string $type, string $pattern, string $description, bool $expected): void
    {
        $set = new RuleSet([$this->rule(['match_type' => $type, 'pattern' => $pattern])]);

        $this->assertSame($expected, $set->match($description) !== null);
    }

    public function test_type_condition(): void
    {
        $set = new RuleSet([$this->rule(['type' => 'expense'])]);

        $this->assertNotNull($set->match('Migros', 'expense'));
        $this->assertNull($set->match('Migros', 'income'));
        $this->assertNull($set->match('Migros'), 'Türü bilinmeyen kayıt türe bağlı kurala uymaz.');
    }

    public function test_account_condition(): void
    {
        $set = new RuleSet([$this->rule(['account_id' => 5])]);

        $this->assertNotNull($set->match('Migros', 'expense', 5));
        $this->assertNull($set->match('Migros', 'expense', 6));
        $this->assertNull($set->match('Migros', 'expense'));
    }

    public function test_amount_condition_is_inclusive_and_currency_bound(): void
    {
        $set = new RuleSet([$this->rule(['amount_min_minor' => 10000, 'amount_max_minor' => 50000, 'currency' => 'TRY'])]);
        $try = fn (string $v) => Money::of($v, Currency::TRY);

        $this->assertNotNull($set->match('Migros', null, null, $try('100.00')));
        $this->assertNotNull($set->match('Migros', null, null, $try('500.00')));
        $this->assertNull($set->match('Migros', null, null, $try('99.99')));
        $this->assertNull($set->match('Migros', null, null, $try('500.01')));
        $this->assertNotNull($set->match('Migros', null, null, $try('-250')), 'İşaret yok sayılır.');
        $this->assertNull($set->match('Migros', null, null, Money::of('250', Currency::USD)), 'Başka birimde karşılaştırılmaz.');
        $this->assertNull($set->match('Migros'), 'Tutarı bilinmeyen kayıt tutar koşullu kurala uymaz.');
    }

    public function test_only_a_lower_bound_or_an_upper_bound(): void
    {
        $try = fn (string $v) => Money::of($v, Currency::TRY);
        $min = new RuleSet([$this->rule(['amount_min_minor' => 100000, 'currency' => 'TRY'])]);
        $max = new RuleSet([$this->rule(['amount_max_minor' => 5000, 'currency' => 'TRY'])]);

        $this->assertNotNull($min->match('Migros', null, null, $try('5000')));
        $this->assertNull($min->match('Migros', null, null, $try('999.99')));
        $this->assertNotNull($max->match('Migros', null, null, $try('50')));
        $this->assertNull($max->match('Migros', null, null, $try('50.01')));
    }

    public function test_first_rule_in_order_wins(): void
    {
        $specific = $this->rule(['id' => 1, 'pattern' => 'migros sanal', 'category_id' => 1]);
        $general = $this->rule(['id' => 2, 'pattern' => 'migros', 'category_id' => 2]);

        $this->assertSame(1, (new RuleSet([$specific, $general]))->match('MIGROS SANAL MARKET')?->category_id);
        $this->assertSame(2, (new RuleSet([$specific, $general]))->match('MIGROS KADIKOY')?->category_id);
        $this->assertSame(2, (new RuleSet([$general, $specific]))->match('MIGROS SANAL MARKET')?->category_id);
    }

    public function test_empty_description_matches_nothing(): void
    {
        $set = new RuleSet([$this->rule([])]);

        $this->assertNull($set->match(null));
        $this->assertNull($set->match('   '));
        $this->assertNull($set->match('12345 ***'));
    }
}
