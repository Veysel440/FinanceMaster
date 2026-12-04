<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UpdatePasswordRequest;
use App\Http\Requests\User\UpdateProfilePhotoRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Requests\User\UpdateSettingsRequest;
use App\Http\Resources\User\UserResource;
use App\Services\Contracts\UserServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    public function __construct(
        protected UserServiceInterface $userService
    ) {}

    /**
     * Kullanıcı profilini getirir.
     */
    public function profile(): JsonResponse
    {
        $user = Auth::user();
        return response()->json([
            'success' => true,
            'data' => new UserResource($user),
        ]);
    }

    /**
     * Profil güncelleme
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $userId = Auth::id();
        $result = $this->userService->updateProfile($userId, $request->profileData());

        if ($result) {
            return response()->json(['success' => true, 'message' => 'Profil güncellendi.']);
        }
        return response()->json(['success' => false, 'message' => 'Profil güncellenemedi.'], 400);
    }

    /**
     * Şifre değiştir: mevcut şifre doğrulanır, diğer cihazların token'ları silinir.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $result = $this->userService->updatePassword(Auth::id(), $request->validated('password'));

        if ($result) {
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
            return response()->json(['success' => true, 'message' => 'Şifren değiştirildi.']);
        }

        return response()->json(['success' => false, 'message' => 'Şifre değiştirilemedi.'], 400);
    }

    /**
     * Kullanıcı ayarları getirir.
     */
    public function settings(): JsonResponse
    {
        $user = Auth::user();
        return response()->json([
            'success' => true,
            'data' => [
                'currency' => $user->currency,
                'locale' => $user->locale,
            ],
        ]);
    }

    /**
     * Ayarları güncelle
     */
    public function updateSettings(UpdateSettingsRequest $request): JsonResponse
    {
        $userId = Auth::id();
        $result = $this->userService->updateSettings($userId, $request->validated());

        if ($result) {
            return response()->json(['success' => true, 'message' => 'Ayarlar güncellendi.']);
        }
        return response()->json(['success' => false, 'message' => 'Ayarlar güncellenemedi.'], 400);
    }

    /**
     * Profil fotoğrafı güncelle
     */
    public function updateProfilePhoto(UpdateProfilePhotoRequest $request): JsonResponse
    {
        $userId = Auth::id();
        $file = $request->file('profile_photo');

        $result = $this->userService->updateProfilePhoto($userId, $file);

        if ($result) {
            return response()->json(['success' => true, 'message' => 'Profil fotoğrafı güncellendi.']);
        }
        return response()->json(['success' => false, 'message' => 'Profil fotoğrafı güncellenemedi.'], 400);
    }

    /**
     * Profil fotoğrafı sil
     */
    public function deleteProfilePhoto(): JsonResponse
    {
        $userId = Auth::id();
        $result = $this->userService->deleteProfilePhoto($userId);

        if ($result) {
            return response()->json(['success' => true, 'message' => 'Profil fotoğrafı silindi.']);
        }
        return response()->json(['success' => false, 'message' => 'Profil fotoğrafı silinemedi.'], 400);
    }
}
