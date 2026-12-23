{{-- Para birimi seçimi (?birim=); tek birim varsa görünmez. --}}
@props(['currencies', 'current', 'route'])
@if (count($currencies) > 1)
    <nav aria-label="{{ __('cashflow.currency') }}" class="mb-6 inline-flex rounded-[3px] border border-rule-strong p-0.5">
        @foreach ($currencies as $c)
            <a href="{{ route($route, ['birim' => $c]) }}" @if ($c === $current) aria-current="page" @endif
                @class(['rounded-[3px] px-3 py-1.5 text-sm', 'bg-ink text-paper' => $c === $current, 'text-ink-2 hover:text-ink' => $c !== $current])>{{ $c }}</a>
        @endforeach
    </nav>
@endif
