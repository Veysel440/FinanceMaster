<?php

namespace App\Domain\Market;

/**
 * İzlenen fiyatlar; sıra ekrandaki sıradır. Büyük kur sitelerinin öne çıkardığı
 * ve en az üç başka kaynakla tutan kalemlerdir (ADR 0034). Yeni kalem aynı
 * karşılaştırma yapılmadan eklenmez: kaynakta 1000 kat yanlış kur görüldü.
 */
enum MarketSymbol: string
{
    case Gold = 'gold';
    case Quarter = 'quarter';
    case Half = 'half';
    case Full = 'full';
    case Republic = 'republic';
    case Gold22 = 'gold_22';
    case Silver = 'silver';

    case Usd = 'usd';
    case Eur = 'eur';
    case Gbp = 'gbp';
    case Chf = 'chf';
    case Cad = 'cad';
    case Aud = 'aud';
    case Sar = 'sar';
    case Rub = 'rub';
    case Aed = 'aed';
    case Kwd = 'kwd';
    case Sek = 'sek';
    case Dkk = 'dkk';
    case Nok = 'nok';

    /** Giriş ve genel bakışta görünen, gecikince uyarı verilen fiyatlar. */
    public const HEADLINE = [self::Gold, self::Usd, self::Eur];

    /** Trunçgil yanıtındaki ad; dövizde ISO kodu. */
    public function sourceKey(): string
    {
        return match ($this) {
            self::Gold => 'GRA',
            self::Quarter => 'CEYREKALTIN',
            self::Half => 'YARIMALTIN',
            self::Full => 'TAMALTIN',
            self::Republic => 'CUMHURIYETALTINI',
            self::Gold22 => 'YIA',
            self::Silver => 'GUMUS',
            default => strtoupper($this->value),
        };
    }

    public function isCurrency(): bool
    {
        return $this->sourceKey() === strtoupper($this->value);
    }
}
