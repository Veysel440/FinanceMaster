<?php

namespace App\Jobs;

use App\Actions\Auth\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Bağlantı kuyrukta hazırlanır: kayıtlı ve kayıtsız adresler için yanıt
 * süresi aynı kalır, süre farkından hesabın varlığı anlaşılmaz.
 */
class SendPasswordResetLink implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly string $email) {}

    public function handle(ResetPassword $reset): void
    {
        $reset->sendLink($this->email);
    }
}
