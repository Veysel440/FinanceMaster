<?php

namespace App\Services\Inflation;

use App\Domain\Inflation\CpiGroup;
use App\Services\Categorization\CategorySuggester;

/**
 * Kategori adından TÜFE grubu tahmini (ADR 0028). Kullanıcı eşleştirme
 * seçmemişse kullanılır; tahmin edilemeyen kategori genel TÜFE'ye bağlanır.
 *
 * Ad, öneri motorunun normalleştirmesinden geçer (Türkçe harfler sadeleşir,
 * "Doğalgaz" → "dogalgaz"). Sözcük, anahtarla başlıyorsa eşleşir; 3 harf ve
 * altındaki anahtarlar tam sözcük ister ("su" → "sut"u yakalamasın).
 * Kurallar sırayla denenir, ilk eşleşme kazanır.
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
        $words = explode(' ', CategorySuggester::normalize($categoryName));
        foreach (self::RULES as [$group, $keys]) {
            foreach ($keys as $key) {
                if (str_contains($key, ' ')) {
                    if (str_contains(' '.implode(' ', $words).' ', ' '.$key)) {
                        return $group;
                    }

                    continue;
                }
                foreach ($words as $word) {
                    if (strlen($key) <= 3 ? $word === $key : str_starts_with($word, $key)) {
                        return $group;
                    }
                }
            }
        }

        return CpiGroup::General;
    }
}
