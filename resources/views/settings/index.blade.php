{{--
    Ayarlar: biçim (para birimi, dil, tema) ve bildirim tercihleri. Tema bu
    tarayıcıda saklanır (themeSwitch); geri kalanı hesaba yazılır. Her açma/
    kapama kutusundan önce "0" değerli gizli alan: işaretsiz kutu da gönderilir.
--}}
@use('App\Http\Requests\Web\UpdateSettingsForm')
@php
    $old = fn (string $key, $fallback) => old($key, $fallback);
    $toggles = [
        'spending_alerts' => ['settings.spending.label', 'settings.spending.note'],
        'recurring_suggestions' => ['settings.recurringSuggestions.label', 'settings.recurringSuggestions.note'],
        'inflation_notifications' => ['settings.inflationNotifications.label', 'settings.inflationNotifications.note'],
    ];
@endphp
<x-layouts.app :title="__('settings.header.title')">
    <x-ui.page-header :title="__('settings.header.title')" :note="__('settings.header.note')" />

    @error('form')<x-ui.alert class="mb-6">{{ $message }}</x-ui.alert>@enderror

    <form method="POST" action="{{ route('settings.update') }}" class="max-w-2xl space-y-10">
        @csrf
        @method('PUT')

        <fieldset class="space-y-5">
            <legend class="mb-4 w-full border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('web.settings.formatLegend') }}</legend>
            <x-ui.select name="currency" :label="__('settings.currency.label')">
                @foreach (['TRY', 'USD', 'EUR'] as $c)
                    <option value="{{ $c }}" @selected($old('currency', $user->currency) === $c)>{{ __('settings.currency.'.$c) }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="locale" :label="__('settings.locale.label')">
                @foreach (['tr', 'en'] as $l)
                    <option value="{{ $l }}" @selected($old('locale', $user->locale ?: app()->getLocale()) === $l)>{{ __('settings.locale.'.$l) }}</option>
                @endforeach
            </x-ui.select>
            <div>
                <p class="text-sm font-medium text-ink-2">{{ __('settings.theme.legend') }}</p>
                <div class="mt-1.5"><x-theme-switch tone="paper" /></div>
            </div>
        </fieldset>

        <fieldset class="space-y-5">
            <legend class="mb-4 w-full border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('web.settings.notificationsLegend') }}</legend>
            <x-ui.select name="payment_reminder_days" :label="__('settings.reminder.label')" :hint="__('settings.reminder.note')">
                @foreach ($reminderDays as $d)
                    <option value="{{ $d }}" @selected((int) $old('payment_reminder_days', $user->payment_reminder_days) === $d)>{{ $d === 0 ? __('settings.reminder.off') : trans_choice('settings.reminder.days', $d, ['count' => $d]) }}</option>
                @endforeach
            </x-ui.select>
            @foreach ($toggles as $field => [$label, $note])
                <div class="flex gap-3">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input type="checkbox" id="ayar-{{ $field }}" name="{{ $field }}" value="1" aria-describedby="ayar-{{ $field }}-not"
                        class="mt-0.5 size-4 shrink-0 accent-[var(--color-accent)]" @checked((bool) $old($field, $user->{$field}))>
                    <div>
                        <label for="ayar-{{ $field }}" class="text-sm font-medium text-ink">{{ __($label) }}</label>
                        <p id="ayar-{{ $field }}-not" class="mt-0.5 text-sm text-ink-2">{{ __($note) }}</p>
                        @error($field)<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endforeach
        </fieldset>

        <x-ui.button type="submit">{{ __('settings.save') }}</x-ui.button>
    </form>
</x-layouts.app>
