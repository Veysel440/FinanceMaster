<?php

namespace App\Services\Projects;

use App\Actions\Transactions\SyncReversals;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Projeleri yazar ve toplamlarını okur (ADR 0066). */
final class Projects
{
    private const ATTEMPTS = 3;

    /** Bir seferde listelenen ve bağlanan en fazla işlem. */
    public const LINK_LIMIT = 200;

    public function __construct(private AuditLogger $audit, private SyncReversals $reversals) {}

    /** @param  array{name: string, kind: string, starts_on: string|null, ends_on: string|null, budget_minor: int|null, budget_currency: string|null}  $data */
    public function create(int $userId, array $data): Project
    {
        return DB::transaction(function () use ($userId, $data) {
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            if (Project::where('user_id', $userId)->count() >= Project::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('projects.limit', ['max' => Project::MAX_PER_USER])]);
            }
            $project = Project::create([...$data, 'user_id' => $userId]);
            $this->audit->created('project', $project);

            return $project;
        }, self::ATTEMPTS);
    }

    /** @param  array{name: string, kind: string, starts_on: string|null, ends_on: string|null, budget_minor: int|null, budget_currency: string|null}  $data */
    public function update(Project $project, array $data): void
    {
        DB::transaction(function () use ($project, $data) {
            $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);
            $locked->fill($data);
            // Yeni bütçe yeni sayaçtır: eşikler baştan uyarır (ADR 0068).
            if ($locked->isDirty(['kind', 'budget_minor', 'budget_currency'])) {
                $locked->forceFill(['budget_alert_level' => 0, 'budget_alert_month' => null]);
            }
            $locked->save();
            $this->audit->updated('project', $locked, $before);
        }, self::ATTEMPTS);
    }

    /** İşlemler durur; yabancı anahtar yalnızca bağlarını kaldırır. */
    public function delete(Project $project): void
    {
        DB::transaction(function () use ($project) {
            $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->audit->deleted('project', $locked, $this->audit->snapshot($locked));
            $locked->delete();
        }, self::ATTEMPTS);
    }

    /**
     * İşlemleri projeye bağlar. Yalnızca projesi boş olanlar: bu arada başka
     * projeye bağlanan kayıt taşınmaz (ADR 0067).
     *
     * @param  list<int>  $ids
     * @return int Bağlanan sayı.
     */
    public function link(Project $project, array $ids): int
    {
        return DB::transaction(function () use ($project, $ids) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $changes = [];
            foreach (Transaction::whereIn('id', $ids)->where('user_id', $project->user_id)->orderBy('id')->lockForUpdate()->get() as $transaction) {
                // Ters kayıt tek başına bağlanmaz; asıl işlemi izler.
                if ($transaction->project_id !== null || $transaction->isReversal()) {
                    continue;
                }
                $before = $this->audit->snapshot($transaction);
                $changes[] = [$transaction->forceFill(['project_id' => $project->id]), $before];
            }
            Transaction::whereIn('id', array_map(fn (array $c) => $c[0]->id, $changes))->update(['project_id' => $project->id, 'updated_at' => now()]);
            $this->reversals->handle(array_map(fn (array $c) => (int) $c[0]->id, $changes));

            return $this->audit->updatedMany('transaction', $changes);
        }, self::ATTEMPTS);
    }

    /**
     * Kullanıcının bütün projelerinin toplamı, tek sorguyla. Para birimleri toplanmaz.
     *
     * @return array<int, array<string, array{spent: int, refunded: int, count: int}>> Proje => para birimi => toplam.
     */
    public static function totals(int $userId): array
    {
        // Kullanıcı projeden süzülür; toplam yalnızca dizinden okunur (transactions_project_cover_index).
        $rows = Transaction::query()->toBase()
            ->whereIn('project_id', Project::where('user_id', $userId)->select('id'))
            ->groupBy('project_id', 'currency', 'type')->orderBy('currency')
            ->selectRaw('project_id, currency, type, SUM(amount_minor) as total, COUNT(*) as items')->get();
        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->project_id][$row->currency] ??= ['spent' => 0, 'refunded' => 0, 'count' => 0];
            $totals[(int) $row->project_id][$row->currency][$row->type === 'income' ? 'refunded' : 'spent'] += (int) $row->total;
            $totals[(int) $row->project_id][$row->currency]['count'] += (int) $row->items;
        }

        return $totals;
    }
}
