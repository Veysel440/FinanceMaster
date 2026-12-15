<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notification\NotificationResource;
use App\Support\BusinessDate;
use App\View\NotificationGroups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Bildirimler: güne göre öbekli liste, okundu işaretleme ve "Git".
 *
 * Toplam ve okunmamış sayısı tek toplama sorgusuyla, sayfa ikinci sorguyla
 * gelir (sayfalayıcının ayrı sayım sorgusu ve ayrı okunmamış sayımı yerine).
 * "Git" bildirimi okundu yapar ve yalnızca uygulama içi bir yola yönlendirir
 * (açık yönlendirme yok); yol uygulamanın kök adresine göre çözülür.
 */
class NotificationController extends Controller
{
    public const PER_PAGE = 20;

    public const ID = '[0-9a-fA-F-]{36}';

    public function index(Request $request): View
    {
        $user = $request->user();
        $counts = $user->notifications()->toBase()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) as unread')
            ->reorder()
            ->first();
        $total = (int) ($counts->total ?? 0);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($lastPage, max(1, (int) $request->query('sayfa', 1)));

        $items = $total === 0 ? collect() : $user->notifications()->latest()->latest('id')
            ->forPage($page, self::PER_PAGE)->get(['id', 'data', 'read_at', 'created_at']);
        $paginator = new LengthAwarePaginator($items, $total, self::PER_PAGE, $page, [
            'path' => route('notifications.index'),
            'pageName' => 'sayfa',
        ]);

        return view('notifications.index', [
            'groups' => NotificationGroups::group($items, BusinessDate::today()),
            'paginator' => $paginator,
            'unread' => (int) ($counts->unread ?? 0),
        ]);
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $this->find($request, $id)->markAsRead();

        return back(fallback: route('notifications.index'));
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $this->find($request, $id);
        $notification->markAsRead();
        $path = NotificationResource::internalPath($notification->data['url'] ?? null);

        return $path === null ? redirect()->route('notifications.index') : redirect()->to(url($path));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('status', __('notifications.toast.allRead'));
    }

    private function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->first() ?? abort(404);
    }
}
