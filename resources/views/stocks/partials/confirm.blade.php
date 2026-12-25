{{-- Fiyat son bilinenden çok sapınca çıkan onay. Değeri yazılan fiyattır: fiyat değişirse onay geçmez. --}}
@if (is_string($token))
    <label class="flex cursor-pointer items-start gap-2 rounded-[3px] border border-accent bg-sheet px-3 py-2 text-sm text-ink">
        <input type="checkbox" name="{{ $name }}" value="{{ $token }}" class="mt-0.5 size-4 shrink-0 accent-accent">
        {{ __('stocks.form.confirmPrice') }}
    </label>
@endif
