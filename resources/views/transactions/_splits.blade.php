{{--
    Kategorilere bölme (ADR 0038). Ana kategori yukarıda seçilir; burada yalnızca
    başka kategoriye ayrılan paylar yazılır, kalan ana kategoride durur. JavaScript
    olmadan boş satırlarla çalışır; JavaScript satır ekler ve kalanı gösterir.
--}}
@php
    $money = fn ($minor) => \App\View\MoneyInput::value((int) $minor);
    $stored = $tx ? $tx->splits->map(fn ($s) => ['category_id' => $s->category_id, 'amount' => $money($s->amount_minor)])->all() : [];
    $sent = old('splits');
    $rows = ! session()->hasOldInput() ? $stored : (is_array($sent) ? array_values(array_filter($sent, 'is_array')) : []);
    $rows = array_slice($rows, 0, \App\Actions\Transactions\SyncTransactionSplits::MAX);
    $filled = count($rows);
    // JavaScript yoksa da yeni pay yazılabilsin.
    $rows = array_pad($rows, min(\App\Actions\Transactions\SyncTransactionSplits::MAX, $filled + 2), []);
    $text = fn ($v) => is_scalar($v) ? (string) $v : '';
    $failed = $errors->has('splits') || $errors->has('splits.*');
    $input = 'block w-full rounded-[3px] border bg-sheet px-3 py-2 text-ink placeholder:text-ink-3 transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent';
@endphp
<details class="rounded-[4px] border border-rule" @if ($filled > 0 || $failed) open @endif data-splits
    data-max="{{ \App\Actions\Transactions\SyncTransactionSplits::MAX }}" data-locale="{{ app()->getLocale() }}"
    data-left="{{ __('transactions.split.left') }}" data-over="{{ __('transactions.split.over') }}">
    <summary class="cursor-pointer rounded-[4px] px-4 py-3 text-sm font-medium text-ink-2 hover:text-ink focus-visible:outline-2 focus-visible:outline-accent">{{ __('transactions.split.title') }}</summary>
    <div class="space-y-3 border-t border-rule px-4 py-4">
        <p class="text-sm text-ink-2">{{ __('transactions.split.hint') }}</p>
        {{-- Bütün satırlar silinirse bölme kalkar. --}}
        <input type="hidden" name="splits" value="">
        <ul class="space-y-3" x-ref="splitRows">
            @foreach ($rows as $i => $row)
                @php($bad = $errors->first("splits.$i.category_id") ?: $errors->first("splits.$i.amount"))
                <li class="grid grid-cols-[minmax(0,1fr)_7.5rem_auto] items-start gap-2" data-split-row>
                    <select name="splits[{{ $i }}][category_id]" aria-label="{{ __('transactions.split.category', ['n' => $i + 1]) }}" @if ($bad) aria-invalid="true" aria-describedby="pay-{{ $i }}-hata" @endif @class([$input, 'border-danger' => $bad, 'border-rule-strong' => ! $bad])>
                        <option value="">{{ __('transactions.form.categoryPlaceholder') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($text($row['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <input name="splits[{{ $i }}][amount]" value="{{ $text($row['amount'] ?? '') }}" inputmode="decimal" autocomplete="off" maxlength="30" placeholder="{{ __('transactions.form.amountPlaceholder') }}" aria-label="{{ __('transactions.split.amount', ['n' => $i + 1]) }}" @if ($bad) aria-invalid="true" aria-describedby="pay-{{ $i }}-hata" @endif @class([$input, 'figures text-right', 'border-danger' => $bad, 'border-rule-strong' => ! $bad])>
                    <button type="button" hidden data-split-remove title="{{ __('transactions.split.remove') }}" class="mt-1 rounded-[3px] p-2 text-ink-3 hover:bg-danger-wash hover:text-danger">
                        <x-icon name="x" :size="16" /><span class="sr-only">{{ __('transactions.split.remove') }}</span>
                    </button>
                    @if ($bad)
                        <p id="pay-{{ $i }}-hata" class="col-span-3 text-sm text-danger">{{ $bad }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
        @error('splits')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="button" hidden data-split-add class="inline-flex items-center gap-1 rounded-[3px] text-sm font-medium text-accent hover:underline"><x-icon name="plus" :size="15" />{{ __('transactions.split.add') }}</button>
            <p class="figures text-sm text-ink-2" x-ref="splitLeft" aria-live="polite"></p>
        </div>
    </div>
</details>
