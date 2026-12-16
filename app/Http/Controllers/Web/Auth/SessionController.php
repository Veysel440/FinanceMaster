<?php

namespace App\Http\Controllers\Web\Auth;

use App\Actions\Auth\VerifyLoginCredentials;
use App\Actions\Auth\VerifyTwoFactorLogin;
use App\Actions\Demo\StartDemoSession;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TwoFactorChallenge;
use App\Services\AuthLogger;
use App\Services\Demo\DemoData;
use App\Services\Market\MarketRates;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Web oturumu: giriş, iki adımlı doğrulama, demo ve çıkış. Kurallar API ile
 * aynı eylemlerden gelir (VerifyLoginCredentials, VerifyTwoFactorLogin).
 *
 * İki adımlı doğrulama belirteci tarayıcıya hiç verilmez; yalnızca sunucu
 * oturumunda durur ve başarıda ya da vazgeçişte silinir.
 */
class SessionController extends Controller
{
    private const CHALLENGE = 'login.two_factor';

    public function __construct(private AuthLogger $authLogger) {}

    public function create(MarketRates $rates): View
    {
        return view('auth.login', [
            'registrationEnabled' => (bool) config('accounts.registration_enabled'),
            'demo' => ['enabled' => (bool) config('demo.enabled'), 'ttl_hours' => (int) config('demo.ttl_hours')],
            'rates' => $rates->headline(),
        ]);
    }

    public function store(Request $request, VerifyLoginCredentials $credentials, TwoFactorChallenge $challenges): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        try {
            $user = $credentials->handle($validated['email'], $validated['password']);
        } catch (ThrottleRequestsException) {
            // Hesap kilidi: çıplak 429 sayfası yerine formda açıklama.
            return back()->onlyInput('email')->withErrors(['email' => __('web.errors.429.body')]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $this->authLogger->twoFactorChallenged($user->id);
            $request->session()->put(self::CHALLENGE, $challenges->create($user->id, 'web'));

            return redirect()->route('two-factor.create');
        }

        return $this->signIn($user);
    }

    public function twoFactor(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::CHALLENGE)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor', ['recovery' => $request->boolean('kurtarma')]);
    }

    public function verifyTwoFactor(Request $request, VerifyTwoFactorLogin $verify): RedirectResponse
    {
        $challenge = $request->session()->get(self::CHALLENGE);
        if (! is_string($challenge)) {
            return redirect()->route('login');
        }

        $recovery = $request->input('mode') === 'recovery';
        $validated = $request->validate($recovery
            ? ['recovery_code' => ['required', 'string', 'max:32']]
            : ['code' => ['required', 'string', 'max:16']]);

        try {
            $resolved = $verify->handle($challenge, $validated['code'] ?? null, $validated['recovery_code'] ?? null);
        } catch (ThrottleRequestsException) {
            return redirect()->route('two-factor.create', $recovery ? ['kurtarma' => 1] : [])
                ->withErrors([$recovery ? 'recovery_code' : 'code' => __('web.errors.429.body')]);
        } catch (ValidationException $e) {
            // Belirteç geçersiz: şifre adımına dönülür.
            if (array_key_exists('challenge', $e->errors())) {
                $request->session()->forget(self::CHALLENGE);

                return redirect()->route('login')->withErrors(['email' => $e->errors()['challenge'][0]]);
            }

            return redirect()->route('two-factor.create', $recovery ? ['kurtarma' => 1] : [])
                ->withErrors([$recovery ? 'recovery_code' : 'code' => $e->errors()['code'][0] ?? __('auth.twoFactor.failed')]);
        }

        $request->session()->forget(self::CHALLENGE);

        return $this->signIn($resolved['user']);
    }

    public function cancelTwoFactor(Request $request): RedirectResponse
    {
        $request->session()->forget(self::CHALLENGE);

        return redirect()->route('login');
    }

    public function startDemo(Request $request, StartDemoSession $start): RedirectResponse
    {
        $user = $start->handle((string) $request->ip(), app()->getLocale() === 'en' ? 'en' : 'tr');

        return $this->signIn($user, __('demo.start.ready'));
    }

    public function destroy(Request $request, DemoData $demo): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $this->authLogger->logout($user->id);

        // Demo hesabı çıkışta beklemeden silinir; yeri başka ziyaretçiye açılır.
        if ($user->is_demo) {
            $demo->purge($user, deleteUser: true);
        }

        return redirect()->route('login')->with('status', __('common.nav.loggedOut'));
    }

    private function signIn(User $user, ?string $message = null): RedirectResponse
    {
        // login() oturum kimliğini ve CSRF belirtecini yeniler, eski oturumu siler
        // (SessionGuard::updateSession): oturum sabitlemeye karşı ayrıca bir şey gerekmez.
        Auth::guard('web')->login($user);
        $this->authLogger->loginSuccess($user->id, $user->email);

        return redirect()->intended(route('dashboard'))->with('status', $message ?? __('auth.login.success'));
    }
}
