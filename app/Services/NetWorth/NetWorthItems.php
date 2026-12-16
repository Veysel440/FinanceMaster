<?php

namespace App\Services\NetWorth;

use App\Models\NetWorthItem;
use App\Models\NetWorthValue;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elle izlenen varlık ve borçların kaydı (ADR 0036). Sayı sınırları kullanıcı
 * ya da kalem satırı kilitlenerek denetlenir; her değişiklik denetim kaydına girer.
 */
final class NetWorthItems
{
    public function __construct(private AuditLogger $audit) {}

    /** @param  array{name: string, kind: ItemKind|string, currency: string}  $data */
    public function create(int $userId, array $data, string $day, int $minor): NetWorthItem
    {
        return DB::transaction(function () use ($userId, $data, $day, $minor) {
            User::whereKey($userId)->lockForUpdate()->first();
            if (NetWorthItem::where('user_id', $userId)->count() >= NetWorthItem::MAX_PER_USER) {
                throw ValidationException::withMessages(['name' => __('networth.limit.items', ['max' => NetWorthItem::MAX_PER_USER])]);
            }
            $item = NetWorthItem::create([...$data, 'user_id' => $userId]);
            $this->audit->created('net_worth_item', $item);
            $this->write($item, $day, $minor);

            return $item;
        });
    }

    /** O günün değerini yazar; aynı günün değeri varsa üstüne yazılır. */
    public function setValue(NetWorthItem $item, string $day, int $minor): void
    {
        DB::transaction(fn () => $this->write(NetWorthItem::whereKey($item->id)->lockForUpdate()->firstOrFail(), $day, $minor));
    }

    /** @param  array{name: string, closed_on: string|null}  $data */
    public function update(NetWorthItem $item, array $data): void
    {
        DB::transaction(function () use ($item, $data) {
            $locked = NetWorthItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);
            $locked->update($data);
            $this->audit->updated('net_worth_item', $locked, $before);
        });
    }

    public function delete(NetWorthItem $item): void
    {
        DB::transaction(function () use ($item) {
            $before = $this->audit->snapshot($item);
            $item->delete();
            $this->audit->deleted('net_worth_item', $item, $before);
        });
    }

    /** Kalemin en az bir değeri kalır; tamamı gidecekse kalem silinir. */
    public function deleteValue(NetWorthItem $item, int $valueId): bool
    {
        return DB::transaction(function () use ($item, $valueId) {
            $locked = NetWorthItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $value = NetWorthValue::where('net_worth_item_id', $locked->id)->whereKey($valueId)->first();
            if ($value === null) {
                return false;
            }
            if (NetWorthValue::where('net_worth_item_id', $locked->id)->count() === 1) {
                throw ValidationException::withMessages(['form' => __('networth.limit.lastValue')]);
            }
            $before = $this->audit->snapshot($value);
            $value->delete();
            $this->audit->deleted('net_worth_value', $value, $before, (int) $locked->user_id);

            return true;
        });
    }

    /** Açık DB işleminde, kilitli kaleme yazar. */
    private function write(NetWorthItem $item, string $day, int $minor): void
    {
        $value = NetWorthValue::where('net_worth_item_id', $item->id)->where('valued_on', $day)->first();
        if ($value !== null) {
            $before = $this->audit->snapshot($value);
            $value->update(['amount_minor' => $minor]);
            $this->audit->updated('net_worth_value', $value, $before, userId: (int) $item->user_id);

            return;
        }
        if (NetWorthValue::where('net_worth_item_id', $item->id)->count() >= NetWorthItem::MAX_VALUES) {
            throw ValidationException::withMessages(['amount' => __('networth.limit.values', ['max' => NetWorthItem::MAX_VALUES])]);
        }
        $value = NetWorthValue::create(['net_worth_item_id' => $item->id, 'valued_on' => $day, 'amount_minor' => $minor]);
        $this->audit->created('net_worth_value', $value, (int) $item->user_id);
    }
}
