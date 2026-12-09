<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/** @mixin DatabaseNotification */
class NotificationResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => (string) ($this->data['title'] ?? ''),
            'body' => (string) ($this->data['body'] ?? ''),
            'read' => $this->read_at !== null,
            /** Bildirimin ilgili olduğu uygulama sayfası (ör. "/recurring#oneriler"); yoksa null. */
            'url' => self::internalPath($this->data['url'] ?? null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Yalnızca uygulama içi yol geçer: "/" ile başlar, "//" ya da "/\\" ile
     * başlamaz (başka siteye giden protokolsüz adres olurdu), boşluk ve kontrol
     * karakteri içermez. Eski ya da bozuk kayıttaki başka her değer null olur.
     */
    public static function internalPath(mixed $url): ?string
    {
        return is_string($url) && preg_match('@^/(?![/\\\\])[A-Za-z0-9\-._~/#?=&%]*$@D', $url) === 1 && strlen($url) <= 200 ? $url : null;
    }
}
