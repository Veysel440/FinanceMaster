<?php

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetLink;
use App\Services\AuthLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** "Şifremi unuttum": yanıt, adresin kayıtlı olup olmadığını söylemez. */
class PasswordResetController extends Controller
{
    public function __construct(private AuthLogger $authLogger) {}

    public function request(Request $request): View
    {
        return view('auth.forgot-password', ['sentTo' => $request->session()->get('reset_sent_to')]);
    }

    public function email(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        SendPasswordResetLink::dispatch(mb_strtolower($validated['email']));
        $this->authLogger->passwordResetRequested();

        return redirect()->route('password.request')->with('reset_sent_to', $validated['email']);
    }

    /** E-postadaki bağlantı: /sifre-yenile?token=…&email=… */
    public function edit(Request $request): View
    {
        $token = $request->query('token');
        $email = $request->query('email');

        return view('auth.reset-password', [
            'token' => is_string($token) && strlen($token) <= 255 ? $token : null,
            'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
        ]);
    }

    public function update(Request $request, ResetPassword $reset): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
        ]);

        $user = $reset->reset(mb_strtolower($validated['email']), $validated['token'], $validated['password']);
        $this->authLogger->passwordReset($user->id);

        return redirect()->route('login')->with('status', __('auth.reset.success'));
    }
}
