<?php

namespace App\Domain\Inflation;

/**
 * TÜFE ana harcama grupları (COICOP-2018, ADR 0028) ve genel endeks.
 * Anahtarlar sabittir: veritabanında ve API'de bu değerler saklanır.
 */
enum CpiGroup: string
{
    case General = 'general';
    case Food = 'food';
    case AlcoholTobacco = 'alcohol_tobacco';
    case Clothing = 'clothing';
    case Housing = 'housing';
    case Furnishing = 'furnishing';
    case Health = 'health';
    case Transport = 'transport';
    case Communication = 'communication';
    case Recreation = 'recreation';
    case Education = 'education';
    case Restaurants = 'restaurants';
    case InsuranceFinance = 'insurance_finance';
    case PersonalCare = 'personal_care';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::General => 'Genel TÜFE',
            self::Food => 'Gıda ve alkolsüz içecekler',
            self::AlcoholTobacco => 'Alkollü içecekler ve tütün',
            self::Clothing => 'Giyim ve ayakkabı',
            self::Housing => 'Konut, su, elektrik, gaz',
            self::Furnishing => 'Mobilya ve ev eşyası',
            self::Health => 'Sağlık',
            self::Transport => 'Ulaştırma',
            self::Communication => 'Bilgi ve iletişim',
            self::Recreation => 'Eğlence, spor ve kültür',
            self::Education => 'Eğitim',
            self::Restaurants => 'Lokanta ve konaklama',
            self::InsuranceFinance => 'Sigorta ve finansal hizmetler',
            self::PersonalCare => 'Kişisel bakım ve çeşitli',
        };
    }
}
