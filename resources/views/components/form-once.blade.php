{{-- Tek kullanımlık gönderim belirteci (App\Http\Middleware\SubmitOnce). Her çizimde yenidir. --}}
<input type="hidden" name="{{ \App\Http\Middleware\SubmitOnce::FIELD }}" value="{{ \Illuminate\Support\Str::random(40) }}">
