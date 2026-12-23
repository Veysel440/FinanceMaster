<?php

namespace App\Services\Planning\Scenarios;

use App\Models\EmergencyFundSetting;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\User;
use App\Services\Categorization\CategorySuggester;
use App\Services\Planning\CashflowForecast;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Senaryoların kaydı. Sayı sınırları kullanıcı/senaryo satırı kilitlenerek
 * denetlenir: eşzamanlı iki istek sınırı birlikte aşamaz.
 */
class Scenarios
{
    public const TEMPLATES = ['blank', 'purchase', 'loan', 'job_loss', 'raise', 'salary_cut', 'rent_increase', 'new_subscription', 'cancel_subscription', 'cut_spending', 'save_more', 'emergency_fund'];

    /** Şablonun oluşturulurken alabildiği değerler; formda yalnızca bunlar görünür. */
    public const TEMPLATE_FIELDS = [
        'purchase' => ['amount'], 'loan' => ['amount', 'months'], 'job_loss' => ['months'], 'raise' => ['percent'], 'salary_cut' => ['percent'],
        'rent_increase' => ['rule', 'percent'], 'new_subscription' => ['amount'], 'cancel_subscription' => ['rule'], 'cut_spending' => ['percent'],
        'save_more' => ['amount'], 'emergency_fund' => ['amount'],
    ];

    /** Verilmeyen değerin yerine geçen; form bu değerlerle açılır. */
    public const TEMPLATE_DEFAULTS = ['job_loss' => 3, 'raise' => 20, 'salary_cut' => 20, 'rent_increase' => 25, 'cut_spending' => 10];

    /** Kira şablonunun kural verilmediğinde aradığı adlar. */
    private const RENT_WORDS = ['kira', 'rent'];

    public function __construct(private CashflowForecast $forecast) {}

    /**
     * Aynı kullanıcının senaryolarını mevcut planla karşılaştırır; sonuç her
     * senaryonun `comparison` alanındadır. Tahmin bir kez çıkarılır. O birimde
     * tahmin yoksa (açık hesap ve borç kalmadı) null.
     *
     * @param  Collection<int, Scenario>  $scenarios
     * @return Collection<int, Scenario>
     */
    public function compare(int $userId, Collection $scenarios, int $months, CarbonImmutable $today): Collection
    {
        $days = (int) $today->diffInDays($today->addMonthsNoOverflow($months));
        $forecasts = array_column($this->forecast->forecast($userId, $days, $today, onlyRules: true), null, 'currency');

        return $scenarios->each(function (Scenario $s) use ($forecasts, $today) {
            $f = $forecasts[$s->currency] ?? null;
            $s->comparison = $f === null ? null : [
                'has_account' => $f['has_account'],
                'forecast' => $f,
                'plan' => [...ScenarioSimulator::outlook($f['points']), 'end_minor' => $f['end_minor']['expected'], 'points' => $f['points']],
                'result' => ScenarioSimulator::run($f, $s->adjustments, $today),
            ];
        });
    }

    /**
     * Yeni senaryo; şablon ilk değişikliği de ekler. Gelir şablonları en büyük
     * düzenli geliri kullanır. Gereken tutar ya da kural yoksa değişiklik eklenmez.
     *
     * @param  array{amount_minor?: int|null, percent?: int|null, months?: int|null, recurring_rule_id?: int|null}  $options
     */
    public function create(int $userId, string $name, string $currency, string $template, array $options = []): Scenario
    {
        return $this->insideLimit($userId, function () use ($userId, $name, $currency, $template, $options) {
            $scenario = Scenario::create(['user_id' => $userId, 'name' => $name, 'currency' => $currency]);
            $change = $this->firstChange($userId, $currency, $template, $options);
            if ($change !== null) {
                $scenario->adjustments()->create($change);
            }

            return $scenario;
        });
    }

    /** Şablonun ilk değişikliği eklenemediyse (tutar ya da kural verilmedi) formun açılacağı tür. */
    public static function templateKind(string $template): ?ChangeKind
    {
        return match ($template) {
            'purchase' => ChangeKind::OnceOut,
            'loan', 'new_subscription' => ChangeKind::MonthlyOut,
            'job_loss', 'cancel_subscription' => ChangeKind::RuleStop,
            'raise', 'salary_cut', 'rent_increase' => ChangeKind::RulePercent,
            'cut_spending' => ChangeKind::Spending,
            'save_more', 'emergency_fund' => ChangeKind::MonthlySave,
            default => null,
        };
    }

    /**
     * @param  array{amount_minor?: int|null, percent?: int|null, months?: int|null, recurring_rule_id?: int|null}  $options
     * @return array<string, mixed>|null
     */
    private function firstChange(int $userId, string $currency, string $template, array $options): ?array
    {
        $kind = self::templateKind($template);
        if ($kind === null) {
            return null;
        }
        $default = self::TEMPLATE_DEFAULTS[$template] ?? null;
        $change = ['kind' => $kind, 'label' => $template === 'emergency_fund' ? __('scenarios.template.emergency_fund.name') : null, 'starts_on' => BusinessDate::today()];
        if ($kind->needsAmount()) {
            $amount = $options['amount_minor'] ?? ($template === 'emergency_fund' ? EmergencyFundSetting::where('user_id', $userId)->where('currency', $currency)->value('monthly_minor') : null);

            return $amount ? [...$change, 'amount_minor' => (int) $amount, 'months' => $kind->isOnce() ? null : ($options['months'] ?? null)] : null;
        }
        if ($kind->needsPercent()) {
            $percent = $options['percent'] ?? $default;
            $change['percent'] = in_array($template, ['salary_cut', 'cut_spending'], true) ? -min(100, $percent) : $percent;
        }
        if ($kind->needsRule()) {
            $rules = $this->usableRules($userId, $currency)->with('category:id,name')->orderByDesc('amount_minor')->orderBy('id');
            $rule = match (true) {
                isset($options['recurring_rule_id']) => $rules->whereKey($options['recurring_rule_id'])->first(),
                in_array($template, ['job_loss', 'raise', 'salary_cut'], true) => $rules->where('type', 'income')->first(),
                $template === 'rent_increase' => $rules->where('type', 'expense')->get()->first(fn (RecurringRule $r) => array_intersect(explode(' ', CategorySuggester::normalize($r->description.' '.$r->category?->name)), self::RENT_WORDS) !== []),
                default => null,
            };
            if ($rule === null) {
                return null;
            }
            $change = [...$change, 'recurring_rule_id' => $rule->id, 'starts_on' => $rule->next_run_on];
        }

        return [...$change, 'months' => $options['months'] ?? ($template === 'job_loss' ? $default : null)];
    }

    public function copy(Scenario $scenario): Scenario
    {
        return $this->insideLimit($scenario->user_id, function () use ($scenario) {
            $name = __('scenarios.copyName', ['name' => $scenario->name]);
            $copy = Scenario::create(['user_id' => $scenario->user_id, 'name' => Str::limit($name, 80, ''), 'currency' => $scenario->currency]);
            $copy->adjustments()->createMany($scenario->adjustments->map(fn (ScenarioChange $c) => $c->only($c->getFillable()))->all());

            return $copy;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addChange(Scenario $scenario, array $data): ScenarioChange
    {
        return DB::transaction(function () use ($scenario, $data) {
            $locked = Scenario::whereKey($scenario->id)->lockForUpdate()->firstOrFail();
            if ($locked->adjustments()->count() >= Scenario::MAX_CHANGES) {
                throw ValidationException::withMessages(['kind' => __('scenarios.limit.changes', ['max' => Scenario::MAX_CHANGES])]);
            }

            return $locked->adjustments()->create($data);
        });
    }

    /**
     * Senaryoda değiştirilebilecek düzenli işlemler: sürmekte olanlar.
     *
     * @return Builder<RecurringRule>
     */
    public function usableRules(int $userId, string $currency): Builder
    {
        return RecurringRule::where('user_id', $userId)->where('currency', $currency)
            ->whereNull('paused_at')->whereNotNull('next_run_on')
            ->whereHas('account', fn ($q) => $q->whereNull('archived_at'));
    }

    /** @param  Closure(): Scenario  $make */
    private function insideLimit(int $userId, Closure $make): Scenario
    {
        return DB::transaction(function () use ($userId, $make) {
            User::whereKey($userId)->lockForUpdate()->first();
            if (Scenario::where('user_id', $userId)->count() >= Scenario::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('scenarios.limit.scenarios', ['max' => Scenario::MAX_PER_USER])]);
            }

            return $make();
        });
    }
}
