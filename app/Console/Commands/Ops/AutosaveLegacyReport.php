<?php

namespace App\Console\Commands\Ops;

use App\Services\Planning\PaymentReminders;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0032 öncesinde ayrışmış otomatik birikim kayıtlarını listeler.
 * **Salt okunur**: salt okunur bir DB işleminde çalışır, hiçbir kaydı
 * düzeltmez, silmez ya da yeniden oluşturmaz. Finansal kayıt tahminle
 * düzeltilmez; liste kullanıcıyla ya da destekle elle incelemek içindir.
 *
 * Sınıflar:
 * - contribution_lost: para ayrılmış, geri alınmamış çalışmanın katkısı yok.
 *   Denetim kaydında aynı katkının silinmesi varsa "deleted_later".
 * - transfer_lost: çalışmanın transferi yok. Denetim kaydı transferin
 *   oluşturulup silindiğini gösteriyorsa "deleted_later"; iz yok ama plan
 *   bugün hesap seçiliyse "unknown". İkisi de yoksa çalışma transfersiz bir
 *   plandandır (normal); bu çalışmalar yalnızca sayılır.
 * - orphan_transfer: otomatik birikim açıklamalı ama hiçbir çalışmanın
 *   tutmadığı transfer (eski kodda hedef silinince geride kalan).
 * - orphan_contribution: "Otomatik birikim" notlu ama hiçbir çalışmanın
 *   tutmadığı katkı. Not kullanıcı tarafından da yazılmış olabilir.
 *
 * Göçten önce de sonra da çalışır (`reversed_at` yoksa geri alma yok sayılır).
 * Bulgu varsa çıkış kodu 1, yoksa 0.
 */
class AutosaveLegacyReport extends Command
{
    protected $signature = 'finance:autosave:legacy-report
        {--json : Sonucu JSON olarak yaz}';

    protected $description = 'Ayrışmış eski otomatik birikim kayıtlarını salt okunur listeler (ADR 0032)';

    private const TRANSFER_PREFIX = 'Otomatik birikim:';

    private const CONTRIBUTION_NOTE = 'Otomatik birikim';

    public function handle(): int
    {
        // Tutarlı tek görüntü ve yazma yasağı: salt okunur işlem, sonunda geri
        // alınır. Açık bir işlemin içinde (testler) özellik değiştirilemez.
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION READ ONLY');
        }
        DB::beginTransaction();
        try {
            [$findings, $withoutTransfer] = $this->scan();
        } finally {
            DB::rollBack();
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['findings' => $findings, 'runs_without_transfer' => $withoutTransfer], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } elseif ($findings === []) {
            $this->info("Ayrışmış kayıt yok. Transfersiz çalışma: {$withoutTransfer}.");
        } else {
            $this->table(
                ['Sınıf', 'Kanıt', 'Kullanıcı', 'Hedef', 'Çalışma', 'Ay', 'Kayıt', 'Tutar (kuruş)'],
                array_map(fn (array $f) => [$f['class'], $f['evidence'], $f['user_id'], $f['goal_id'] ?? '-', $f['run_id'] ?? '-', $f['period'] ?? '-', $f['record_id'] ?? '-', $f['amount_minor']], $findings),
            );
            $this->warn(count($findings)." ayrışmış kayıt. Hiçbiri değiştirilmedi. Transfersiz çalışma: {$withoutTransfer}.");
        }

        return $findings === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    private function scan(): array
    {
        $findings = [];
        $withoutTransfer = 0;
        $reversible = Schema::hasColumn('goal_autosave_runs', 'reversed_at');
        // Hesabı silinmiş transfer planı da transfer beklerdi (ADR 0045); sütun göçten önce yoktur.
        $moves = Schema::hasColumn('goal_autosaves', 'moves_money') ? ' OR p.moves_money = 1' : '';

        $runs = DB::table('goal_autosave_runs as r')
            ->join('goals as g', 'g.id', '=', 'r.goal_id')
            ->leftJoin('goal_autosaves as p', 'p.id', '=', 'r.goal_autosave_id')
            ->where('r.status', 'saved')
            ->when($reversible, fn ($q) => $q->whereNull('r.reversed_at'))
            ->where(fn ($q) => $q->whereNull('r.goal_contribution_id')->orWhereNull('r.transfer_id'))
            ->orderBy('r.id')
            ->select('r.id', 'r.goal_id', 'r.period', 'r.amount_minor', 'r.ran_on', 'r.goal_contribution_id', 'r.transfer_id', 'g.user_id', 'g.title',
                DB::raw("((p.from_account_id IS NOT NULL AND p.to_account_id IS NOT NULL){$moves}) as plan_moves"));
        // Bir denetim kaydı en çok bir çalışmaya eşlenir (katkılar "c" önekiyle).
        /** @var array<int|string, true> $claimed */
        $claimed = [];

        foreach ($runs->lazy(500) as $run) {
            $base = [
                'user_id' => (int) $run->user_id, 'goal_id' => (int) $run->goal_id, 'run_id' => (int) $run->id,
                'period' => $run->period, 'amount_minor' => (int) $run->amount_minor,
            ];
            $day = substr((string) $run->ran_on, 0, 10);

            if ($run->goal_contribution_id === null) {
                $deleted = $this->auditMatch($run->user_id, 'goal_contribution.deleted', 'before', fn (array $s, int $id) => ! isset($claimed["c{$id}"])
                    && (int) ($s['goal_id'] ?? 0) === (int) $run->goal_id
                    && (int) ($s['amount_minor'] ?? 0) === (int) $run->amount_minor && str_starts_with((string) ($s['date'] ?? ''), $day));
                if ($deleted !== null) {
                    $claimed["c{$deleted}"] = true;
                }
                $findings[] = $base + ['class' => 'contribution_lost', 'evidence' => $deleted !== null ? 'deleted_later' : 'unknown', 'record_id' => $deleted];
            }

            if ($run->transfer_id === null) {
                // Aynı gün, aynı tutar, otomatik birikim açıklaması; bugün başka bir
                // çalışmaya bağlı ya da önceden eşlenmiş transfer aday değildir.
                // Hedef başlığı tutan aday öncelikli (başlık sonradan değişmiş olabilir).
                $candidate = function (array $s, int $subject) use ($run, $day, &$claimed): bool {
                    return ! isset($claimed[$subject])
                        && (int) ($s['amount_minor'] ?? 0) === (int) $run->amount_minor
                        && str_starts_with((string) ($s['date'] ?? ''), $day)
                        && str_starts_with((string) ($s['description'] ?? ''), self::TRANSFER_PREFIX)
                        && ! DB::table('goal_autosave_runs')->where('transfer_id', $subject)->exists();
                };
                $titled = self::TRANSFER_PREFIX.' '.PaymentReminders::title((string) $run->title);
                $created = $this->auditMatch($run->user_id, 'transfer.created', 'after', fn (array $s, int $id) => $candidate($s, $id) && ($s['description'] ?? '') === $titled)
                    ?? $this->auditMatch($run->user_id, 'transfer.created', 'after', $candidate);
                if ($created === null) {
                    // İz yok. Plan bugün hesap seçiliyse transfer beklenirdi (plan
                    // sonradan değişmiş olabilir): belirsiz olarak listelenir.
                    if ($run->plan_moves) {
                        $findings[] = $base + ['class' => 'transfer_lost', 'evidence' => 'unknown', 'record_id' => null];
                    } else {
                        $withoutTransfer++;
                    }

                    continue;
                }
                $claimed[$created] = true;
                $deleted = DB::table('audit_logs')->where('action', 'transfer.deleted')->where('subject_id', $created)->exists();
                $findings[] = $base + ['class' => 'transfer_lost', 'evidence' => $deleted ? 'deleted_later' : 'unknown', 'record_id' => $created];
            }
        }

        $orphans = DB::table('transfers as t')
            ->where('t.description', 'like', self::TRANSFER_PREFIX.'%')
            ->whereNotExists(fn ($q) => $q->from('goal_autosave_runs as r')->whereColumn('r.transfer_id', 't.id'))
            ->orderBy('t.id')->select('t.id', 't.user_id', 't.amount_minor', 't.date');
        foreach ($orphans->lazy(500) as $t) {
            $findings[] = ['class' => 'orphan_transfer', 'evidence' => 'no_run', 'user_id' => (int) $t->user_id, 'goal_id' => null,
                'run_id' => null, 'period' => substr((string) $t->date, 0, 7), 'record_id' => (int) $t->id, 'amount_minor' => (int) $t->amount_minor];
        }

        $orphans = DB::table('goal_contributions as c')
            ->join('goals as g', 'g.id', '=', 'c.goal_id')
            ->where('c.note', self::CONTRIBUTION_NOTE)
            ->whereNotExists(fn ($q) => $q->from('goal_autosave_runs as r')->whereColumn('r.goal_contribution_id', 'c.id'))
            ->orderBy('c.id')->select('c.id', 'c.goal_id', 'g.user_id', 'c.amount_minor', 'c.date');
        foreach ($orphans->lazy(500) as $c) {
            $findings[] = ['class' => 'orphan_contribution', 'evidence' => 'no_run', 'user_id' => (int) $c->user_id, 'goal_id' => (int) $c->goal_id,
                'run_id' => null, 'period' => substr((string) $c->date, 0, 7), 'record_id' => (int) $c->id, 'amount_minor' => (int) $c->amount_minor];
        }

        return [$findings, $withoutTransfer];
    }

    /**
     * Kullanıcının denetim kayıtlarında koşula uyan ilk kaydın konusu (subject_id).
     *
     * @param  'before'|'after'  $side
     * @param  callable(array<string, mixed>, int): bool  $matches
     */
    private function auditMatch(int|string $userId, string $action, string $side, callable $matches): ?int
    {
        foreach (DB::table('audit_logs')->where('user_id', $userId)->where('action', $action)->orderBy('id')->lazy(500) as $row) {
            $snapshot = json_decode((string) $row->{$side}, true);
            if (is_array($snapshot) && $matches($snapshot, (int) $row->subject_id)) {
                return (int) $row->subject_id;
            }
        }

        return null;
    }
}
