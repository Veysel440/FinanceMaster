{{--
    İlk kullanım: dört adım. Adım göstergesi gerçek kayıtlardan (WelcomeController::progress);
    her adım atlanabilir, "Kurulumu atla" doğrudan deftere götürür.
--}}
@php
    $steps = \App\Http\Controllers\Web\WelcomeController::STEPS;
    $index = array_search($step, $steps, true);
    $nextStep = $steps[$index + 1] ?? null;
    $skipHref = $nextStep ? route('welcome', ['adim' => $nextStep]) : route('dashboard');
    $first = trim(explode(' ', (string) auth()->user()->name)[0] ?? '');
    $select = 'mt-1 block w-full rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-sm text-ink';
@endphp
<x-layouts.app :title="__('onboarding.titleAnonymous')">
    <div class="mx-auto max-w-xl">
        <header class="border-b border-ink pb-3">
            <p class="text-sm text-ink-2">{{ __('onboarding.eyebrow') }}</p>
            <h1 class="font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] text-ink sm:text-[2.5rem]">
                {{ $first !== '' ? __('onboarding.title', ['name' => $first]) : __('onboarding.titleAnonymous') }}
            </h1>
            <p class="mt-1 text-sm text-ink-2">{{ __('onboarding.intro') }}</p>
        </header>

        <ol class="mt-6 grid grid-cols-4 gap-2" aria-label="{{ __('onboarding.progressLabel') }}">
            @foreach ($steps as $i => $s)
                @php($current = $s === $step)
                <li @if ($current) aria-current="step" @endif>
                    <a href="{{ route('welcome', ['adim' => $s]) }}" class="group block">
                        <span @class(['block h-1 rounded-[1px]', 'bg-accent' => $current, 'bg-ink' => ! $current && $done[$s], 'bg-rule-strong' => ! $current && ! $done[$s]]) aria-hidden="true"></span>
                        <span @class(['mt-1.5 flex items-center gap-1 text-xs group-hover:text-ink', 'font-semibold text-ink' => $current, 'text-ink-3' => ! $current])>
                            @if ($done[$s])<x-icon name="check" :size="12" />@else<span class="figures">{{ $i + 1 }}.</span>@endif
                            {{ __('onboarding.steps.'.$s.'.short') }}
                            @if ($done[$s])<span class="sr-only">{{ __('onboarding.stepDone') }}</span>@endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>

        <section class="mt-8 rounded-[4px] border border-rule bg-sheet p-5 sm:p-6" aria-labelledby="adim-baslik">
            <h2 id="adim-baslik" class="font-serif text-xl font-semibold text-ink">{{ __('onboarding.steps.'.$step.'.title') }}</h2>
            <p class="mt-1 text-sm text-ink-2">{{ __('onboarding.steps.'.$step.'.hint') }}</p>

            @if ($step === 'currency')
                <form method="POST" action="{{ route('welcome.currency') }}" class="mt-5 space-y-5">
                    @csrf
                    <fieldset>
                        <legend class="sr-only">{{ __('onboarding.steps.currency.title') }}</legend>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach (['TRY', 'USD', 'EUR'] as $c)
                                <label class="cursor-pointer rounded-[3px] border border-rule-strong px-3 py-3 text-center text-ink-2 hover:border-ink-3 has-checked:border-ink has-checked:bg-paper has-checked:font-semibold has-checked:text-ink has-focus-visible:outline-2 has-focus-visible:outline-accent">
                                    <input type="radio" name="currency" value="{{ $c }}" class="sr-only" @checked(old('currency', $currency) === $c)>
                                    <span class="block font-serif text-lg">{{ $c }}</span>
                                    <span class="block text-xs text-ink-3">{{ __('onboarding.currencies.'.$c) }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('currency')<p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ $skipHref }}" class="text-sm text-ink-2 underline hover:text-ink">{{ __('onboarding.skip') }}</a>
                        <x-ui.button type="submit">{{ __('onboarding.continue') }}</x-ui.button>
                    </div>
                </form>
            @elseif ($step === 'account')
                <form method="POST" action="{{ route('welcome.account') }}" class="mt-5 space-y-4">
                    @csrf
                    @if ($accountCount > 0)
                        <x-ui.alert tone="info">{{ trans_choice('onboarding.steps.account.existing', $accountCount, ['count' => $accountCount]) }}</x-ui.alert>
                    @endif
                    <x-ui.field name="name" :label="__('onboarding.fields.accountName')" required maxlength="60" placeholder="{{ __('onboarding.fields.accountNamePlaceholder') }}" />
                    <x-ui.select name="type" :label="__('onboarding.fields.accountType')">
                        @foreach (['bank', 'cash', 'credit_card', 'savings'] as $t)
                            <option value="{{ $t }}" @selected(old('type', 'bank') === $t)>{{ __('onboarding.accountTypes.'.$t) }}</option>
                        @endforeach
                    </x-ui.select>
                    <input type="hidden" name="currency" value="{{ $currency }}">
                    <x-ui.field name="opening_balance" inputmode="decimal" autocomplete="off" :label="__('onboarding.fields.openingBalance', ['currency' => $currency])" :hint="__('onboarding.fields.openingBalanceHint')" />
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ $skipHref }}" class="text-sm text-ink-2 underline hover:text-ink">{{ __('onboarding.skip') }}</a>
                        <x-ui.button type="submit">{{ __('onboarding.steps.account.submit') }}</x-ui.button>
                    </div>
                </form>
            @elseif ($step === 'entry')
                <form method="POST" action="{{ route('welcome.entry') }}" class="mt-5 space-y-4">
                    @csrf
                    <input type="hidden" name="date" value="{{ $today }}">
                    <fieldset>
                        <legend class="text-sm font-medium text-ink-2">{{ __('onboarding.fields.entryType') }}</legend>
                        <div class="mt-1 flex gap-4">
                            @foreach (['expense', 'income'] as $t)
                                <label class="flex items-center gap-2 text-sm text-ink">
                                    <input type="radio" name="type" value="{{ $t }}" class="accent-[var(--color-accent)]" @checked(old('type', 'expense') === $t)>
                                    {{ __('onboarding.entryTypes.'.$t) }}
                                </label>
                            @endforeach
                        </div>
                        @error('type')<p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </fieldset>
                    <x-ui.field name="amount" inputmode="decimal" autocomplete="off" required :label="__('onboarding.fields.amount', ['currency' => $currency])" />
                    <x-ui.select name="category_id" :label="__('onboarding.fields.category')" required>
                        <option value="">{{ __('onboarding.chooseCategory') }}</option>
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected(\App\View\OldInput::text('category_id') === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="description" maxlength="255" :label="__('onboarding.fields.description').' '.__('onboarding.optional')" placeholder="{{ __('onboarding.fields.descriptionPlaceholder') }}" />
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ $skipHref }}" class="text-sm text-ink-2 underline hover:text-ink">{{ __('onboarding.skip') }}</a>
                        <x-ui.button type="submit">{{ __('onboarding.steps.entry.submit') }}</x-ui.button>
                    </div>
                </form>
            @else
                <form method="POST" action="{{ route('welcome.budget') }}" class="mt-5 space-y-4">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <x-ui.select name="category_id" :label="__('onboarding.fields.category')" required>
                        <option value="">{{ __('onboarding.chooseCategory') }}</option>
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected(\App\View\OldInput::text('category_id') === (string) $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" inputmode="decimal" autocomplete="off" required :label="__('onboarding.fields.monthlyLimit', ['currency' => $currency])" :hint="__('onboarding.fields.monthlyLimitHint')" />
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ $skipHref }}" class="text-sm text-ink-2 underline hover:text-ink">{{ __('onboarding.skip') }}</a>
                        <x-ui.button type="submit">{{ __('onboarding.steps.budget.submit') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </section>

        <p class="mt-6 text-center">
            <a href="{{ route('dashboard') }}" class="text-sm text-ink-3 underline hover:text-ink">{{ __('onboarding.skipAll') }}</a>
        </p>
    </div>
</x-layouts.app>
