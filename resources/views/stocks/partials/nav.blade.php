{{-- Borsa bölümünün sayfaları (ADR 0097). --}}
<nav aria-label="{{ __('stocks.nav.label') }}" class="mb-4 flex flex-wrap gap-x-5 gap-y-2 text-sm">
    @foreach (['stocks' => 'stocks.index', 'start' => 'stocks.start', 'calc' => 'stocks.calc', 'days' => 'stocks.days', 'guide' => 'stocks.guide', 'terms' => 'stocks.terms'] as $key => $name)
        @php($here = request()->routeIs($name))
        <a href="{{ route($name) }}" @if ($here) aria-current="page" @endif @class(['underline-offset-4', 'font-semibold text-ink underline decoration-accent decoration-2' => $here, 'text-ink-2 hover:text-ink hover:underline' => ! $here])>{{ __('stocks.nav.'.$key) }}</a>
    @endforeach
</nav>
