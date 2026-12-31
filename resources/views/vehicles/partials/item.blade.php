{{-- İzlenen bir araç (ADR 0089): son günler ve bağlı projedeki aylık maliyet. Az gün kalan ve geçen gün vurgulanır. --}}
@use('App\Models\Vehicle')
@php
    $current = Vehicle::currentMtv($today);
    $rows = $v->mtv ? ['mtv' => $v->nextMtv($today)] : [];
    foreach (array_keys(Vehicle::DATES) as $field) {
        $rows[$field] = $v->{$field};
    }
    $cost = $v->project ? $costs[$v->project->id] : [];
@endphp
<li id="arac-{{ $v->id }}" @if ($editing?->id === $v->id) aria-current="true" @endif @class(['scroll-mt-6 rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $v->id])>
    <h2 class="font-serif text-lg font-semibold break-words text-ink">{{ $v->name }}</h2>

    <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($rows as $key => $until)
            @php($left = $until === null ? null : (int) $today->diffInDays($until))
            <div>
                <dt class="text-xs text-ink-3">{{ __('vehicle.rows.'.$key) }}</dt>
                @if ($until === null)
                    <dd class="text-sm text-ink-3">{{ __('vehicle.noDate') }}</dd>
                @elseif ($left < 0)
                    <dd class="figures text-sm font-semibold text-danger">{{ __('vehicle.ended', ['date' => $day($until)]) }}</dd>
                @else
                    <dd @class(['figures text-sm', 'font-semibold text-accent' => $left <= 30, 'text-ink' => $left > 30])>{{ trans_choice('vehicle.left', $left, ['count' => $left]) }}<span class="block text-xs font-normal text-ink-3">{{ $day($until) }}@if ($key === 'mtv' && $v->mtv_minor !== null) · {{ $money($v->mtv_minor, 'TRY') }}@endif</span></dd>
                @endif
            </div>
        @endforeach
    </dl>

    @if ($v->mtv)
        @php($paid = $v->isMtvPaid($current))
        <form method="POST" action="{{ route('vehicles.mtv', $v->id) }}" class="mt-3 flex flex-wrap items-baseline gap-x-2 text-sm text-ink-2">
            @csrf @method('PUT')
            <input type="hidden" name="due" value="{{ $current->toDateString() }}">
            <input type="hidden" name="paid" value="{{ $paid ? 0 : 1 }}">
            @if ($paid)<span>{{ __('vehicle.mtv.paid', ['date' => $day($current)]) }}</span>@endif
            <x-ui.button variant="link">{{ __($paid ? 'vehicle.mtv.undo' : 'vehicle.mtv.pay') }}<span class="sr-only">: {{ $v->name }}</span></x-ui.button>
        </form>
    @endif

    <div class="mt-3 border-t border-rule pt-3 text-sm">
        <p class="text-xs text-ink-3">{{ __('vehicle.cost.title') }}</p>
        @if ($v->project === null)
            <p class="text-ink-2">{{ __('vehicle.cost.noProject') }}</p>
        @elseif ($cost === [])
            <p class="text-ink-2">{{ __('vehicle.cost.empty') }}</p>
        @else
            @foreach ($cost as $currency => $r)
                <p class="figures text-ink">
                    @if ($r['monthly'] === null)
                        {{ __('vehicle.cost.total', ['amount' => $money($r['net'], $currency)]) }} <span class="text-xs text-ink-3">{{ __('projects.show.noFullMonth') }}</span>
                    @else
                        {{ __('vehicle.cost.monthly', ['amount' => $money($r['monthly'], $currency)]) }} <span class="text-xs text-ink-3">{{ trans_choice('projects.show.averaged', $r['averaged'], ['count' => $r['averaged']]) }}</span>
                    @endif
                </p>
            @endforeach
        @endif
        @if ($v->project)
            <p class="mt-1 text-xs"><a href="{{ route('projects.show', $v->project->id) }}" class="break-words text-accent underline underline-offset-2">{{ __('vehicle.cost.project', ['name' => $v->project->name]) }}</a></p>
        @endif
    </div>

    @include('vehicles.partials.fuel')

    <div class="mt-3 flex flex-wrap items-center gap-2">
        <x-ui.button variant="link" :href="route('vehicles.index', ['duzenle' => $v->id]).'#arac-baslik'">{{ __('vehicle.edit') }}<span class="sr-only">: {{ $v->name }}</span></x-ui.button>
        <form method="POST" action="{{ route('vehicles.close', $v->id) }}">
            @csrf @method('PUT')
            <input type="hidden" name="closed" value="1">
            <x-ui.button variant="link">{{ __('vehicle.close') }}<span class="sr-only">: {{ $v->name }}</span></x-ui.button>
        </form>
        @include('vehicles.partials.delete')
    </div>
</li>
