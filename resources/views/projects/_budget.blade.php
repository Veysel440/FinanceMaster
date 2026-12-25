{{-- Proje bütçesi (ADR 0068): harcanan / bütçe, doluluk çubuğu. $b: ProjectBudgets::of() satırı, $money: tutar biçimleyici. --}}
@php($over = $b['remaining'] < 0)
<p class="figures text-sm text-ink-2">
    <span class="font-semibold text-ink">{{ $money($b['spent']) }}</span> / {{ $money($b['budget']) }}
    <span class="text-ink-3">· {{ __($b['monthly'] ? 'projects.budget.thisMonth' : 'projects.budget.total') }} · {{ \App\View\MoneyFormatter::percent($b['percent'], app()->getLocale()) }}</span>
</p>
<div class="mt-1.5 h-2 rounded-full bg-paper-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $b['percent']) }}" aria-label="{{ __('projects.budget.progress', ['name' => $project->name]) }}">
    <span @class(['block h-full rounded-full', 'bg-danger' => $over, 'bg-accent' => ! $over]) style="width: {{ min(100, $b['percent']) }}%"></span>
</div>
<p @class(['mt-1.5 text-sm', 'text-danger' => $over, 'text-ink-2' => ! $over])>{{ __($over ? 'projects.budget.over' : 'projects.budget.left', ['amount' => $money(abs($b['remaining']))]) }}</p>
