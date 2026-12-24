<?php

namespace App\Http\Controllers\Api\User;

use App\Actions\Auth\TwoFactor;
use App\Actions\Users\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Notifications\AccountSecurityNotification;
use App\Rules\CurrentPassword;
use App\Services\AuditLogger;
use App\Services\Users\DataExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kişisel verilerle ilgili haklar: verilerin bir kopyasını almak ve hesabı
 * silmek. İkisi de mevcut şifreyi ister: açık unutulmuş bir oturumu ele
 * geçiren kişi verilerin tamamını indiremez ya da hesabı sildiremez.
 */
class AccountDataController extends Controller
{
    /**
     * Bütün verileri JSON dosyası olarak indirir (`financemaster-YYYY-MM-DD.json`).
     * Kullanıcı başına saatte 3 kez; her indirme denetim kaydına yazılır ve
     * kullanıcıya e-postayla bildirilir.
     */
    public function export(Request $request, DataExporter $exporter, AuditLogger $audit): StreamedResponse
    {
        $request->validate(['password' => ['required', 'string', new CurrentPassword($request->user())]]);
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
        }, 'financemaster-'.now()->format('Y-m-d').'.json', [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    /**
     * Hesabı silme isteği. Şifre ve, iki adımlı doğrulama açıksa, geçerli bir
     * kod gerekir. Bekleme süresi varsa 202 ve silineceği an döner; süre 0 ise
     * hesap hemen silinir ve oturum kapanır.
     */
    public function requestDeletion(Request $request, DeleteAccount $delete, TwoFactor $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', new CurrentPassword($request->user())],
            'code' => ['nullable', 'string', 'max:32'],
        ]);
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            $code = $validated['code'] ?? '';
            if ($code === '' || $twoFactor->verifyForLogin($user, $code, $code) === null) {
                throw ValidationException::withMessages(['code' => __('errors.twoFactor.codeMissing')]);
            }
        }

        $scheduledFor = $delete->request($user);

        if ($scheduledFor === null) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => __('Hesabın ve bütün verilerin silindi.'),
                'data' => ['deleted' => true, 'deletion_scheduled_for' => null],
            ]);
        }

        return response()->json([
            'message' => __('Hesabın silinmek üzere işaretlendi. Bu tarihe kadar iptal edebilirsin.'),
            'data' => ['deleted' => false, 'deletion_scheduled_for' => $scheduledFor->toIso8601String()],
        ], 202);
    }

    /** Bekleyen silme isteğini iptal eder. */
    public function cancelDeletion(Request $request, DeleteAccount $delete): JsonResponse
    {
        $cancelled = $delete->cancel($request->user());

        return response()->json([
            'message' => $cancelled ? __('Hesap silme iptal edildi.') : __('Bekleyen bir silme isteği yok.'),
            'data' => ['cancelled' => $cancelled],
        ]);
    }
}
