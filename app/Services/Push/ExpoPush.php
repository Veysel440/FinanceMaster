<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Expo'nun bildirim hizmeti (ADR 0083). Hata iletisine adres ve yanıt gövdesi yazılmaz. */
class ExpoPush
{
    /**
     * @param  list<array<string, mixed>>  $messages  En çok 100.
     * @return list<array{status: string, id?: string, details?: array{error?: string}}> İletilerle aynı sırada.
     */
    public function send(array $messages): array
    {
        $tickets = $this->post((string) config('push.send_url'), $messages);
        if (count($tickets) !== count($messages)) {
            throw new RuntimeException('Bildirim hizmetinin yanıtı eksik.');
        }

        return array_values($tickets);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array{status: string, details?: array{error?: string}}> Hazır olmayanlar yoktur.
     */
    public function receipts(array $ids): array
    {
        return $this->post((string) config('push.receipts_url'), ['ids' => $ids]);
    }

    /**
     * @param  array<array-key, mixed>  $body
     * @return array<array-key, mixed>
     */
    private function post(string $url, array $body): array
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout((int) config('push.timeout'))
                ->when(config('push.access_token'), fn ($http, $token) => $http->withToken($token))
                ->post($url, $body);
        } catch (Throwable $e) {
            throw new RuntimeException('Bildirim hizmeti yanıt vermedi ('.class_basename($e).').');
        }

        $data = $response->json('data');
        if (! $response->successful() || ! is_array($data)) {
            // Expo hata kodu (ör. PUSH_TOO_MANY_EXPERIENCE_IDS) kişisel bilgi içermez.
            $code = $response->json('errors.0.code');

            throw new RuntimeException('Bildirim hizmeti isteği reddetti: HTTP '.$response->status().(is_string($code) ? " ({$code})" : '').'.');
        }

        return $data;
    }
}
