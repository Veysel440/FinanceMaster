<?php

namespace Tests\Unit;

use App\Services\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 Ek B'deki SHA-1 anahtarı: ASCII "12345678901234567890". */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private Totp $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->totp = new Totp;
    }

    /** @return array<string, array{int, string}> */
    public static function rfcVectors(): array
    {
        return [
            '59' => [59, '94287082'],
            '1111111109' => [1111111109, '07081804'],
            '1111111111' => [1111111111, '14050471'],
            '1234567890' => [1234567890, '89005924'],
            '2000000000' => [2000000000, '69279037'],
            '20000000000' => [20000000000, '65353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_matches_rfc_6238_test_vectors(int $time, string $expected): void
    {
        $this->assertSame($expected, $this->totp->codeAt(self::RFC_SECRET, intdiv($time, 30), 8));
        // 6 haneli kod, 8 hanelinin son altı hanesidir.
        $this->assertSame(substr($expected, -6), $this->totp->codeAt(self::RFC_SECRET, intdiv($time, 30)));
    }

    public function test_base32_round_trip_and_rfc_secret(): void
    {
        $this->assertSame(self::RFC_SECRET, $this->totp->base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', $this->totp->base32Decode(strtolower(self::RFC_SECRET)));

        $bytes = random_bytes(20);
        $this->assertSame($bytes, $this->totp->base32Decode($this->totp->base32Encode($bytes)));
    }

    public function test_invalid_base32_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->totp->base32Decode('ABC1');
    }

    public function test_generated_secret_is_160_bits_and_unique(): void
    {
        $a = $this->totp->generateSecret();
        $b = $this->totp->generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $a);
        $this->assertSame(20, strlen($this->totp->base32Decode($a)));
        $this->assertNotSame($a, $b);
    }

    public function test_verify_accepts_adjacent_steps_only(): void
    {
        $secret = $this->totp->generateSecret();
        $now = 1_700_000_000;
        $step = intdiv($now, 30);

        $this->assertSame($step, $this->totp->verify($secret, $this->totp->codeAt($secret, $step), null, $now));
        $this->assertSame($step - 1, $this->totp->verify($secret, $this->totp->codeAt($secret, $step - 1), null, $now));
        $this->assertSame($step + 1, $this->totp->verify($secret, $this->totp->codeAt($secret, $step + 1), null, $now));
        $this->assertNull($this->totp->verify($secret, $this->totp->codeAt($secret, $step - 2), null, $now));
        $this->assertNull($this->totp->verify($secret, $this->totp->codeAt($secret, $step + 2), null, $now));
    }

    public function test_verify_rejects_already_used_steps(): void
    {
        $secret = $this->totp->generateSecret();
        $now = 1_700_000_000;
        $step = intdiv($now, 30);
        $code = $this->totp->codeAt($secret, $step);

        $this->assertNull($this->totp->verify($secret, $code, $step, $now));
        $this->assertNull($this->totp->verify($secret, $code, $step + 1, $now));
        $this->assertSame($step, $this->totp->verify($secret, $code, $step - 1, $now));
    }

    public function test_verify_rejects_malformed_codes(): void
    {
        $secret = $this->totp->generateSecret();
        $now = 1_700_000_000;
        $code = $this->totp->codeAt($secret, intdiv($now, 30));

        $this->assertSame(intdiv($now, 30), $this->totp->verify($secret, substr($code, 0, 3).' '.substr($code, 3), null, $now));
        foreach (['', '12345', '1234567', 'abcdef', $code.'0', '١٢٣٤٥٦'] as $bad) {
            $this->assertNull($this->totp->verify($secret, $bad, null, $now), "Kabul edilmemeli: {$bad}");
        }
    }

    public function test_uri_contains_issuer_account_and_secret(): void
    {
        $uri = $this->totp->uri('FinanceMaster', 'ayse@example.test', 'JBSWY3DPEHPK3PXP');

        $this->assertStringStartsWith('otpauth://totp/FinanceMaster:ayse%40example.test?', $uri);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $this->assertSame(['secret' => 'JBSWY3DPEHPK3PXP', 'issuer' => 'FinanceMaster', 'algorithm' => 'SHA1', 'digits' => '6', 'period' => '30'], $query);
    }
}
