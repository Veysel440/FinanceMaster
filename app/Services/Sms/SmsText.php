<?php

namespace App\Services\Sms;

/**
 * SMS metnini tek biçime getirir (ADR 0021, aşama 1).
 *
 * Kullanıcıya özel iz (HMAC) sadeleştirilmiş metinden alınır; bu yüzden
 * sadeleştirme her ortamda aynı sonucu vermelidir. PHP'nin `intl`
 * eklentisi (Normalizer) her kurulumda yok ve sürüme göre farklı sonuç
 * verebilir: dönüşüm tablosu burada sabittir.
 */
final class SmsText
{
    /** Karakter olarak en fazla uzunluk (çok parçalı SMS'ler dahil). */
    public const MAX_LENGTH = 1000;

    /** Bankaların ve telefonların araya soktuğu görünmez ya da "geniş" karakterler. */
    private const MAP = [
        // Boşluklar: bölünmez boşluk, ince boşluk, dar bölünmez boşluk, ideografik boşluk.
        "\u{00A0}" => ' ', "\u{2007}" => ' ', "\u{2009}" => ' ', "\u{202F}" => ' ', "\u{3000}" => ' ',
        "\u{2002}" => ' ', "\u{2003}" => ' ', "\u{205F}" => ' ',
        // Sıfır genişlikli karakterler ve bayt sırası işareti: atılır.
        "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{FEFF}" => '',
        // Ayrık yazılmış İ (I + üst nokta) ve i + üst nokta.
        "I\u{0307}" => 'İ', "i\u{0307}" => 'i',
        // Tırnak ve tire benzerleri.
        "\u{2019}" => "'", "\u{2018}" => "'", "\u{02BC}" => "'", '`' => "'", "\u{00B4}" => "'",
        "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-', "\u{2013}" => '-', "\u{2014}" => '-', "\u{2212}" => '-',
        // Tam genişlikli rakamlar ve işaretler.
        "\u{FF10}" => '0', "\u{FF11}" => '1', "\u{FF12}" => '2', "\u{FF13}" => '3', "\u{FF14}" => '4',
        "\u{FF15}" => '5', "\u{FF16}" => '6', "\u{FF17}" => '7', "\u{FF18}" => '8', "\u{FF19}" => '9',
        "\u{FF0C}" => ',', "\u{FF0E}" => '.', "\u{FF1A}" => ':', "\u{FF0F}" => '/', "\u{FF0A}" => '*',
        "\u{FE61}" => '*', "\u{2217}" => '*', "\u{FF04}" => '$', "\u{FFE1}" => '£',
        // Satır sonu ve sekme: boşluk (çok parçalı SMS satırlara bölünmüş gelebilir).
        "\r\n" => ' ', "\r" => ' ', "\n" => ' ', "\t" => ' ',
    ];

    /** Türkçe harfler sade karşılığına: sözlük eşleşmesi için. */
    private const FOLD = [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i',
        'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'Ö' => 'o', 'ö' => 'o',
        'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u',
        'Â' => 'a', 'â' => 'a', 'Î' => 'i', 'î' => 'i', 'Û' => 'u', 'û' => 'u',
    ];

    /**
     * @throws InvalidSms Geçersiz UTF-8, kontrol karakteri ya da çok uzun metin.
     */
    public static function normalize(string $raw): string
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidSms(InvalidSms::INVALID_TEXT);
        }
        // Sınır, dönüşümden önce de uygulanır: dev bir girdi tabloyla dolaşılmaz.
        if (mb_strlen($raw) > self::MAX_LENGTH) {
            throw new InvalidSms(InvalidSms::TOO_LONG);
        }

        $text = strtr($raw, self::MAP);
        // Satır sonu ve sekme dışındaki kontrol karakterleri (dönüşümden sonra kalanlar) reddedilir.
        if (preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
            throw new InvalidSms(InvalidSms::INVALID_TEXT);
        }

        $text = trim((string) preg_replace('/ {2,}/', ' ', $text));
        if ($text === '') {
            throw new InvalidSms(InvalidSms::EMPTY);
        }

        return $text;
    }

    /** "MİGROS'TAN" → "migros'tan". Sözlük karşılaştırması için. */
    public static function fold(string $word): string
    {
        return mb_strtolower(strtr($word, self::FOLD));
    }
}
