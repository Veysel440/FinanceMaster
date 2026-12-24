<?php

namespace App\Services\Inflation;

use App\Domain\Inflation\CpiGroup;
use App\Services\Categorization\NameRules;

/**
 * Kategori adından TÜFE grubu tahmini (ADR 0028). Kullanıcı eşleştirme
 * seçmemişse kullanılır; tahmin edilemeyen kategori genel TÜFE'ye bağlanır.
 */
final class CpiGroupGuesser
{
    /** @var list<array{CpiGroup, list<string>}> */
    private const RULES = [
        [CpiGroup::PersonalCare, ['kisisel', 'kuafor', 'berber', 'kozmetik', 'bakim', 'parfum', 'sac']],
        [CpiGroup::InsuranceFinance, ['sigorta', 'banka', 'faiz', 'komisyon', 'kasko']],
        [CpiGroup::Restaurants, ['kafe', 'cafe', 'restoran', 'restaurant', 'lokanta', 'yemek', 'kahve', 'otel', 'konaklama', 'fast']],
        [CpiGroup::Food, ['market', 'gida', 'manav', 'kasap', 'firin', 'bakkal', 'sut', 'meyve', 'sebze', 'sarkuteri']],
        [CpiGroup::AlcoholTobacco, ['sigara', 'tutun', 'alkol', 'icki', 'bira', 'sarap']],
        [CpiGroup::Clothing, ['giyim', 'kiyafet', 'ayakkabi', 'moda', 'tekstil']],
        [CpiGroup::Communication, ['internet', 'telefon', 'gsm', 'mobil', 'hat', 'elektronik', 'bilgisayar', 'dijital', 'abonelik', 'yazilim']],
        [CpiGroup::Housing, ['kira', 'aidat', 'elektrik', 'dogalgaz', 'su', 'fatura', 'isinma', 'konut', 'tamir']],
        [CpiGroup::Furnishing, ['ev', 'mobilya', 'esya', 'temizlik', 'beyaz', 'mutfak', 'dekorasyon']],
        [CpiGroup::Health, ['saglik', 'eczane', 'ilac', 'doktor', 'hastane', 'dis', 'klinik']],
        [CpiGroup::Transport, ['ulasim', 'benzin', 'yakit', 'akaryakit', 'mazot', 'otopark', 'taksi', 'otobus', 'metro', 'araba', 'arac', 'oto', 'ucak', 'kopru', 'otoyol']],
        [CpiGroup::Education, ['egitim', 'okul', 'kurs', 'universite', 'kirtasiye', 'dershane']],
        [CpiGroup::Recreation, ['eglence', 'sinema', 'konser', 'spor', 'hobi', 'kitap', 'oyun', 'tatil', 'gezi', 'muzik', 'evcil', 'tiyatro']],
    ];

    public static function guess(string $categoryName): CpiGroup
    {
        return NameRules::match($categoryName, self::RULES) ?? CpiGroup::General;
    }
}
