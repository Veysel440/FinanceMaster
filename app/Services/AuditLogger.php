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
    /** Kayıtta tutulmayan teknik ve üretilmiş sütunlar. */
    private const IGNORED = ['created_at', 'updated_at', 'budget_alert_level', 'budget_alert_month', 'received_minor', 'received_currency'];

    /** @return array<string, mixed> */
    public function snapshot(Model $model): array
    {
        $attributes = array_diff_key($model->getAttributes(), array_flip(self::IGNORED));
        $casts = $model->getCasts();

        // Tarihler bellekte "2026-12-01 00:00:00", veritabanından "2026-12-01" gelebilir;
        // tek biçime getirilmezse değişmeyen tarih değişmiş görünür.
        foreach ($attributes as $key => $value) {
            // "date:Y-m-01" → "date"; "immutable_date" → "date".
            $cast = str_replace('immutable_', '', explode(':', (string) ($casts[$key] ?? ''))[0]);
            if ($value !== null && in_array($cast, ['date', 'datetime'], true)) {
                $attributes[$key] = $model->getAttribute($key)->format($cast === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
            }
        }

        return $attributes;
    }

    public function created(string $type, Model $model, ?int $userId = null): AuditLog
    {
        return $this->write("{$type}.created", $type, $model, null, $this->snapshot($model), $userId);
    }

    /**
     * `$userId`, kullanıcı sütunu olmayan alt kayıtlar (otomatik birikim
     * çalışması gibi) için sahibin kimliğidir.
     *
     * @param  array<string, mixed>  $before
     */
    public function updated(string $type, Model $model, array $before, ?string $action = null, ?int $userId = null): ?AuditLog
    {
        $diff = $this->diff($before, $this->snapshot($model));
        if ($diff === null) {
            return null;
        }

        return $this->write($action ?? "{$type}.updated", $type, $model, $diff[0], $diff[1], $userId);
    }

    /**
     * Toplu eklenen kayıtların "created" satırları, 500'lük parçalarla tek
     * sorguda. İçerik created() ile aynıdır: verilen görüntü, veritabanına
     * yazılan değerlerdir (model olayı çalışmadan eklenen satırlar için).
     *
     * @param  list<array<string, mixed>>  $snapshots  Her biri `id` ve `user_id` içerir.
     * @return int Yazılan satır sayısı.
     */
    public function createdMany(string $type, array $snapshots): int
    {
        $now = now();
        $requestId = app()->bound('request_id') ? app('request_id') : null;
        $ip = app()->runningInConsole() ? null : request()->ip();

        $rows = array_map(fn (array $after) => [
            'user_id' => $after['user_id'],
            'action' => "{$type}.created",
            'subject_type' => $type,
            'subject_id' => $after['id'],
            'before' => null,
            'after' => json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'request_id' => $requestId,
            'ip' => $ip,
            'created_at' => $now,
        ], $snapshots);
        foreach (array_chunk($rows, 500) as $chunk) {
            AuditLog::insert($chunk);
        }

        return count($rows);
    }

    /**
     * Çok sayıda kaydın güncellenmesini tek sorguda yazar (toplu işlemler).
     * Her kayıt için ayrı satır oluşur; içerik updated() ile aynıdır.
     *
     * @param  list<array{0: Model, 1: array<string, mixed>}>  $changes  [güncellenmiş model, önceki görüntü]
     * @return int Yazılan satır sayısı.
     */
    public function updatedMany(string $type, array $changes): int
    {
        $now = now();
        $requestId = app()->bound('request_id') ? app('request_id') : null;
        $ip = app()->runningInConsole() ? null : request()->ip();

        $rows = [];
        foreach ($changes as [$model, $before]) {
            $diff = $this->diff($before, $this->snapshot($model));
            if ($diff === null) {
                continue;
            }
            $rows[] = [
                'user_id' => $model->getAttribute('user_id'),
                'action' => "{$type}.updated",
                'subject_type' => $type,
                'subject_id' => $model->getKey(),
                'before' => json_encode($diff[0], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'after' => json_encode($diff[1], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'request_id' => $requestId,
                'ip' => $ip,
                'created_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            AuditLog::insert($chunk);
        }

        return count($rows);
    }

    /**
     * Yalnızca değişen alanlar saklanır; değişiklik yoksa null.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null
     */
    private function diff(array $before, array $after): ?array
    {
        $normalize = fn (array $values) => array_map(fn ($v) => (string) ($v ?? ''), $values);
        $changed = array_flip(array_keys(array_diff_assoc($normalize($after), $normalize($before))));

        return $changed === [] ? null : [array_intersect_key($before, $changed), array_intersect_key($after, $changed)];
    }

    /** @param  array<string, mixed>  $before */
    public function deleted(string $type, Model $model, array $before, ?int $userId = null): AuditLog
    {
        return $this->write("{$type}.deleted", $type, $model, $before, null, $userId);
    }

    /**
     * Modelin kendi sütunlarında olmayan değişiklik (işlem bölme payları gibi).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, string $type, Model $model, array $before, array $after, ?int $userId = null): AuditLog
    {
        return $this->write($action, $type, $model, $before, $after, $userId);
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
