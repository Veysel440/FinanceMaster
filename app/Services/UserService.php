<?php

namespace App\Services;

use App\Actions\Budget\ChangeBudgetPeriod;
use App\Interface\UserRepositoryInterface;
use App\Models\User;
use App\Services\Contracts\UserServiceInterface;
use App\Support\ImageMetadata;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class UserService implements UserServiceInterface
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected ChangeBudgetPeriod $budgetPeriod,
    ) {}

    public function getUser(int $id): ?User
    {
        $user = $this->userRepository->findById($id);

        return ($user && $user->id === Auth::id()) ? $user : null;
    }

    /** Yalnızca ad; e-posta doğrulamalı akışla (ChangeEmail), şifre ayrı uçtan değişir. */
    public function updateProfile(int $id, array $data): bool
    {
        $user = $this->getUser($id);
        if (! $user) {
            return false;
        }

        return $this->userRepository->update($id, array_intersect_key($data, array_flip(['name'])));
    }

    /** Şifreyi değiştirir ve diğer cihazlardaki API token'larını geçersiz kılar. */
    public function updatePassword(int $id, string $password): bool
    {
        $user = $this->getUser($id);
        if (! $user) {
            return false;
        }

        $updated = $this->userRepository->update($id, ['password' => $password]);

        if ($updated) {
            // Çerez oturumunda geçici token döner; yalnızca gerçek API token'ı korunur.
            $current = Auth::user()?->currentAccessToken();
            $currentTokenId = $current instanceof PersonalAccessToken ? $current->id : null;
            $user->tokens()->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))->delete();
        }

        return $updated;
    }

    public function updateSettings(int $id, array $data): bool
    {
        $user = $this->getUser($id);
        if (! $user) {
            return false;
        }

        return DB::transaction(function () use ($user, $id, $data) {
            // Dönem kuralı eşik kayıtlarını ve elle kaydırmaları da etkiler; kendi eylemi yazar.
            if (isset($data['budget_start_day']) || isset($data['budget_start_shift'])) {
                $this->budgetPeriod->rule(
                    $id,
                    (int) ($data['budget_start_day'] ?? $user->budget_start_day),
                    (string) ($data['budget_start_shift'] ?? $user->budget_start_shift),
                );
                unset($data['budget_start_day'], $data['budget_start_shift']);
            }

            return $data === [] || $this->userRepository->update($id, $data);
        });
    }

    public function updateProfilePhoto(int $id, $file): bool
    {
        $user = $this->getUser($id);
        if (! $user) {
            return false;
        }

        // Konum, cihaz gibi gömülü üst veri atılır (ImageMetadata). Dosya
        // tanınmazsa ya da bozuksa yüklenmez.
        try {
            $clean = ImageMetadata::strip((string) file_get_contents($file->getRealPath()));
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['profile_photo' => 'Görüntü dosyası okunamadı. JPEG ya da PNG yükleyin.']);
        }

        $path = 'profile-photos/'.$file->hashName();
        if (! Storage::disk('public')->put($path, $clean)) {
            return false;
        }

        return $this->userRepository->updateProfilePhoto($id, $path);
    }

    public function deleteProfilePhoto(int $id): bool
    {
        $user = $this->getUser($id);

        return $user ? $this->userRepository->deleteProfilePhoto($id) : false;
    }
}
