<?php

namespace App\Http\Controllers\Web;

use App\Actions\Users\ChangeEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\ConfirmEmailChangeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * E-postadaki bağlantıyla yeni adresi onaylama (/email-dogrula?token=…).
 *
 * Bağlantıyı açmak (GET) hiçbir şeyi değiştirmez: e-posta tarayıcılarının ve
 * bağlantı önizleyicilerinin önceden açması belirteci tüketmesin diye onay
 * ayrı bir düğmeyle (POST) verilir. Oturum gerekmez; yetki tek kullanımlık,
 * süreli belirteçtir. Onaydan sonra eylem bütün oturumları kapatır; bu
 * tarayıcıdaki oturum da kapatılır ve yeni adresle giriş istenir.
 */
class EmailChangeController extends Controller
{
    public function show(Request $request): View
    {
        $token = $request->query('token');

        return view('auth.email-confirm', [
            'token' => is_string($token) && preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1 ? $token : null,
        ]);
    }

    public function confirm(ConfirmEmailChangeRequest $request, ChangeEmail $changeEmail): RedirectResponse
    {
        try {
            $changeEmail->confirm((string) $request->validated('token'));
        } catch (ValidationException $e) {
            return redirect()->route('email-change.show')->withErrors(['token' => collect($e->errors())->flatten()->first()]);
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with('status', __('web.emailChange.done'));
    }
}
