<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Finansal kayıtların önceki/sonraki hâlini audit_logs tablosuna yazar.
 * Çağıran, yazmayı yaptığı DB::transaction içinde çağırmalıdır; böylece
 * değişiklik ile kaydı birlikte commit edilir ya da birlikte geri alınır.
 */
class AuditLogger
{
    /** Kayıtta tutulmayan teknik sütunlar. */
    private const IGNORED = ['created_at', 'updated_at'];

    /** @return array<string, mixed> */
    public function snapshot(Model $model): array
    {
        $attributes = array_diff_key($model->getAttributes(), array_flip(self::IGNORED));
        $casts = $model->getCasts();

        // Tarihler bellekte "2026-12-01 00:00:00", veritabanından "2026-12-01" gelebilir;
        // tek biçime getirilmezse değişmeyen tarih değişmiş görünür.
        foreach ($attributes as $key => $value) {
            $cast = explode(':', (string) ($casts[$key] ?? ''))[0]; // "date:Y-m-01" → "date"
            if ($value !== null && in_array($cast, ['date', 'datetime'], true)) {
                $attributes[$key] = $model->getAttribute($key)->format($cast === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
            }
        }

        return $attributes;
    }

    public function created(string $type, Model $model): AuditLog
    {
        return $this->write("{$type}.created", $type, $model, null, $this->snapshot($model));
    }

    /** @param  array<string, mixed>  $before */
    public function updated(string $type, Model $model, array $before, ?string $action = null): ?AuditLog
    {
        $after = $this->snapshot($model);

        // Yalnızca değişen alanlar saklanır; değişiklik yoksa kayıt da yok.
        $normalize = fn (array $values) => array_map(fn ($v) => (string) ($v ?? ''), $values);
        $changed = array_keys(array_diff_assoc($normalize($after), $normalize($before)));

        if ($changed === []) {
            return null;
        }

        return $this->write(
            $action ?? "{$type}.updated",
            $type,
            $model,
            array_intersect_key($before, array_flip($changed)),
            array_intersect_key($after, array_flip($changed)),
        );
    }

    /** @param  array<string, mixed>  $before */
    public function deleted(string $type, Model $model, array $before): AuditLog
    {
        return $this->write("{$type}.deleted", $type, $model, $before, null);
    }

    /**
     * Hesabın güvenliğiyle ilgili olaylar (parola, iki adımlı doğrulama).
     * Gizli değerler (parola, anahtar, kod) asla kayda yazılmaz.
     *
     * @param  array<string, mixed>|null  $after
     */
    public function account(User $user, string $action, ?array $after = null): AuditLog
    {
        return $this->write($action, 'user', $user, null, $after, $user->id);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function write(string $action, string $type, Model $model, ?array $before, ?array $after, ?int $userId = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => $userId ?? $model->getAttribute('user_id'),
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $model->getKey(),
            'before' => $before,
            'after' => $after,
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
