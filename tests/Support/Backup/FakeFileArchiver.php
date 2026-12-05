<?php

namespace Tests\Support\Backup;

use App\Services\Backup\Contracts\FileArchiver;
use Closure;

/** tar yerine geçer: "arşiv" sabit bir gzip içeriğidir. */
class FakeFileArchiver implements FileArchiver
{
    public const CONTENT = "profil-fotografi.jpg\n";

    public ?string $restored = null;

    public function archive(string $directory, Closure $onChunk): void
    {
        $onChunk((string) gzencode(self::CONTENT));
    }

    public function restore(iterable $archive, string $directory): string
    {
        $bytes = '';
        foreach ($archive as $chunk) {
            $bytes .= $chunk;
        }
        $this->restored = (string) gzdecode($bytes);

        return $directory.'.before-restore';
    }
}
