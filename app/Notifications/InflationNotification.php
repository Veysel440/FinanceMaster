<?php

namespace App\Notifications;

use App\Domain\Inflation\CpiGroup;
use Illuminate\Notifications\Notification;

/**
 * Yeni TÜFE açıklandı: kullanıcının kendi sepetiyle enflasyonu (ADR 0028).
 * Uygulama içi bildirim; aynı ay için kullanıcı başına bir kez.
 */
class InflationNotification extends Notification
{
    private const MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    /**
     * @param  string  $period  "2026-11"
     * @param  int  $months  Penceredeki ay sayısı (12 ya da daha az)
     */
    public function __construct(
        public readonly string $period,
        public readonly int $months,
        public readonly float $personal,
        public readonly float $official,
        public readonly ?string $topGroup,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $month = self::MONTHS[(int) substr($this->period, 5, 2) - 1];
        $span = $this->months >= 12 ? 'yıllık' : "son {$this->months} ayda";
        $body = "{$month} verisiyle senin sepetinde {$span} enflasyon %".self::percent($this->personal)
            .', resmî TÜFE %'.self::percent($this->official).'.';
        $group = $this->topGroup === null ? null : CpiGroup::tryFrom($this->topGroup);
        if ($group !== null && $group !== CpiGroup::General) {
            $body .= ' En çok etkileyen: '.$group->label().'.';
        }

        return [
            'title' => abs($this->personal - $this->official) < 0.05
                ? 'Enflasyonun resmî oranla aynı'
                : ($this->personal > $this->official ? 'Enflasyonun resmî orandan yüksek' : 'Enflasyonun resmî orandan düşük'),
            'body' => $body,
            'period' => $this->period,
            'personal' => round($this->personal, 2),
            'official' => round($this->official, 2),
            'url' => '/inflation',
        ];
    }

    /** 45.1234 → "45,1" */
    public static function percent(float $value): string
    {
        return number_format($value, 1, ',', '.');
    }
}
