{{-- Taksitli alışveriş satırı. Etkin planda erken kapama, iptal ve silme. --}}
@php
    $cur = $plan->currency;
    $schedule = $plan->schedule();
    $name = $plan->description ?: ($plan->category->name ?? '—');
    $isActive = $plan->status === \App\Models\InstallmentPlan::ACTIVE;
    $fmt = fn (int $m) => \App\View\MoneyFormatter::format($m, $cur, app()->getLocale(), \App\View\Privacy::enabled());
@endphp
<li class="px-3 py-2.5">
    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{{ $name }}</span>
        @unless ($isActive)<x-ui.tag>{{ __('cards.plan.status.'.$plan->status) }}</x-ui.tag>@endunless
        <span class="figures text-sm text-ink">{{ $fmt($plan->total->minor) }}</span>
    </div>
    <p class="figures mt-0.5 text-xs text-ink-3">
        {{ __('cards.plan.bought', ['date' => $plan->purchase_date->locale(app()->getLocale())->translatedFormat('j M Y')]) }}
        · {{ __('cards.plan.perMonth', ['amount' => $fmt($schedule->amount($plan->installment_count)->minor)]) }}
        · {{ __('cards.plan.progress', ['count' => $plan->installment_count, 'posted' => $plan->posted_count]) }}
        @if ($isActive && $plan->next_charge_on)
            · {{ __('cards.plan.next', ['date' => $plan->next_charge_on->locale(app()->getLocale())->translatedFormat('j M')]) }}
            · {{ __('cards.plan.remaining', ['amount' => $fmt($plan->remaining()->minor)]) }}
        @endif
    </p>
    <div class="mt-1.5 h-1 rounded-full bg-paper-2" aria-hidden="true">
        <span class="block h-full rounded-full bg-ink-3" style="width: {{ intdiv($plan->posted_count * 100, max(1, $plan->installment_count)) }}%"></span>
    </div>
    <div class="mt-2 flex flex-wrap gap-1">
        @if ($isActive)
            <form method="POST" action="{{ route('cards.plans.close', $plan->id) }}" x-data="confirmSubmit" data-confirm="{{ __('cards.confirm.close', ['name' => $name]) }}" x-on:submit="check">
                @csrf
                <button type="submit" class="rounded-[3px] px-2 py-1 text-xs text-ink-2 hover:bg-paper-2 hover:text-ink">{{ __('cards.plan.close') }}<span class="sr-only">: {{ $name }}</span></button>
            </form>
            <form method="POST" action="{{ route('cards.plans.cancel', $plan->id) }}" x-data="confirmSubmit" data-confirm="{{ __('cards.confirm.cancel', ['name' => $name]) }}" x-on:submit="check">
                @csrf
                <button type="submit" class="rounded-[3px] px-2 py-1 text-xs text-ink-2 hover:bg-paper-2 hover:text-ink">{{ __('cards.plan.cancel') }}<span class="sr-only">: {{ $name }}</span></button>
            </form>
        @endif
        <form method="POST" action="{{ route('cards.plans.destroy', $plan->id) }}" x-data="confirmSubmit" data-confirm="{{ __('cards.confirm.delete', ['name' => $name]) }}" x-on:submit="check">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-[3px] px-2 py-1 text-xs text-danger hover:bg-danger-wash">{{ __('cards.plan.delete') }}<span class="sr-only">: {{ $name }}</span></button>
        </form>
    </div>
</li>
