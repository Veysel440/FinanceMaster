{{-- Veri sorumlusunun adresi: config('app.privacy_contact'); geçerli bir e-posta değilse gösterilmez. --}}
@php
    $contact = trim((string) config('app.privacy_contact'));
    $contact = preg_match('/^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/', $contact) === 1 ? $contact : null;
@endphp
<p class="mt-3 max-w-[68ch] leading-relaxed text-ink-2">
    @if ($contact)
        {{ __('privacy.contact.withEmail') }}
        <a href="mailto:{{ $contact }}" class="font-medium text-accent underline underline-offset-2">{{ $contact }}</a>
    @else
        {{ __('privacy.contact.withoutEmail') }}
    @endif
</p>
