<?php

namespace App\Services\Auth;

/**
 * RFC 6238 zaman tabanlı tek kullanımlık parola (TOTP): HMAC-SHA1, 30 saniyelik
 * adım, 6 hane. Google Authenticator, Microsoft Authenticator, 1Password,
 * Aegis gibi bütün yaygın uygulamalarla uyumludur.
 *
 * Bağımlılık eklememek için burada yazıldı; doğruluğu RFC 6238 test
 * vektörleriyle sınanır (tests/Unit/TotpTest.php).
 */
class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    /** Saat kaymasına karşı önceki ve sonraki adım da kabul edilir (±30 sn). */
    public const WINDOW = 1;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 bit rastgele gizli anahtar, Base32 (32 karakter). */
    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    public function step(?int $timestamp = null): int
    {
        // now(): testlerde Carbon ile zaman ilerletilebilsin.
        return intdiv($timestamp ?? now()->getTimestamp(), self::PERIOD);
    }

    /** Verilen adımın kodu (başındaki sıfırlarla, 6 hane). */
    public function codeAt(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), $this->base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Kod geçerliyse eşleşen adımı döndürür, değilse null. $afterStep verilirse
     * yalnızca ondan büyük adımlar kabul edilir: aynı kod ikinci kez kullanılamaz.
     */
    public function verify(string $secret, string $code, ?int $afterStep = null, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{'.self::DIGITS.'}$/', $code) !== 1) {
            return null;
        }

        $current = $this->step($timestamp);
        $matched = null;
        // Döngü erken bitmez: süre, kodun hangi adıma denk geldiğini sızdırmasın.
        for ($step = $current - self::WINDOW; $step <= $current + self::WINDOW; $step++) {
            if (hash_equals($this->codeAt($secret, $step), $code) && ($afterStep === null || $step > $afterStep)) {
                $matched = $step;
            }
        }

        return $matched;
    }

    /** Doğrulayıcı uygulamaların okuduğu otpauth:// adresi (karekodun içeriği). */
    public function uri(string $issuer, string $account, string $secret): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?'.http_build_query([
                'secret' => $secret,
                'issuer' => $issuer,
                'algorithm' => 'SHA1',
                'digits' => self::DIGITS,
                'period' => self::PERIOD,
            ], '', '&', PHP_QUERY_RFC3986);
    }

    public function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[\s=]+/', '', $secret) ?? '');
        $bits = '';
        foreach (str_split($secret) as $char) {
            $index = strpos(self::ALPHABET, $char);
            if ($index === false) {
                throw new \InvalidArgumentException('Geçersiz Base32 karakteri.');
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
