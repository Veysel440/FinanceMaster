<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * OpenAPI belgesini üretir ve hata yanıtlarını API'nin gerçek zarfına bağlar.
 *
 * Scramble hataları Laravel'in varsayılan biçimiyle ({ message, errors }) belgeler;
 * bu API ise her hatada { message, code, errors?, request_id } döner (ApiExceptionRenderer).
 * Komut, 4xx/5xx yanıtlarının hepsini tek bir ApiError şemasına yönlendirir.
 *
 *   php artisan api:openapi            → docs/openapi.json yazar
 *   php artisan api:openapi --check    → belge güncel değilse hata verir (CI)
 */
class ExportOpenApi extends Command
{
    protected $signature = 'api:openapi {--path=docs/openapi.json} {--check : Dosyayı yazmadan güncel olup olmadığını denetle}';

    protected $description = 'OpenAPI belgesini docs/openapi.json olarak üretir';

    public function handle(): int
    {
        $tmp = tempnam(sys_get_temp_dir(), 'openapi');
        Artisan::call('scramble:export', ['--path' => $tmp]);
        $document = json_decode((string) file_get_contents($tmp), true);
        @unlink($tmp);

        if (! is_array($document)) {
            $this->error('Scramble geçerli bir OpenAPI belgesi üretmedi.');

            return self::FAILURE;
        }

        $broken = $this->undocumentedOperations($document);
        if ($broken !== []) {
            // Scramble bir isteği çözemezse belgeye hata metnini (yerel dosya yollarıyla) yazar;
            // böyle bir belge hem eksiktir hem de makineye göre değişir.
            $this->error('Şu uçların istek belgesi üretilemedi: '.implode(', ', $broken));

            return self::FAILURE;
        }

        $document = $this->withErrorEnvelope($this->withoutMessageTexts($document));
        $document['servers'] = [['url' => '/api/v1', 'description' => 'Bu sunucu']];

        $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        $path = base_path($this->option('path'));

        if ($this->option('check')) {
            $current = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : '';
            if ($current !== $json) {
                $this->error("{$this->option('path')} güncel değil. `php artisan api:openapi` çalıştırıp commitle.");

                return self::FAILURE;
            }
            $this->info('OpenAPI belgesi güncel.');

            return self::SUCCESS;
        }

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $json);
        $this->info("OpenAPI belgesi yazıldı: {$this->option('path')}");

        return self::SUCCESS;
    }

    /**
     * İletiler kullanıcının dilinde döner: Scramble'ın `message` alanına sabit değer
     * olarak yazdığı metin, belgeyi üreten makinenin dilini sözleşme gibi gösterirdi.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private function withoutMessageTexts(array $node): array
    {
        foreach ($node as $key => $value) {
            if ($key === 'message' && is_array($value) && ($value['type'] ?? null) === 'string') {
                unset($value['const'], $value['enum']);
            }
            $node[$key] = is_array($value) ? $this->withoutMessageTexts($value) : $value;
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    private function undocumentedOperations(array $document): array
    {
        $broken = [];
        foreach ($document['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (is_array($operation) && str_contains((string) ($operation['description'] ?? ''), 'Cannot generate')) {
                    $broken[] = $operation['operationId'] ?? strtoupper($method).' '.$path;
                }
            }
        }

        return $broken;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function withErrorEnvelope(array $document): array
    {
        $document['components']['schemas']['ApiError'] = [
            'type' => 'object',
            'title' => 'ApiError',
            'description' => 'Tüm hata yanıtlarının ortak zarfı.',
            'properties' => [
                'message' => ['type' => 'string', 'description' => 'Kullanıcıya gösterilebilir açıklama.'],
                'code' => [
                    'type' => 'string',
                    'description' => 'Makine için sabit hata anahtarı.',
                    'examples' => ['validation_failed', 'unauthenticated', 'forbidden', 'not_found', 'conflict', 'category_in_use', 'too_many_requests', 'server_error'],
                ],
                'errors' => [
                    'type' => 'object',
                    'description' => 'Yalnızca doğrulama hatalarında: alan → mesajlar.',
                    'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
                'request_id' => ['type' => 'string', 'description' => 'Günlük kayıtlarında aramak için istek kimliği (X-Request-Id).'],
            ],
            'required' => ['message', 'code'],
        ];

        $errorContent = ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiError']]];

        foreach ($document['components']['responses'] ?? [] as $name => $response) {
            $document['components']['responses'][$name]['content'] = $errorContent;
        }

        foreach ($document['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach ($operation['responses'] ?? [] as $status => $response) {
                    if ((int) $status >= 400 && ! isset($response['$ref'])) {
                        $document['paths'][$path][$method]['responses'][$status] = [
                            'description' => $response['description'] ?: 'Hata',
                            'content' => $errorContent,
                        ];
                    }
                }
            }
        }

        return $document;
    }
}
