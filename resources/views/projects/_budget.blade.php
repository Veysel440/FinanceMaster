{{-- Proje bütçesi (ADR 0068): harcanan / bütçe, doluluk çubuğu. $b: ProjectBudgets::of() satırı, $money: tutar biçimleyici. --}}
@php($over = $b['remaining'] < 0)
<p class="figures text-sm text-ink-2">
    <span class="font-semibold text-ink">{{ $money($b['spent']) }}</span> / {{ $money($b['budget']) }}
    <span class="text-ink-3">· {{ __($b['monthly'] ? 'projects.budget.thisMonth' : 'projects.budget.total') }} · {{ \App\View\MoneyFormatter::percent($b['percent'], app()->getLocale()) }}</span>
</p>
<x-ui.meter class="mt-1.5 h-2" role="progressbar" :percent="$b['percent']" :tone="$over ? 'bg-danger' : 'bg-accent'" :label="__('projects.budget.progress', ['name' => $project->name])" />
<p @class(['mt-1.5 text-sm', 'text-danger' => $over, 'text-ink-2' => ! $over])>{{ __($over ? 'projects.budget.over' : 'projects.budget.left', ['amount' => $money(abs($b['remaining']))]) }}</p>
