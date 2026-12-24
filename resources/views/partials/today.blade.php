{{-- Genel bakışın üst bölümü (ADR 0065). Değerler TodaySummary'den gelir; hesaplanamayan yerde ne gerektiği yazar. --}}
@php
    $plan = $today['plan'];
    $fund = $today['fund'];
    $health = $today['health'];
    $day = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat('j F');
    $insightText = $today['insight'] ? \App\View\InsightText::for([$today['insight']], $masked)[$today['insight']->id] : null;
    $card = 'rounded-[4px] border border-rule bg-sheet p-4 text-sm';
    $link = 'font-medium text-accent underline underline-offset-2';
@endphp
<section aria-labelledby="bugun-baslik" class="mt-8">
    <div class="flex items-baseline justify-between gap-4">
        <h2 id="bugun-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('dashboard.today.title') }}</h2>
        @if ($plan['status'] === 'ok')<a href="{{ route('spending-plan.index') }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{{ __('common.nav.spendingPlan') }}<x-icon name="arrow-right" :size="14" /></a>@endif
    </div>
    @if ($plan['status'] === 'ok')
        <dl class="figures mt-3 grid grid-cols-2 gap-4 xl:grid-cols-4">
            <x-ui.stat :label="__('dashboard.today.usable')" :value="$money($plan['cash_minor'])" />
            <x-ui.stat :label="__($plan['source'] === 'period' ? 'dashboard.today.daysPeriod' : 'dashboard.today.days')" :value="$plan['days']" :note="$plan['payday'] ? $day($plan['payday']) : null" />
            <x-ui.stat :label="__('dashboard.today.daily')" :value="$money($plan['daily_minor'])" :tone="$plan['critical_on'] ? 'danger' : 'accent'" :note="$plan['critical_on'] ? __('dashboard.today.critical', ['date' => $day($plan['critical_on'])]) : null" />
            <x-ui.stat :label="__('dashboard.today.next')" :value="$today['next'] ? $money($today['next']['amount_minor']) : '—'" :note="$today['next'] ? $day($today['next']['date']).' · '.$today['next']['title'] : __('dashboard.today.noPayment')" />
        </dl>
    @else
        <p class="mt-3 {{ $card }} text-ink-2">{{ __('dashboard.today.'.$plan['status']) }} <a href="{{ route($plan['status'] === 'no_account' ? 'accounts.index' : 'spending-plan.index') }}" class="{{ $link }}">{{ __('dashboard.today.'.$plan['status'].'_action') }}</a></p>
    @endif

    <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="{{ $card }}">
            <h3 class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('common.nav.financialHealth') }}</h3>
            @if ($health['score'] === null)
                <p class="mt-1 text-ink-2">{{ __('dashboard.today.healthMissing') }}</p>
            @else
                <p class="figures mt-1 font-serif text-2xl font-semibold text-ink">{{ $masked ? '•••' : $health['score'] }}<span class="text-sm text-ink-3"> / 100</span></p>
            @endif
            <a href="{{ route('financial-health.index') }}" class="{{ $link }}">{{ __('dashboard.today.healthAction') }}</a>
        </div>
        <div class="{{ $card }}">
            <h3 class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('common.nav.emergencyFund') }}</h3>
            @if ($fund['status'] === 'ok')
                <p class="figures mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($fund['fund_minor']) }}</p>
                <p class="text-ink-2">{{ $masked ? __('dashboard.today.fundMasked') : __('dashboard.today.fundCovers', ['months' => $fund['covered']['months'], 'days' => $fund['covered']['days']]) }}</p>
            @else
                <p class="mt-1 text-ink-2">{{ __('dashboard.today.fundMissing') }}</p>
            @endif
            <a href="{{ route('emergency-fund.index') }}" class="{{ $link }}">{{ __('dashboard.today.fundAction') }}</a>
        </div>
        <div class="{{ $card }}">
            <h3 class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('dashboard.today.insight') }}</h3>
            @if ($insightText)
                <p class="mt-1 font-medium break-words text-ink">{{ $insightText['title'] }}</p>
                <p class="line-clamp-2 text-ink-2">{{ $insightText['body'] }}</p>
            @else
                <p class="mt-1 text-ink-2">{{ __($today['insight_fresh'] ? 'dashboard.today.insightNone' : 'dashboard.today.insightStale') }}</p>
            @endif
            <a href="{{ route('insights.index') }}" class="{{ $link }}">{{ __('dashboard.today.insightAction') }}</a>
        </div>
    </div>
</section>
