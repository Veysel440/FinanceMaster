{{-- Kalan taksitler tablosu. Telefonda anapara ve faiz payı tutarın altına iner. --}}
<table class="figures w-full text-xs sm:text-sm">
    <caption class="sr-only">{{ __('debts.schedule.caption') }}</caption>
    <thead>
        <tr class="text-right text-xs text-ink-3">
            <th scope="col" class="py-2 text-left font-medium">{{ __('debts.schedule.date') }}</th>
            <th scope="col" class="py-2 pl-2 font-medium">{{ __('debts.schedule.amount') }}</th>
            <th scope="col" class="py-2 pl-2 font-medium max-sm:hidden">{{ __('debts.schedule.principal') }}</th>
            <th scope="col" class="py-2 pl-2 font-medium max-sm:hidden">{{ __('debts.schedule.interest') }}</th>
            <th scope="col" class="py-2 pl-2 font-medium">{{ __('debts.schedule.left') }}</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-rule border-t border-rule">
        @foreach ($rows as $row)
            <tr class="text-right whitespace-nowrap text-ink-2">
                <th scope="row" class="py-1.5 text-left font-normal"><span class="mr-2 inline-block w-6 text-ink-3">{{ $row['number'] }}</span>{{ $date($row['date'], 'j M y') }}</th>
                <td class="py-1.5 pl-2 text-ink">{{ $money($row['amount']) }}</td>
                <td class="py-1.5 pl-2 max-sm:hidden">{{ $money($row['principal']) }}</td>
                <td class="py-1.5 pl-2 max-sm:hidden">{{ $money($row['interest']) }}</td>
                <td class="py-1.5 pl-2">{{ $money($row['left']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
