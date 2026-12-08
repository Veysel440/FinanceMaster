<?php

namespace App\Actions\Import;

use App\Models\ImportTemplate;
use App\Models\User;
use App\Services\Import\StatementParser;
use App\Services\Import\Templates\TemplateBook;

/**
 * İçe aktarmada kullanılan sütun eşlemesini öğrenir (ADR 0020). Aynı
 * parmak izli şablon varsa güncellenir; yoksa eklenir, kullanıcının şablon
 * sayısı dolduysa en uzun süredir kullanılmayanın yerini alır.
 *
 * Çağıran bir veritabanı işleminin içinde olmalıdır: kullanıcı satırı
 * kilitlenir, eşzamanlı iki içe aktarma sınırı aşamaz.
 */
class RememberImportTemplate
{
    /**
     * @param  list<string>  $headers
     * @param  array<string, int|null>  $columns  date_column, description_column, amount_column, debit_column, credit_column
     * @param  bool|null  $onCard  Şablonun öğrenildiği hesap kredi kartı mı; yön (invert) yalnızca aynı türde uygulanır.
     */
    public function handle(int $userId, array $headers, array $columns, bool $invert, ?string $name = null, ?bool $onCard = null): ?ImportTemplate
    {
        // Başlıksız dosyanın uydurma ya da veri gibi görünen başlıkları
        // saklanmaz: ekstre satırı (kişisel veri) şablon olurdu.
        if (StatementParser::headersAreData($headers)) {
            return null;
        }
        $headers = array_map(fn (string $h) => mb_substr($h, 0, StatementParser::MAX_HEADER_LENGTH), $headers);
        $fingerprint = TemplateBook::fingerprint($headers);
        $mapping = TemplateBook::encode($headers, $columns);
        if ($fingerprint === null || $mapping === null) {
            return null;
        }

        User::whereKey($userId)->lockForUpdate()->first();

        $template = ImportTemplate::where('user_id', $userId)->where('fingerprint', $fingerprint)->first();
        if ($template === null) {
            $count = ImportTemplate::where('user_id', $userId)->count();
            if ($count >= ImportTemplate::MAX_PER_USER) {
                ImportTemplate::where('user_id', $userId)
                    ->orderByRaw('last_used_at IS NULL DESC')
                    ->orderBy('last_used_at')->orderBy('id')
                    ->limit($count - ImportTemplate::MAX_PER_USER + 1)
                    ->delete();
            }
            $template = new ImportTemplate;
            $template->forceFill(['user_id' => $userId, 'fingerprint' => $fingerprint, 'uses' => 0]);
        }

        $template->fill([
            'name' => $this->name($name, $template->name ?? null, $headers),
            'headers' => $headers,
            'mapping' => $mapping,
            'invert' => $invert,
        ]);
        $template->forceFill(['learned_on_card' => $onCard]);
        $template->forceFill(['uses' => $template->uses + 1, 'last_used_at' => now()]);
        $template->save();

        return $template;
    }

    /** Verilen ad, yoksa var olan ad, yoksa başlıklardan kısa bir ad ("Tarih · Açıklama · Tutar"). */
    private function name(?string $given, ?string $current, array $headers): string
    {
        $given = $given === null ? '' : trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $given));
        if ($given !== '') {
            return mb_substr($given, 0, 100);
        }
        if ($current !== null && $current !== '') {
            return $current;
        }

        $parts = array_slice(array_values(array_filter(array_map('trim', $headers), fn ($h) => $h !== '')), 0, 4);

        return mb_substr(implode(' · ', $parts), 0, 100) ?: 'Ekstre şablonu';
    }
}
