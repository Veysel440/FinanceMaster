<?php

namespace App\Rules;

use App\Models\User;
use App\Services\Auth\PasswordAttempts;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;

/**
 * Laravel'in "current_password" kuralının yerine: yanlış şifre ayrıca
 * hesabın ortak deneme sayacına yazılır (PasswordAttempts).
 */
final class CurrentPassword implements ValidationRule
{
    public function __construct(private ?User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->user === null || ! is_string($value) || ! Hash::check($value, $this->user->password)) {
            if ($this->user !== null) {
                app(PasswordAttempts::class)->failed($this->user);
            }
            $fail('validation.current_password')->translate();
        }
    }
}
