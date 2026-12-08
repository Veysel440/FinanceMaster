<?php

namespace App\Http\Requests\User;

use App\Rules\CurrentPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ad ve e-posta güncellemesi. Şifre buradan değişmez (bkz. UpdatePasswordRequest).
 * E-posta hesabın kurtarma kanalı olduğu için değiştirilirken mevcut şifre istenir
 * ve yeni adres hemen yazılmaz: doğrulama bağlantısı açılana kadar beklemede kalır
 * (bkz. ChangeEmail).
 */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $emailChanging = $this->filled('email')
            && strcasecmp((string) $this->input('email'), (string) $this->user()?->email) !== 0;

        return [
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore(auth()->id()),
            ],
            'current_password' => $emailChanging ? ['required', 'string', new CurrentPassword($this->user())] : 'prohibited',
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'E-posta adresini değiştirmek için mevcut şifreni gir.',
            'current_password.prohibited' => 'Mevcut şifre yalnızca e-posta değişirken gönderilir.',
        ];
    }

    /** Hemen yazılan profil alanları (e-posta hariç). */
    public function profileData(): array
    {
        return $this->safe()->only(['name']);
    }

    /** Değiştirilmek istenen yeni e-posta; değişmiyorsa null. */
    public function newEmail(): ?string
    {
        $email = (string) $this->validated('email');

        return strcasecmp($email, (string) $this->user()?->email) === 0 ? null : $email;
    }
}
