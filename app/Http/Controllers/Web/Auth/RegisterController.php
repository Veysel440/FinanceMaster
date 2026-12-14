<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', ['registrationEnabled' => (bool) config('accounts.registration_enabled')]);
    }

    public function store(Request $request, AuthLogger $authLogger): RedirectResponse
    {
        // Doğrulamadan önce: kapalıyken adresin kayıtlı olup olmadığı da sızmaz.
        abort_unless(config('accounts.registration_enabled'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'locale' => app()->getLocale(),
        ]);
        $authLogger->registered($user->id, $user->email);

        Auth::guard('web')->login($user);

        return redirect()->route('dashboard')->with('status', __('auth.register.success'));
    }
}
