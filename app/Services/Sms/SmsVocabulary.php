<?php

namespace App\Services\Sms;

/**
 * SMS sözlüğü (config/sms.php), kelime düzeyinde önek ağacı (trie) olarak
 * derlenir (ADR 0021, aşama 2).
 *
 * Bir ifade aranırken metindeki her kelimeden başlanıp ağaçta ilerlenir;
 * en uzun eşleşen ifade alınır. Sözlük büyüse de kelime başına iş ifadenin
 * uzunluğuyla sınırlıdır (en çok birkaç kelime). Sözlük süreç başına bir
 * kez derlenir.
 */
final class SmsVocabulary
{
    public const HARD = 'hard';

    public const SCORED = 'scored';

    public const CONTEXT = 'context';

    public const INSTALLMENT = 'installment';

    public const CARD_SUFFIX = 'card_suffix';

    public const NAME_LEAD = 'name_lead';

    public const TERMINATOR = 'terminator';

    public const STOP = 'stop';

    /** Kesin sınıfların önceliği (config sırası). */
    /** @var list<string> */
    public readonly array $hardOrder;

    /** @var array<string, string> Kelime ya da simge → ISO 4217. */
    public readonly array $currencies;

    /** @var array<string, mixed> Kelime → alt düğüm; '$' anahtarı ifadenin kaydı. */
    private array $trie = [];

    private static ?self $shared = null;

    /** @param  array<string, mixed>  $config */
    public function __construct(array $config)
    {
        $this->currencies = $config['currencies'];
        $this->hardOrder = array_keys($config['hard']);

        // Düşük öncelikten yükseğe yazılır: aynı ifade birden çok listede ise öncelikli olan kalır.
        foreach ($config['stop'] as $phrase) {
            $this->add($phrase, ['type' => self::STOP]);
        }
        foreach ($config['terminator'] as $phrase) {
            $this->add($phrase, ['type' => self::TERMINATOR]);
        }
        foreach ($config['name_lead'] as $phrase) {
            $this->add($phrase, ['type' => self::NAME_LEAD]);
        }
        foreach ($config['card_suffix'] as $phrase) {
            $this->add($phrase, ['type' => self::CARD_SUFFIX]);
        }
        foreach ($config['installment'] as $phrase) {
            $this->add($phrase, ['type' => self::INSTALLMENT]);
        }
        foreach ($config['amount_context'] as $phrase) {
            $this->add($phrase, ['type' => self::CONTEXT]);
        }
        foreach ($config['scored'] as $class => $phrases) {
            foreach ($phrases as $phrase => $weight) {
                $this->add($phrase, ['type' => self::SCORED, 'class' => $class, 'weight' => (int) $weight]);
            }
        }
        foreach (array_reverse($config['hard'], true) as $class => $phrases) {
            foreach ($phrases as $phrase) {
                $this->add($phrase, ['type' => self::HARD, 'class' => $class, 'weight' => 0]);
            }
        }
    }

    public static function shared(): self
    {
        return self::$shared ??= new self((array) config('sms'));
    }

    /** Testler sözlüğü değiştirdiğinde. */
    public static function flush(): void
    {
        self::$shared = null;
    }

    /**
     * $tokens[$from]'dan başlayan en uzun ifade.
     *
     * @param  list<SmsToken>  $tokens
     * @return array{entry: array{type: string, class?: string, weight?: int}, length: int, phrase: string}|null
     */
    public function longestAt(array $tokens, int $from): ?array
    {
        $node = $this->trie;
        $found = null;
        $words = [];
        $count = count($tokens);

        for ($i = $from; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! $token->isWord() || ! isset($node[$token->fold])) {
                break;
            }
            $node = $node[$token->fold];
            $words[] = $token->fold;
            if (isset($node['$'])) {
                $found = ['entry' => $node['$'], 'length' => $i - $from + 1, 'phrase' => implode(' ', $words)];
            }
        }

        return $found;
    }

    /** @param  array{type: string, class?: string, weight?: int}  $entry */
    private function add(string $phrase, array $entry): void
    {
        $words = preg_split('/ +/', SmsText::fold(trim($phrase)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return;
        }
        $node = &$this->trie;
        foreach ($words as $word) {
            $node[$word] ??= [];
            $node = &$node[$word];
        }
        $node['$'] = $entry;
        unset($node);
    }
}
