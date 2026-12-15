{{-- Profil fotoğrafı; yoksa ismin baş harfleri. --}}
@props(['user', 'size' => 34])
@if ($user->profile_photo_url)
    <img src="{{ $user->profile_photo_url }}" width="{{ $size }}" height="{{ $size }}" alt="{{ __('common.avatar.photoAlt') }}" class="rounded-full object-cover" style="width: {{ $size }}px; height: {{ $size }}px">
@else
    <span aria-label="{{ __('common.avatar.label') }}" class="inline-flex items-center justify-center rounded-full font-serif font-semibold" style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ round($size / 2.6, 1) }}px">{{ collect(preg_split('/\s+/u', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1), 'UTF-8'))->implode('') }}</span>
@endif
