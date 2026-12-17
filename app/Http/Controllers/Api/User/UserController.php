<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\Users\ChangeEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\ConfirmEmailChangeRequest;
use App\Http\Requests\User\UpdatePasswordRequest;
use App\Http\Requests\User\UpdateProfilePhotoRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Http\Requests\User\UpdateSettingsRequest;
use App\Http\Resources\User\UserResource;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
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
            'data' => new UserResource($user),
        ]);
    }

    /**
     * Profil güncelleme. Ad hemen yazılır. E-posta değişiyorsa (mevcut şifre
     * gerekir) yeni adres beklemeye alınır ve yeni adrese doğrulama bağlantısı,
     * eski adrese uyarı gider; adres bağlantı açılınca değişir.
     */
    public function updateProfile(UpdateProfileRequest $request, ChangeEmail $changeEmail): JsonResponse
    {
        $user = $request->user();
        $result = $this->userService->updateProfile($user->id, $request->profileData());

        if (! $result) {
            return response()->json(['message' => 'Profil güncellenemedi.', 'code' => 'profile_update_failed'], 400);
        }

        $newEmail = $request->newEmail();
        if ($newEmail !== null) {
            $changeEmail->request($user, $newEmail);

            return response()->json([
                'message' => 'Profil güncellendi. Yeni e-posta adresine doğrulama bağlantısı gönderildi.',
                'data' => ['email_change_pending' => true],
            ]);
        }

        return response()->json(['message' => 'Profil güncellendi.', 'data' => ['email_change_pending' => false]]);
    }

    /** Bekleyen e-posta değişikliğini iptal eder. */
    public function cancelEmailChange(ChangeEmail $changeEmail): JsonResponse
    {
        $changeEmail->cancel(Auth::user());

        return response()->json(['message' => 'E-posta değişikliği iptal edildi.']);
    }

    /**
     * E-postadaki bağlantıyla yeni adresi onaylar. Oturum gerekmez; yetki
     * tek kullanımlık, süreli belirteçtir. Onaydan sonra API belirteçleri iptal edilir.
     */
    public function confirmEmailChange(ConfirmEmailChangeRequest $request, ChangeEmail $changeEmail): JsonResponse
    {
        $changeEmail->confirm((string) $request->validated('token'));

        return response()->json(['message' => 'E-posta adresiniz güncellendi.']);
    }

    /**
     * Şifre değiştir: mevcut şifre doğrulanır, diğer cihazların token'ları silinir.
     */
    public function updatePassword(UpdatePasswordRequest $request, AuditLogger $audit): JsonResponse
    {
        $result = $this->userService->updatePassword(Auth::id(), $request->validated('password'));

        if ($result) {
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
            $user = $request->user();
            $audit->account($user, 'user.password_changed');
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_CHANGED));

            return response()->json(['message' => 'Şifren değiştirildi.']);
        }

        return response()->json(['message' => 'Şifre değiştirilemedi.', 'code' => 'password_update_failed'], 400);
    }

    /**
     * Kullanıcı ayarları getirir.
     */
    public function settings(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'data' => [
                'currency' => $user->currency,
                'locale' => $user->locale,
                /** Son ödemeden kaç gün önce hatırlatılır; 0 kapalı. */
                'payment_reminder_days' => (int) $user->payment_reminder_days,
                /** Bütçe döneminin ilk günü; 31 ayın son günüdür (ADR 0039). */
                'budget_start_day' => (int) $user->budget_start_day,
                /**
                 * Başlangıç hafta sonu ya da sabit tatile gelirse ne olur.
                 *
                 * @var 'none'|'before'|'after'
                 */
                'budget_start_shift' => (string) $user->budget_start_shift,
                /** Olağandışı harcama uyarısı açık mı? */
                'spending_alerts' => (bool) $user->spending_alerts,
                /** Düzenli ödeme bulununca kural önerisi bildirilsin mi (ADR 0027)? */
                'recurring_suggestions' => (bool) $user->recurring_suggestions,
                /** Yeni TÜFE açıklanınca kişisel enflasyon bildirilsin mi (ADR 0028)? */
                'inflation_notifications' => (bool) $user->inflation_notifications,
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
            return response()->json(['message' => 'Ayarlar güncellendi.']);
        }

        return response()->json(['message' => 'Ayarlar güncellenemedi.', 'code' => 'settings_update_failed'], 400);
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
            return response()->json(['message' => 'Profil fotoğrafı güncellendi.']);
        }

        return response()->json(['message' => 'Profil fotoğrafı güncellenemedi.', 'code' => 'photo_update_failed'], 400);
    }

    /**
     * Profil fotoğrafı sil
     */
    public function deleteProfilePhoto(): JsonResponse
    {
        $userId = Auth::id();
        $result = $this->userService->deleteProfilePhoto($userId);

        if ($result) {
            return response()->json(['message' => 'Profil fotoğrafı silindi.']);
        }

        return response()->json(['message' => 'Profil fotoğrafı silinemedi.', 'code' => 'photo_delete_failed'], 400);
    }
}
