<?php

namespace Tests\Unit\Sms;

use App\Services\Sms\InvalidSms;
use App\Services\Sms\SmsLexer;
use App\Services\Sms\SmsParse;
use App\Services\Sms\SmsParser;
use App\Services\Sms\SmsPreview;
use App\Services\Sms\SmsText;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\Sms\SmsCorpus;
use Tests\TestCase;

/**
 * SMS çözümleme (ADR 0021): sadeleştirme, tarayıcı, sınıflandırma, tutar ve
 * işyeri seçimi. Bütün SMS'ler uydurmadır.
 */
class SmsParserTest extends TestCase
{
    private function parse(string $sms): SmsParse
    {
        return (new SmsParser)->parse(SmsText::normalize($sms));
    }

    /**
     * Külliyattaki alan başına doğruluk (ADR 0021'deki ölçüt): tutar %98,
     * sınıf %95, tarih %95, işyeri %85. Külliyat çözümleyiciyle aynı elden
     * çıktığı için gerçek SMS doğruluğunu göstermez; gerilemeyi yakalar.
     */
    public function test_corpus_accuracy_meets_targets(): void
    {
        $cases = SmsCorpus::all();
        $this->assertGreaterThanOrEqual(120, count($cases));
        $hits = ['class' => 0, 'amount' => 0, 'date' => 0, 'merchant' => 0, 'merchant_total' => 0];
        foreach ($cases as $case) {
            $result = $this->parse($case['text']);
            $hits['class'] += (int) ($result->class === $case['class']);
            $amount = $result->amount();
            $hits['amount'] += (int) ($case['minor'] === null || ($amount !== null && $amount['minor'] === $case['minor'] && $amount['currency'] === $case['currency']));
            $hits['date'] += (int) ($result->date === $case['date']);
            if (in_array($case['class'], SmsParse::LEARNABLE, true)) {
                $hits['merchant_total']++;
                $hits['merchant'] += (int) ($result->merchant() === $case['merchant']);
            }
        }
        $n = count($cases);

        $this->assertGreaterThanOrEqual(0.98, $hits['amount'] / $n, 'tutar');
        $this->assertGreaterThanOrEqual(0.95, $hits['class'] / $n, 'sınıf');
        $this->assertGreaterThanOrEqual(0.95, $hits['date'] / $n, 'tarih');
        $this->assertGreaterThanOrEqual(0.85, $hits['merchant'] / $hits['merchant_total'], 'işyeri');
    }

    /** @return array<string, array{0: string, 1: string, 2: int|null, 3: string|null, 4: string|null}> */
    public static function edgeCases(): array
    {
        // [sms, sınıf, kuruş, para birimi, işyeri]
        return [
            'bölünmez boşluk ve tam genişlik rakam' => ["Kartinizla\u{00A0}MIGROS isyerinde \u{FF11}\u{FF12}\u{FF13},45 TL harcama yapildi.", 'purchase', 12345, 'TRY', 'MIGROS'],
            'İngiliz yazımı tutar' => ['Kartinizla AMAZON.COM.TR isyerinde 1,234.56 TL harcama yapildi.', 'purchase', 123456, 'TRY', 'AMAZON.COM.TR'],
            'simge önde' => ['Kartinizla BIM isyerinde ₺45,90 harcama yapildi.', 'purchase', 4590, 'TRY', 'BIM'],
            'para birimi önde' => ['Kartinizla OPET isyerinde TL 1.234,56 tutarinda harcama yapildi.', 'purchase', 123456, 'TRY', 'OPET'],
            'bakiye önce, işlem sonra' => ['Bakiye 5.000,00 TL. MIGROS isyerinde 120,00 TL harcama yapildi.', 'purchase', 12000, 'TRY', 'MIGROS'],
            'ücret elenir' => ['Hesabinizdan AYSE KAYA adli kisiye islem ucreti 5,00 TL dahil 105,00 TL giden EFT yapildi.', 'outgoing', 10500, 'TRY', 'AYSE KAYA'],
            'hepsi küçük harf, ekli işyeri' => ["kartinizla migros'tan 45,90 tl harcama yapildi", 'purchase', 4590, 'TRY', 'migros'],
            'hepsi büyük harf, Türkçe İ' => ['MİGROS İŞYERİNDE 45,90 TL HARCAMA YAPILMIŞTIR', 'purchase', 4590, 'TRY', 'MİGROS'],
            'alt bilgideki RET kelimesi iptal sayılmaz' => ['MIGROS isyerinde 45,90 TL harcama yapildi. Iptal icin RET yaz 3340', 'purchase', 4590, 'TRY', 'MIGROS'],
            'Sayın sonrası ad işyeri olmaz' => ['Sayin AYSE KAYA, kartinizla BIM BIRLESIK isyerinde 45,90 TL harcama yapildi.', 'purchase', 4590, 'TRY', 'BIM BIRLESIK'],
            'para birimi yok: TL varsayılır' => ['MIGROS isyerinde 45,90 harcama yapildi', 'purchase', 4590, 'TRY', 'MIGROS'],
            'TL ekli' => ["Hesabiniza 45,90 TL'lik FAST yatirildi. Gonderen MEHMET DEMIR", 'incoming', 4590, 'TRY', 'MEHMET DEMIR'],
            'ödeme aracısı ayracı' => ["GOOGLE *YOUTUBE'dan 79,99 TL harcama yapildi.", 'purchase', 7999, 'TRY', 'GOOGLE *YOUTUBE'],
            'gelen havale, karışık harf' => ["Ahmet Yilmaz'dan hesabiniza 2.500,00 TL gelen havale.", 'incoming', 250000, 'TRY', 'Ahmet Yilmaz'],
            'euro' => ['Kartinizla ZALANDO isyerinde 59,95 EUR harcama yapildi.', 'purchase', 5995, 'EUR', 'ZALANDO'],
            'doğrulama kodu her şeyi ezer' => ['MIGROS 45,90 TL harcama icin 3D Secure sifreniz 123456', 'otp', null, null, null],
            'reddedilen' => ['MIGROS 45,90 TL harcama basarisiz.', 'declined', null, null, null],
            'anlamsız metin' => ['merhaba nasilsin yarin goruselim', 'unknown', null, null, null],
        ];
    }

    #[DataProvider('edgeCases')]
    public function test_edge_cases(string $sms, string $class, ?int $minor, ?string $currency, ?string $merchant): void
    {
        $result = $this->parse($sms);

        $this->assertSame($class, $result->class);
        if ($minor !== null) {
            $this->assertSame($minor, $result->amount()['minor'] ?? null);
            $this->assertSame($currency, $result->amount()['currency'] ?? null);
        }
        if ($merchant !== null) {
            $this->assertSame($merchant, $result->merchant());
        }
    }

    public function test_verbs_are_not_merchant_candidates(): void
    {
        $result = $this->parse('Hesabiniza 07.12.2026 tarihinde AHMET YILMAZ tarafindan 2.500,00 TL gelmistir. Aciklama: KIRA');

        $this->assertSame('incoming', $result->class);
        $this->assertSame(['AHMET YILMAZ', 'KIRA'], array_column($result->groups, 'text'));
    }

    public function test_card_formats(): void
    {
        $this->assertSame('1234', $this->parse('5528 **** **** 1234 kartinizla MIGROS 45,90 TL harcama')->last4);
        $this->assertSame('1234', $this->parse('****1234 kartinizla MIGROS 45,90 TL harcama')->last4);
        $this->assertSame('1234', $this->parse('Kart: XXXX-XXXX-1234 ile MIGROS 45,90 TL harcama')->last4);
        $this->assertSame('1234', $this->parse('Kart XXXX1234 ile MIGROS 45,90 TL harcama')->last4);
        $this->assertSame('1234', $this->parse('1234 ile biten kartinizla MIGROS 45,90 TL harcama')->last4);
        // Kart numarası başı tutar ya da işyeri sayılmaz.
        $this->assertSame('MIGROS', $this->parse('5528 **** 1234 kartinizla MIGROS 45,90 TL harcama')->merchant());
    }

    public function test_dates_and_times(): void
    {
        $this->assertSame([12, 3, 2026], $this->parse('12.03.2026-14:35 MIGROS 45,90 TL harcama')->date);
        $this->assertSame([12, 3, 2026], $this->parse('12/03/26 MIGROS 45,90 TL harcama')->date);
        $this->assertSame([12, 3, null], $this->parse('12.03 tarihinde MIGROS 45,90 TL harcama')->date);
        // Geçersiz tarih tarih sayılmaz.
        $this->assertNull($this->parse('31.02.2026 MIGROS 45,90 TL harcama')->date);
        // Saat işyeri adına karışmaz ("14:35'te").
        $this->assertSame('MIGROS', $this->parse("12.03.2026 14:35'te MIGROS 45,90 TL harcama")->merchant());
    }

    public function test_installments(): void
    {
        $this->assertSame(6, $this->parse('MIGROS 600,00 TL 6 taksitli harcama')->installments);
        $this->assertSame(6, $this->parse('MIGROS 600,00 TL harcama, taksit sayisi: 6')->installments);
        $this->assertNull($this->parse('MIGROS 600,00 TL tek cekim harcama')->installments);
        // 2–36 dışındaki sayı taksit değildir.
        $this->assertNull($this->parse('MIGROS 600,00 TL 48 taksitli harcama')->installments);
        // Taksit sayısı işyeri adına karışmaz.
        $this->assertSame('SHELL', $this->parse('SHELL 3 taksitli 600,00 TL harcama')->merchant());
    }

    /** @return array<string, array{0: string, 1: int|null, 2: bool}> */
    public static function amounts(): array
    {
        return [
            'Türk yazımı' => ['1.234,56', 123456, false],
            'İngiliz yazımı' => ['1,234.56', 123456, false],
            'milyon' => ['1.234.567,89', 123456789, false],
            'tek ondalık' => ['12,5', 1250, false],
            'tam sayı' => ['45', 4500, false],
            'tek binlik belirsiz' => ['1.234', 123400, true],
            'iki binlik belirsiz değil' => ['1.234.567', 123456700, false],
            'karışık ayırıcı' => ['1.23,4', null, false],
            'bozuk grup' => ['12.34.56', null, false],
            'bir milyardan büyük' => ['1.000.000.000,00', null, false],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amount_formats(string $raw, ?int $minor, bool $ambiguous): void
    {
        [$parsed, $isAmbiguous] = SmsLexer::amount($raw);

        $this->assertSame($minor, $parsed);
        if ($minor !== null) {
            $this->assertSame($ambiguous, $isAmbiguous);
        }
    }

    public function test_normalization_rejects_bad_input(): void
    {
        foreach (["\xC3\x28 bozuk", "MIGROS\x07 45 TL", str_repeat('a', SmsText::MAX_LENGTH + 1), "  \u{200B} "] as $bad) {
            try {
                SmsText::normalize($bad);
                $this->fail('Reddedilmeliydi.');
            } catch (InvalidSms $e) {
                $this->assertContains($e->reason, [InvalidSms::INVALID_TEXT, InvalidSms::TOO_LONG, InvalidSms::EMPTY]);
                // İstisna mesajı SMS içeriği taşımaz.
                $this->assertStringNotContainsString('MIGROS', $e->getMessage());
            }
        }
        // Satır sonu ve sekme boşluğa döner; çok parçalı SMS tek metin olur.
        $this->assertSame('MIGROS 45 TL harcama', SmsText::normalize("MIGROS\r\n45 TL\tharcama"));
    }

    public function test_shape_ignores_variable_content(): void
    {
        $a = $this->parse('Sayin AHMET YILMAZ, ****1234 kartinizla 12.03.2026 MIGROS KADIKOY isyerinde 1.234,56 TL harcama yapildi.');
        $b = $this->parse('Sayin AYSE KAYA, ****9876 kartinizla 01.11.2026 SHELL isyerinde 45,90 TL harcama yapildi.');
        $c = $this->parse('Hesabiniza 45,90 TL maas yatirildi.');

        $this->assertSame($a->shape, $b->shape);
        $this->assertNotSame($a->shape, $c->shape);
        // Kalıpta ad, işyeri, tutar ve kart numarası yer almaz.
        foreach (['ahmet', 'migros', '1234', '1.234'] as $secret) {
            $this->assertStringNotContainsString($secret, mb_strtolower($a->shape));
        }
    }

    public function test_year_less_date_resolves_to_the_latest_past_date(): void
    {
        $today = CarbonImmutable::create(2026, 1, 3, 0, 0, 0, 'Europe/Istanbul');

        // 28 Aralık: geçen yıl.
        $this->assertSame(['2025-12-28', false], SmsPreview::resolveDate([28, 12, null], $today));
        // Yarın kabul edilir (saat dilimi payı), daha sonrası geçen yıla gider.
        $this->assertSame(['2026-01-04', false], SmsPreview::resolveDate([4, 1, null], $today));
        $this->assertSame(['2025-01-05', false], SmsPreview::resolveDate([5, 1, null], $today));
        // Yıllı gelecek tarih ve tarihsiz SMS: bugün, tahmin işaretiyle.
        $this->assertSame(['2026-01-03', true], SmsPreview::resolveDate([5, 6, 2026], $today));
        $this->assertSame(['2026-01-03', true], SmsPreview::resolveDate(null, $today));
        // 29 Şubat, artık yıl olmayan yılda atlanır.
        $leap = CarbonImmutable::create(2029, 1, 1, 0, 0, 0, 'Europe/Istanbul');
        $this->assertSame(['2028-02-29', false], SmsPreview::resolveDate([29, 2, null], $leap));
    }

    /**
     * Rastgele girdi: hiçbir girdi istisna atmaz ve süre doğrusal kalır.
     * Kötü niyetli kalıplar (uzun rakam/ayırıcı dizileri, maske, kesme işareti)
     * en uzun SMS boyunda denenir.
     */
    public function test_random_and_hostile_input_never_throws_and_stays_fast(): void
    {
        mt_srand(20261208);
        $alphabet = mb_str_split("0123456789.,:/-*'xX₺\$€ aAşŞıİğĞüÜöÖçÇTLtaksitharcamaiptal");
        $inputs = [];
        for ($i = 0; $i < 300; $i++) {
            $length = mt_rand(1, SmsText::MAX_LENGTH);
            $text = '';
            for ($k = 0; $k < $length; $k++) {
                $text .= $alphabet[mt_rand(0, count($alphabet) - 1)];
            }
            $inputs[] = $text;
        }
        $max = SmsText::MAX_LENGTH;
        $inputs[] = str_repeat('1.', intdiv($max, 2));
        $inputs[] = str_repeat('1:', intdiv($max, 2));
        $inputs[] = str_repeat('x', $max);
        $inputs[] = str_repeat('x-', intdiv($max, 2));
        $inputs[] = str_repeat('*', $max);
        $inputs[] = str_repeat("a'", intdiv($max, 2));
        $inputs[] = str_repeat('9', $max);
        $inputs[] = str_repeat('harcama ', intdiv($max, 8));
        $inputs[] = str_repeat('1 TL ', intdiv($max, 5));
        $inputs[] = str_repeat('Sayin ', intdiv($max, 6));
        $inputs[] = str_repeat('A&', intdiv($max, 2));

        $parser = new SmsParser;
        $start = hrtime(true);
        foreach ($inputs as $input) {
            try {
                $text = SmsText::normalize($input);
            } catch (InvalidSms) {
                continue;
            }
            $result = $parser->parse($text);
            $this->assertNotSame('', $result->class);
        }
        $ms = (hrtime(true) - $start) / 1e6;

        // ~310 SMS, çoğu en uzun boyda: CI'da bile birkaç yüz ms'yi geçmemeli.
        $this->assertLessThan(3000, $ms, "Rastgele girdi {$ms} ms sürdü.");
    }
}
