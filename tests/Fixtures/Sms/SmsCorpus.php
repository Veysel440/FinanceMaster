<?php

namespace Tests\Fixtures\Sms;

/**
 * Sahte banka SMS külliyatı (ADR 0021). Gerçek SMS depoya girmez: bütün
 * örnekler bankaların yaygın SMS biçimlerine benzetilerek burada üretilir;
 * adlar, kart numaraları ve tutarlar uydurmadır.
 *
 * Her şablon birkaç değer kümesiyle doldurulur; beklenen alanlar aynı
 * değerlerden hesaplanır. Külliyatı yazan ile çözümleyiciyi yazan aynı
 * olduğu için buradaki doğruluk oranı gerçek SMS'lerdeki oranı göstermez.
 */
final class SmsCorpus
{
    /** @var list<array{mer: string, amt: string, minor: int, l4: string, bin: string, d: int, m: int, y: int, t: string, lim: string, name: string, n: int}> */
    private const VALUES = [
        ['mer' => 'MIGROS KADIKOY', 'amt' => '1.234,56', 'minor' => 123456, 'l4' => '1234', 'bin' => '5528', 'd' => 12, 'm' => 3, 'y' => 2026, 't' => '14:35', 'lim' => '4.900,00', 'name' => 'AHMET YILMAZ', 'n' => 3],
        ['mer' => 'A101 MAGAZACILIK', 'amt' => '45,90', 'minor' => 4590, 'l4' => '4321', 'bin' => '4543', 'd' => 1, 'm' => 11, 'y' => 2026, 't' => '09:05', 'lim' => '12.500,00', 'name' => 'AYSE KAYA', 'n' => 6],
        ['mer' => 'SHELL PETROL', 'amt' => '3.600,00', 'minor' => 360000, 'l4' => '9876', 'bin' => '4022', 'd' => 28, 'm' => 2, 'y' => 2026, 't' => '23:59', 'lim' => '850,25', 'name' => 'MEHMET DEMIR', 'n' => 9],
        ['mer' => 'IYZICO*TRENDYOL', 'amt' => '349,90', 'minor' => 34990, 'l4' => '5566', 'bin' => '5400', 'd' => 15, 'm' => 7, 'y' => 2026, 't' => '18:20', 'lim' => '7.000,00', 'name' => 'ZEYNEP CELIK', 'n' => 4],
        ['mer' => 'H & M ISTANBUL', 'amt' => '1.299,00', 'minor' => 129900, 'l4' => '1111', 'bin' => '6011', 'd' => 30, 'm' => 9, 'y' => 2026, 't' => '12:00', 'lim' => '0,00', 'name' => 'ALI SAHIN', 'n' => 12],
        ['mer' => 'STARBUCKS BEBEK', 'amt' => '89,99', 'minor' => 8999, 'l4' => '2468', 'bin' => '5101', 'd' => 5, 'm' => 1, 'y' => 2026, 't' => '07:45', 'lim' => '25.000,00', 'name' => 'FATMA ARSLAN', 'n' => 2],
    ];

    /**
     * Şablonlar: {MER} işyeri, {AMT} tutar, {L4} son dört hane, {BIN} kart başı,
     * {D}/{M}/{Y} tarih, {T} saat, {LIM} limit/bakiye, {NAME} kişi, {N} taksit.
     * Beklenen: sınıf, kart, işyeri (null: yok), tarih türü (full/none/nodate),
     * taksit ve para birimi.
     *
     * @var list<array{text: string, class: string, card: bool, merchant: string|null, date: string, installments: bool, currency: string}>
     */
    private const TEMPLATES = [
        ['text' => 'Sayın {NAME}, {BIN} **** **** {L4} nolu kartınızla {D}.{M}.{Y} {T}\'de {MER} işyerinde {AMT} TL harcama yapılmıştır. Kullanılabilir limitiniz {LIM} TL. Mersis: 0123456789', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '****{L4} ile {AMT} TL tutarinda {MER}\'DAN alisveris yaptiniz. Bakiye: {LIM} TL B002', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{L4} ile biten kartinizla {D}/{M}/{Y} tarihinde {MER} isyerinden {AMT} TL harcama yapildi.', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Kartiniz ****{L4} ile {MER} isyerinde TL {AMT} tutarinda islem yapilmistir. Iyi gunler dileriz.', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{D}.{M}.{Y} {T} {MER} {AMT} TL harcamaniz gerceklesti. Kart: *{L4}', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{MER} isyerinde {AMT}TL tutarinda harcama yapildi. Kart no: XXXX-XXXX-{L4}', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Kartinizla {MER} isyerinde {AMT} TL tutarinda {N} taksitli harcama yapilmistir. Kart: ****{L4}', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => true, 'currency' => 'TRY'],
        ['text' => '{L4} ile biten kartinizla {D}.{M} tarihinde {MER} isyerinde {AMT} TL tutarinda {N} taksitli alisveris yapildi.', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'nodate', 'installments' => true, 'currency' => 'TRY'],
        ['text' => 'Kartinizla {MER} isyerinde {AMT} USD harcama yapildi. Kart ****{L4}', 'class' => 'purchase', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'USD'],
        ['text' => '{MER} isyerinden {AMT} TL iadeniz ****{L4} nolu kartiniza yapilmistir.', 'class' => 'refund', 'card' => true, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{D}.{M}.{Y} tarihinde hesabiniza {NAME} tarafindan {AMT} TL gelen FAST yapilmistir.', 'class' => 'incoming', 'card' => false, 'merchant' => '{NAME}', 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Hesabiniza {AMT} TL maas yatirilmistir. Bakiyeniz: {LIM} TL', 'class' => 'incoming', 'card' => false, 'merchant' => null, 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Hesabinizdan {D}.{M}.{Y} tarihinde {NAME} adli kisiye {AMT} TL giden EFT yapilmistir.', 'class' => 'outgoing', 'card' => false, 'merchant' => '{NAME}', 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{MER} faturaniz {AMT} TL otomatik odeme talimatinizla odendi.', 'class' => 'outgoing', 'card' => false, 'merchant' => '{MER}', 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{D}.{M}.{Y} tarihli {MER} isyerindeki {AMT} TL tutarli harcamaniz iptal edilmistir.', 'class' => 'reversal', 'card' => false, 'merchant' => null, 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '****{L4} kartinizla {AMT} TL tutarindaki isleminiz yetersiz limit nedeniyle gerceklestirilemedi.', 'class' => 'declined', 'card' => true, 'merchant' => null, 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{AMT} TL kredi karti odemeniz alinmistir. Tesekkur ederiz.', 'class' => 'card_payment', 'card' => false, 'merchant' => null, 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{D}.{M}.{Y} {T} ATM\'den {AMT} TL nakit cekim yapilmistir.', 'class' => 'cash_withdrawal', 'card' => false, 'merchant' => null, 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => '{MER} alisverisiniz icin dogrulama kodunuz: 482913. Kodu kimseyle paylasmayin.', 'class' => 'otp', 'card' => false, 'merchant' => null, 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Ekstreniz kesilmistir. Donem borcu: {AMT} TL, son odeme tarihi {D}.{M}.{Y}.', 'class' => 'info', 'card' => false, 'merchant' => null, 'date' => 'full', 'installments' => false, 'currency' => 'TRY'],
        ['text' => 'Kampanya! {MER} alisverislerinize 50 TL bonus kazandiniz. Detayli bilgi: 4440000', 'class' => 'info', 'card' => false, 'merchant' => null, 'date' => 'none', 'installments' => false, 'currency' => 'TRY'],
    ];

    /** @return list<array{text: string, class: string, minor: int|null, currency: string, last4: string|null, merchant: string|null, date: array{0: int, 1: int, 2: int|null}|null, installments: int|null}> */
    public static function all(): array
    {
        $cases = [];
        foreach (self::TEMPLATES as $t => $template) {
            foreach (self::VALUES as $v => $values) {
                $replace = [
                    '{MER}' => $values['mer'], '{AMT}' => $values['amt'], '{L4}' => $values['l4'], '{BIN}' => $values['bin'],
                    '{D}' => sprintf('%02d', $values['d']), '{M}' => sprintf('%02d', $values['m']), '{Y}' => (string) $values['y'],
                    '{T}' => $values['t'], '{LIM}' => $values['lim'], '{NAME}' => $values['name'], '{N}' => (string) $values['n'],
                ];
                $recordable = in_array($template['class'], ['purchase', 'refund', 'incoming', 'outgoing', 'reversal'], true);
                $cases[] = [
                    'id' => "sablon {$t}, deger {$v}",
                    'text' => strtr($template['text'], $replace),
                    'class' => $template['class'],
                    'minor' => $recordable ? $values['minor'] : null,
                    'currency' => $template['currency'],
                    'last4' => $template['card'] ? $values['l4'] : null,
                    'merchant' => $template['merchant'] === null ? null : strtr($template['merchant'], $replace),
                    'date' => match ($template['date']) {
                        'full' => [$values['d'], $values['m'], $values['y']],
                        'nodate' => [$values['d'], $values['m'], null],
                        default => null,
                    },
                    'installments' => $template['installments'] ? $values['n'] : null,
                ];
            }
        }

        return $cases;
    }
}
