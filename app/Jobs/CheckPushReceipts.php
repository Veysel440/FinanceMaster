<?php

namespace App\Jobs;

use App\Services\Push\ExpoPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Expo iletiyi kabul etse de telefonun kaydı düşmüş olabilir; bunu makbuz söyler (ADR 0083). */
class CheckPushReceipts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** @param  array<string, int>  $sent  Makbuz numarası => telefonun kaydı */
    public function __construct(public readonly array $sent) {}

    public function handle(ExpoPush $expo): void
    {
        foreach ($expo->receipts(array_keys($this->sent)) as $id => $receipt) {
            if (isset($this->sent[$id])) {
                SendPushNotification::settle($this->sent[$id], $receipt);
            }
        }
    }
}
