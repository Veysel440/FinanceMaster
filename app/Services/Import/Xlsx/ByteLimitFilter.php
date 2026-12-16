<?php

namespace App\Services\Import\Xlsx;

use php_user_filter;

/**
 * Okuma akışında açılan baytları sayar (ADR 0030). Sınıra gelince akışı
 * keser ve `cut` işaretini koyar: sıkıştırma bombası ne kadar büyük açılırsa
 * açılsın, sınırın ötesi ne açılır ne belleğe alınır.
 *
 * Parametre, okuyucuyla paylaşılan ByteBudget nesnesidir.
 */
final class ByteLimitFilter extends php_user_filter
{
    public const NAME = 'financemaster.byte-limit';

    public static function register(): void
    {
        if (! in_array(self::NAME, stream_get_filters(), true)) {
            stream_filter_register(self::NAME, self::class);
        }
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     * @param  int  $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        $state = $this->params;
        if (! $state instanceof ByteBudget) {
            return PSFS_ERR_FATAL;
        }
        while ($bucket = stream_bucket_make_writeable($in)) {
            $length = strlen($bucket->data);
            $consumed += $length;
            $left = $state->limit - $state->seen;
            if ($left <= 0) {
                $state->cut = true;

                // Akış durur: sıkıştırılmış verinin kalanı açılmaz.
                return PSFS_ERR_FATAL;
            }
            if ($length > $left) {
                $bucket->data = substr($bucket->data, 0, $left);
                $state->cut = true;
            }
            $state->seen += strlen($bucket->data);
            stream_bucket_append($out, $bucket);
        }

        return PSFS_PASS_ON;
    }
}
