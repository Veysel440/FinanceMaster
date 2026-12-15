<?php

namespace App\Http\Controllers\Web;

use App\Actions\Auth\TwoFactor;
use App\Actions\Users\ChangeEmail;
use App\Actions\Users\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\UpdatePasswordForm;
use App\Http\Requests\Web\UpdateProfileForm;
use App\Http\Requests\Web\UpdateProfilePhotoForm;
use App\Notifications\AccountSecurityNotification;
use App\Rules\CurrentPassword;
use App\Services\AuditLogger;
use App\Services\Auth\Sessions;
use App\Services\Auth\Totp;
use App\Services\Insights\AccountSecurity;
use App\Services\Users\DataExporter;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profil: hesap bilgileri, e-posta değişikliği, şifre, fotoğraf, iki adımlı
 * doğrulama ve veri hakları (verilerin kopyası, hesap silme). İş kuralları
 * API ile aynı eylemlerde (ChangeEmail, TwoFactor, DeleteAccount).
 *
 * Web'e özgü sıkılaştırmalar:
 * - Şifre değişince bu oturum yenilenir, öteki bütün oturumlar ve API
 *   belirteçleri kapanır.
 * - İki adımlı doğrulamanın gizli anahtarı yalnızca kurulumun başladığı
 *   yanıtta gösterilir (tek seferlik flaş); yarım kalan kurulum yeniden
 *   başlatılır. Kurtarma kodları da bir kez gösterilir.
 * - Hesap silme için şifre, açıksa doğrulama kodu ve e-posta adresinin
 *   yazılması gerekir.
 */
class ProfileController extends Controller
{
    public function show(Request $request, Totp $totp): View
    {
        $user = $request->user();
        $setup = null;
        if (session('twoFactorSetup') === true && ! $user->hasTwoFactorEnabled() && $user->two_factor_secret !== null) {
            $setup = [
                'secret' => (string) $user->two_factor_secret,
                'uri' => $totp->uri((string) config('app.name', 'FinanceMaster'), $user->email, (string) $user->two_factor_secret),
            ];
        }

        return view('profile.index', [
            'user' => $user,
            'security' => AccountSecurity::summary($user),
            'setup' => $setup,
            'setupPending' => $setup === null && ! $user->hasTwoFactorEnabled() && $user->two_factor_secret !== null,
            'recoveryCodes' => session('recoveryCodes'),
        ]);
    }

    public function update(UpdateProfileForm $request, UserService $users, ChangeEmail $changeEmail): RedirectResponse
    {
        $user = $request->user();
        if (! $users->updateProfile((int) $user->id, $request->profileData())) {
            return $this->back('profile')->withErrors(['form' => __('profile.account.updateFailed')], 'profile');
        }

        $newEmail = $request->newEmail();
        if ($newEmail !== null) {
            $changeEmail->request($user, $newEmail);

            return $this->back('profile')->with('status', __('profile.account.verificationSent'));
        }

        return $this->back('profile')->with('status', __('profile.account.updated'));
    }

    public function cancelEmail(Request $request, ChangeEmail $changeEmail): RedirectResponse
    {
        $changeEmail->cancel($request->user());

        return $this->back('profile')->with('status', __('profile.account.cancelled'));
    }

    public function password(UpdatePasswordForm $request, UserService $users, AuditLogger $audit, Sessions $sessions): RedirectResponse
    {
        $user = $request->user();
        if (! $users->updatePassword((int) $user->id, (string) $request->validated('password'))) {
            return $this->back('sifre')->withErrors(['form' => __('profile.password.changeFailed')], 'password');
        }

        $request->session()->regenerate();
        $sessions->endAll($user, null, $request->session()->getId());
        $audit->account($user, 'user.password_changed');
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_CHANGED));

        return $this->back('sifre')->with('status', __('profile.password.changed'));
    }

    public function photo(UpdateProfilePhotoForm $request, UserService $users): RedirectResponse
    {
        try {
            $ok = $users->updateProfilePhoto((int) $request->user()->id, $request->file('profile_photo'));
        } catch (ValidationException $e) {
            return $this->back('profile')->withErrors($e->errors(), 'photo');
        }

        return $ok
            ? $this->back('profile')->with('status', __('profile.photo.updated'))
            : $this->back('profile')->withErrors(['profile_photo' => __('profile.photo.uploadFailed')], 'photo');
    }

    public function deletePhoto(Request $request, UserService $users): RedirectResponse
    {
        return $users->deleteProfilePhoto((int) $request->user()->id)
            ? $this->back('profile')->with('status', __('profile.photo.removed'))
            : $this->back('profile')->withErrors(['profile_photo' => __('profile.photo.removeFailed')], 'photo');
    }

    // --- İki adımlı doğrulama ---

    public function twoFactorBegin(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'string', new CurrentPassword($request->user())]]);

        return $this->guard2fa(fn () => $twoFactor->begin($request->user()))
            ?? $this->back('iki-adim')->with('twoFactorSetup', true);
    }

    public function twoFactorConfirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $validated = $request->validateWithBag('twoFactor', ['code' => ['required', 'string', 'max:16']]);
        $codes = null;
        $error = $this->guard2fa(function () use ($request, $twoFactor, $validated, &$codes) {
            $codes = $twoFactor->confirm($request->user(), $validated['code'], null, $request->session()->getId());
        });
        if ($error !== null) {
            // Yanlış kodda kurulum ekranı açık kalsın (anahtar zaten kayıtlı).
            return $error->with('twoFactorSetup', true);
        }

        return $this->back('iki-adim')->with('status', __('profile.twoFactor.enabled'))->with('recoveryCodes', $codes);
    }

    public function twoFactorCancelSetup(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        }

        return $this->back('iki-adim');
    }

    public function twoFactorDisable(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $validated = $request->validateWithBag('twoFactor', [
            'password' => ['required', 'string', new CurrentPassword($request->user())],
            'code' => ['required', 'string', 'max:32'],
        ]);

        return $this->guard2fa(fn () => $twoFactor->disable($request->user(), $validated['code']))
            ?? $this->back('iki-adim')->with('status', __('profile.twoFactor.disabled'));
    }

    public function twoFactorCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'string', new CurrentPassword($request->user())]]);
        $codes = null;

        return $this->guard2fa(function () use ($request, $twoFactor, &$codes) {
            $codes = $twoFactor->regenerateRecoveryCodes($request->user());
        }) ?? $this->back('iki-adim')->with('status', __('profile.twoFactor.regenerated'))->with('recoveryCodes', $codes);
    }

    // --- Veri hakları ---

    public function export(Request $request, DataExporter $exporter, AuditLogger $audit): StreamedResponse
    {
        $request->validateWithBag('export', ['password' => ['required', 'string', new CurrentPassword($request->user())]]);
        $user = $request->user();

        $audit->account($user, 'user.data_exported');
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::DATA_EXPORTED));

        return response()->streamDownload(function () use ($exporter, $user) {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            $exporter->write($user, $out);
            fclose($out);
        }, 'financemaster-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public function requestDeletion(Request $request, DeleteAccount $delete, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validateWithBag('deletion', [
            'password' => ['required', 'string', new CurrentPassword($user)],
            'code' => [$user->hasTwoFactorEnabled() ? 'required' : 'nullable', 'string', 'max:32'],
            'confirm_email' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($user) {
                if (mb_strtolower(trim((string) $value)) !== mb_strtolower((string) $user->email)) {
                    $fail(__('dataRights.delete.confirmMismatch'));
                }
            }],
        ]);

        if ($user->hasTwoFactorEnabled() && $twoFactor->verifyForLogin($user, $validated['code'], $validated['code']) === null) {
            return $this->back('veriler')->withErrors(['code' => __('web.profile.codeInvalid')], 'deletion');
        }

        $scheduledFor = $delete->request($user);
        if ($scheduledFor === null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', __('web.profile.deleted'));
        }

        return $this->back('veriler')->with('status', __('dataRights.delete.scheduled', [
            'date' => $scheduledFor->locale(app()->getLocale())->translatedFormat('j F Y H:i'),
        ]));
    }

    public function cancelDeletion(Request $request, DeleteAccount $delete): RedirectResponse
    {
        $cancelled = $delete->cancel($request->user());

        return back(fallback: route('profile.show'))
            ->with('status', $cancelled ? __('dataRights.banner.cancelled') : __('web.profile.noDeletion'));
    }

    private function back(string $anchor): RedirectResponse
    {
        return redirect()->to(route('profile.show').'#'.$anchor);
    }

    /** İki adımlı doğrulama eylemlerinin alan hatalarını kendi torbasına taşır. */
    private function guard2fa(callable $action): ?RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return $this->back('iki-adim')->withErrors($e->errors(), 'twoFactor');
        }

        return null;
    }
}
