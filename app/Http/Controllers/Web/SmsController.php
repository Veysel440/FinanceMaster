<?php

namespace App\Http\Controllers\Web;

use App\Actions\Sms\CommitSms;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sms\PreviewSmsRequest;
use App\Http\Requests\Web\CommitSmsForm;
use App\Http\Requests\Web\PreviewSmsForm;
use App\Http\Resources\Sms\SmsPreviewItemResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\Project;
use App\Models\SmsPattern;
use App\Services\Sms\SmsPreview;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SMS ile kayıt: yapıştır → oku → kontrol et → kaydet.
 *
 * SMS metni sunucuda hiçbir yerde tutulmaz (ne önbellekte ne oturumda):
 * önizleme yönlendirmesiz aynı yanıtta çizilir, her SMS formda gizli alanda
 * taşınır ve kayıtta sunucuda yeniden çözümlenir (CommitSms). Hata olursa
 * önizleme yine aynı yanıtta, kullanıcının seçimleri ve hatalarıyla yeniden
 * çizilir. Doğrulama kodu (OTP) içeren SMS'in metni sayfaya geri yazılmaz.
 */
class SmsController extends Controller
{
    private const SEALED = 'gizli:';

    public function index(Request $request): View
    {
        return $this->page($request);
    }

    public function preview(PreviewSmsForm $request, SmsPreview $preview): View
    {
        $messages = PreviewSmsForm::split((string) $request->validated('text'));
        $skipped = max(0, count($messages) - PreviewSmsRequest::MAX_MESSAGES);
        $messages = array_slice($messages, 0, PreviewSmsRequest::MAX_MESSAGES);

        return $this->page($request, [
            'messages' => $messages,
            'as_of' => $preview->asOf((int) $request->user()->id), // Önizlemeden önce okunur.
            'items' => self::items($preview->preview((int) $request->user()->id, $messages)),
            'skipped' => $skipped,
        ]);
    }

    public function commit(CommitSmsForm $request, CommitSms $commit): RedirectResponse|Response
    {
        $userId = (int) $request->user()->id;
        /** @var list<array<string, mixed>> $items */
        $items = array_values($request->validated('items'));

        try {
            // Aynı kullanıcının iki kaydı sırayla: çift tıkta ikincisi "zaten kaydedildi" görür.
            $result = Cache::lock('sms-commit:'.$userId, 30)->block(10, fn () => $commit->handle($userId, $items, asOf: $request->filled('as_of') ? $request->integer('as_of') : null));
        } catch (ValidationException $e) {
            return $this->redraw($request, $e->errors());
        } catch (LockTimeoutException) {
            return $this->redraw($request, ['form' => [__('sms.summary.failed')]]);
        }

        return redirect()->route('transactions.index')->with('status', trim(__('sms.summary.done', $result).' '.trans_choice('sms.summary.corrected', $result['corrected'], ['count' => $result['corrected']])));
    }

    public function destroyPattern(Request $request, int $pattern): RedirectResponse
    {
        $model = SmsPattern::where('user_id', $request->user()->id)->whereKey($pattern)->first() ?? abort(404);
        $model->delete();

        return redirect()->to(route('sms.index').'#bicimler')->with('status', __('sms.patterns.deleted'));
    }

    /**
     * Kayıt formunu, gönderilen SMS'ler yeniden okunarak seçimler ve hatalarla çizer.
     * Hata anahtarları API'nin `items.k.alan` biçiminden formdaki `sms.i.alan` biçimine çevrilir.
     *
     * @param  array<string, array<int, string>|string>  $errors
     */
    public function redraw(Request $request, array $errors): Response
    {
        $rows = (array) $request->input('sms', []);
        ksort($rows);
        $messages = [];
        $picks = [];
        $position = [];
        foreach ($rows as $key => $row) {
            if (is_array($row) && is_string($row['message'] ?? null) && count($messages) < PreviewSmsRequest::MAX_MESSAGES) {
                $position[$key] = count($messages);
                $messages[] = $row['message'];
                $picks[] = $row;
            }
        }

        $origin = $request instanceof CommitSmsForm ? $request->origin : [];
        $bag = new MessageBag;
        $preview = app(SmsPreview::class);
        // Başka bir hatada eski değer kalır: arada eklenen kayıt sonraki gönderimde yine yakalanır.
        $asOf = $request->filled('as_of') ? $request->integer('as_of') : null;
        foreach ($errors as $key => $list) {
            $target = 'form';
            if (preg_match('/^items\.(\d+)\.(\w+)/', (string) $key, $m) === 1 && isset($origin[(int) $m[1]], $position[$origin[(int) $m[1]]])) {
                $target = 'sms.'.$position[$origin[(int) $m[1]]].'.'.$m[2];
                if ($m[2] === 'as_of') {
                    // Seçimi kullanıcı yeniden onaylar.
                    unset($picks[$position[$origin[(int) $m[1]]]]['include'], $picks[$position[$origin[(int) $m[1]]]]['action']);
                    $asOf = $preview->asOf((int) $request->user()->id);
                }
            }
            foreach ((array) $list as $message) {
                $bag->add($target, (string) $message);
            }
        }

        $view = $this->page($request, [
            'messages' => $messages,
            'as_of' => $asOf,
            'items' => self::items($preview->preview((int) $request->user()->id, $messages)),
            'picks' => $picks,
            'skipped' => 0,
        ])->with('errors', (new ViewErrorBag)->put('default', $bag));

        return response($view, 422);
    }

    /** Gizlilik modunda SMS metni formda şifreli taşınır; tutar sayfa kaynağında da görünmez. */
    public static function seal(string $message): string
    {
        return self::SEALED.Crypt::encryptString($message);
    }

    public static function unseal(mixed $message): mixed
    {
        if (! is_string($message) || ! str_starts_with($message, self::SEALED)) {
            return $message;
        }
        try {
            return Crypt::decryptString(substr($message, strlen(self::SEALED)));
        } catch (DecryptException) {
            return null; // Değiştirilmiş alan: boş ileti gibi doğrulamadan geçmez.
        }
    }

    /**
     * Önizleme kalemleri API yanıtıyla aynı biçimde: her alan her zaman vardır.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function items(array $items): array
    {
        return array_map(fn (array $item) => (new SmsPreviewItemResource($item))->resolve(), $items);
    }

    /** @param  array<string, mixed>  $data */
    private function page(Request $request, array $data = []): View
    {
        $userId = (int) $request->user()->id;
        $hasItems = isset($data['items']);

        return view('sms.index', [
            'items' => null,
            'messages' => [],
            'as_of' => null,
            'picks' => [],
            'skipped' => 0,
            ...$data,
            'patterns' => SmsPattern::where('user_id', $userId)->orderByDesc('last_used_at')->orderByDesc('id')->get(),
            'accounts' => $hasItems ? Account::where('user_id', $userId)->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'currency']) : collect(),
            'categories' => $hasItems ? Category::where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))->orderBy('name')->get(['id', 'name']) : collect(),
            'projects' => $hasItems ? Project::listOf($userId) : collect(),
        ]);
    }
}
