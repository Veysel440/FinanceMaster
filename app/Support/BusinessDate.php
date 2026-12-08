<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Kullanıcının takvimindeki gün (ADR 0022).
 *
 * Zaman damgaları UTC saklanır; ama "bugün", "bu ay" ve tarih doğrulamaları
 * iş saat dilimine (varsayılan Europe/Istanbul) göre hesaplanmalı. Yoksa
 * Türkiye'de gece 00:00–03:00 arasında "bugün" hâlâ dün olur: bugün başlayan
 * kural yazılmaz, bugünkü alışveriş "gelecek tarih" diye reddedilir.
 *
 * Dönen değer iş gününün UTC gece yarısıdır: veritabanındaki `date`
 * sütunları da UTC gece yarısı olarak okunduğu için doğrudan karşılaştırılır.
 */
final class BusinessDate
{
    public static function timezone(): string
    {
        return (string) config('app.business_timezone', 'Europe/Istanbul');
    }

    /** İş saat dilimindeki bugünün UTC gece yarısı. */
    public static function today(): CarbonImmutable
    {
        return self::dateOf(CarbonImmutable::now());
    }

    /** Verilen anın iş saat dilimindeki tarihi, UTC gece yarısı olarak. */
    public static function dateOf(CarbonImmutable $moment): CarbonImmutable
    {
        $local = $moment->setTimezone(self::timezone())->format('Y-m-d');

        return CarbonImmutable::createFromFormat('!Y-m-d', $local, (string) config('app.timezone', 'UTC'));
    }

    /** "Y-m-d": doğrulama kurallarında `before_or_equal:` için. */
    public static function todayString(): string
    {
        return self::today()->toDateString();
    }

    /**
     * Kesin Y-m-d tarihi; taşan (2026-02-30) ya da biçimsiz değer null döner.
     */
    public static function parseStrict(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, (string) config('app.timezone', 'UTC'));
        } catch (\Throwable) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
