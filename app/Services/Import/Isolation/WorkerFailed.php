<?php

namespace App\Services\Import\Isolation;

use RuntimeException;

/**
 * Yalıtılmış ayrıştırma süreci sonuç vermedi. İleti ve alanlar yalnızca
 * işletim bilgisi taşır: dosya içeriği, alt sürecin çıktısı ya da hata
 * metni burada yer almaz (günlüğe yazılabilir).
 */
final class WorkerFailed extends RuntimeException
{
    /** Gerçek süre sınırı aşıldı; süreç öldürüldü. */
    public const TIMEOUT = 'timeout';

    /** Bellek sınırına takıldı. */
    public const MEMORY = 'memory';

    /** Beklenmedik biçimde sonlandı (sinyal, ölümcül hata, sıfır olmayan çıkış). */
    public const CRASHED = 'crashed';

    /** Çıktı sınırı aşıldı; süreç öldürüldü. */
    public const OUTPUT_TOO_LARGE = 'output_too_large';

    /** Sunucu alt süreç başlatmaya izin vermiyor (proc_open kapalı, ADR 0033). */
    public const UNAVAILABLE = 'unavailable';

    /** Çıktı beklenen biçimde değil. */
    public const BAD_OUTPUT = 'bad_output';

    public function __construct(
        public readonly string $reason,
        public readonly ?int $exitCode = null,
        public readonly ?int $signal = null,
        public readonly int $milliseconds = 0,
    ) {
        parent::__construct("Ayrıştırma süreci başarısız: {$reason}");
    }

    /** @return array{reason: string, exit_code: int|null, signal: int|null, ms: int} */
    public function context(): array
    {
        return ['reason' => $this->reason, 'exit_code' => $this->exitCode, 'signal' => $this->signal, 'ms' => $this->milliseconds];
    }
}
