<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveLocale;
use App\Http\Requests\Web\UpdateSettingsForm;
use App\Services\Planning\PaymentReminders;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ayarlar: para birimi, dil, ödeme hatırlatması ve bildirim tercihleri.
 *
 * Kaydederken yalnızca değişen alanlar yazılır (fark); hiçbir şey
 * değişmediyse veritabanına gidilmez. Dil değişince dil çerezi de güncellenir
 * ve onay iletisi yeni dilde gösterilir.
 */
class SettingsController extends Controller
{
    private const ONE_YEAR = 60 * 24 * 365;

    public function edit(Request $request): View
    {
        return view('settings.index', [
            'user' => $request->user(),
            'reminderDays' => PaymentReminders::DAY_CHOICES,
        ]);
    }

    public function update(UpdateSettingsForm $request, UserService $users): RedirectResponse
    {
        $user = $request->user();
        $changes = self::diff($user->only(array_keys($request->validated())), $request->validated());

        if ($changes === []) {
            return redirect()->route('settings.edit')->with('status', __('web.settings.unchanged'));
        }
        if (! $users->updateSettings((int) $user->id, $changes)) {
            return back()->withErrors(['form' => __('settings.saveFailed')]);
        }

        $response = redirect()->route('settings.edit');
        if (isset($changes['locale'])) {
            app()->setLocale($changes['locale']);
            $response->withCookie(cookie(ResolveLocale::COOKIE, $changes['locale'], self::ONE_YEAR));
        }

        return $response->with('status', __('settings.saved'));
    }

    /**
     * Gelen değerlerden yalnızca kayıtlıdan farklı olanlar; açma/kapama ve gün
     * sayıları kendi türüne çevrilerek kıyaslanır ("1" ile true aynıdır).
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    public static function diff(array $current, array $incoming): array
    {
        $changes = [];
        foreach ($incoming as $key => $value) {
            $value = match (true) {
                in_array($key, UpdateSettingsForm::TOGGLES, true) => (bool) $value,
                $key === 'payment_reminder_days' => (int) $value,
                default => $value,
            };
            $before = match (true) {
                in_array($key, UpdateSettingsForm::TOGGLES, true) => (bool) ($current[$key] ?? false),
                $key === 'payment_reminder_days' => (int) ($current[$key] ?? 0),
                default => $current[$key] ?? null,
            };
            if ($value !== $before) {
                $changes[$key] = $value;
            }
        }

        return $changes;
    }
}
