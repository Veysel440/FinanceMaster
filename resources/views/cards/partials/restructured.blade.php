{{-- Yapılandırma vadeleri. $terms: vade → Restructuring; $fits: verilirse o tutara sığan taksitler işaretlenir. --}}
<table class="figures mt-3 w-full text-sm">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead>
        <tr class="border-b border-rule text-left text-xs text-ink-3">
            <th scope="col" class="py-1.5 pr-3 font-medium">{{ __('cards.payoff.restructureTerm') }}</th>
            <th scope="col" class="py-1.5 pr-3 text-right font-medium">{{ __('cards.payoff.restructureMonthly') }}</th>
            <th scope="col" class="py-1.5 text-right font-medium">{{ __('cards.payoff.restructureExtra') }}</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-rule">
        @foreach ($terms as $months => $term)
            <tr>
                <th scope="row" class="py-1.5 pr-3 text-left font-normal text-ink">{{ __('cards.payoff.restructureMonths', ['count' => $months]) }}</th>
                <td class="py-1.5 pr-3 text-right text-ink">
                    {{ $money($term->installment) }}
                    @if ($fits !== null && $term->installment <= $fits)<span class="block text-xs text-ink-3">{{ __('cards.payoff.restructureFits') }}</span>@endif
                </td>
                <td class="py-1.5 text-right text-ink-2">{{ $money($term->extra) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
