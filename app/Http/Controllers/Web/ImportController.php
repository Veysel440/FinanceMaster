<?php

namespace App\Http\Controllers\Web;

use App\Actions\Import\ImportTransactions;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Api\Import\ImportController as ApiImportController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PreviewImportForm;
use App\Models\Account;
use App\Models\Category;
use App\Models\ImportTemplate;
use App\Models\Project;
use App\Services\Import\ImportDraft;
use App\Services\Import\ImportGroups;
use App\Services\Import\ImportPreview;
use App\Services\Import\InvalidStatementFile;
use App\Services\Import\Isolation\ParserBusy;
use App\Services\Import\StatementReader;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * İçe aktarma: dosya → önizleme (sunucuda şifreli taslak) → kaydet.
 *
 * Kaydederken tarayıcıdan yalnızca taslak belirteci, varsayılanı tersine
 * çevrilen satır numaraları, açıklama öbeklerinin kategorileri ve varsayılan
 * kategori gelir; tutar, tarih ve tür taslaktan okunur (ImportDraft,
 * ImportGroups). Kayıt kullanıcı başına kilitle tek sırada yapılır ve taslak
 * başarıdan sonra silinir: çift tık ya da ikinci sekme ikinci kez yazamaz.
 */
class ImportController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $draft = ImportDraft::get($userId);

        return view('import.index', [
            'accounts' => Account::where('user_id', $userId)->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'currency', 'type']),
            'templates' => ImportTemplate::where('user_id', $userId)->orderByDesc('last_used_at')->orderByDesc('id')->get(),
            'draft' => $draft,
            'groups' => $draft === null ? [] : ImportGroups::groups($draft['rows']),
            'categories' => $draft === null ? collect() : $this->categories($userId),
            'projectNames' => $draft === null ? collect() : Project::where('user_id', $userId)->pluck('name', 'id'),
        ]);
    }

    public function preview(PreviewImportForm $request, StatementReader $reader, ImportPreview $preview): RedirectResponse
    {
        $user = $request->user();
        $account = Account::whereKey($request->integer('account_id'))->where('user_id', $user->id)->firstOrFail();
        $mapping = $request->boolean('eslesme')
            ? $request->safe()->only(['date_column', 'description_column', 'amount_column', 'debit_column', 'credit_column', 'invert'])
            : [];

        try {
            $result = $reader->read((string) file_get_contents($request->file('file')->getRealPath()), $account, $mapping);
        } catch (InvalidStatementFile $e) {
            return back()->withInput()->withErrors(['file' => ApiImportController::message($e->reason)], 'upload');
        } catch (ParserBusy) {
            return back()->withInput()->withErrors(['file' => __('web.import.busy')], 'upload');
        }

        ImportDraft::put((int) $user->id, [
            'account_id' => (int) $account->id,
            'account_name' => (string) $account->name,
            'currency' => (string) $account->currency,
            'source' => $result['source'],
            'headers' => array_map('strval', $result['headers']),
            'mapping' => $result['mapping'],
            'template' => $result['template'],
            'date_format' => $result['date_format'],
            'truncated' => (bool) $result['truncated'],
            'statement' => $result['statement'],
            ...$this->annotated($preview, $account, $result['rows']),
        ]);

        return redirect()->to(route('import.index').'#onizleme');
    }

    /**
     * Hesaptaki kayıtlarla karşılaştırılmış satırlar ve karşılaştırma anı.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{as_of: string, rows: list<array<string, mixed>>}
     */
    private function annotated(ImportPreview $preview, Account $account, array $rows): array
    {
        $asOf = $preview->asOf($account);

        return ['as_of' => $asOf, 'rows' => array_map(fn (array $r) => [
            'line' => (int) $r['line'], 'date' => $r['date'], 'description' => $r['description'], 'type' => $r['type'],
            'amount' => $r['amount'], 'error' => $r['error'], 'duplicate' => (bool) $r['duplicate'],
            'duplicate_reason' => $r['duplicate_reason'], 'uncertain' => $r['uncertain'], 'recurring' => $r['recurring'], 'expected' => $r['expected'], 'installment' => $r['installment'],
            'category_id' => $r['category_id'] === null ? null : (int) $r['category_id'],
            'project_id' => $r['project_id'],
            'rule' => $r['rule_id'] !== null, 'original_description' => $r['original_description'],
        ], $preview->annotate($account, $rows))];
    }

    public function commit(Request $request, ImportTransactions $import, ImportPreview $preview): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:40'],
            'flip' => ['sometimes', 'array', 'max:2000'],
            'flip.*' => ['integer', 'min:0'],
            'recurring' => ['sometimes', 'array', 'max:2000'],
            'recurring.*' => ['nullable', 'in:correct,add,skip'],
            'link' => ['sometimes', 'array', 'max:2000'],
            'link.*' => ['boolean'],
            'group' => ['sometimes', 'array', 'max:'.ImportGroups::MAX_GROUPS],
            'group.*' => ['nullable', 'integer'],
            'default_category' => ['nullable', 'integer'],
        ]);

        try {
            return Cache::lock(ImportDraft::lockName($userId), 30)->block(10, function () use ($userId, $validated, $import, $preview) {
                $draft = ImportDraft::get($userId, $validated['token']);
                if ($draft === null) {
                    return redirect()->route('import.index')->withErrors(['form' => __('web.import.expired')]);
                }

                $groupDefault = array_column(ImportGroups::groups($draft['rows']), 'category_id', 'key');
                $choice = array_map(fn ($v) => $v === null ? null : (int) $v, array_intersect_key($validated['group'] ?? [], $groupDefault));
                // Düzenli kayıtla farklı tutarda eşleşen satırda seçim zorunludur; tutar ve kayıt taslaktan okunur.
                $flip = array_map('intval', $validated['flip'] ?? []);
                $updates = [];
                $unanswered = 0;
                foreach (array_filter($draft['rows'], fn (array $r) => ($r['recurring'] ?? null) !== null) as $row) {
                    $answer = $validated['recurring'][$row['line']] ?? null;
                    $flip = array_values(array_diff($flip, [$row['line']]));
                    match ($answer) {
                        'correct' => $updates[] = ['transaction_id' => (int) $row['recurring']['transaction_id'], 'amount' => (string) $row['amount']],
                        'add' => $flip[] = (int) $row['line'],
                        'skip' => null,
                        default => $unanswered++,
                    };
                }
                if ($unanswered > 0) {
                    return redirect()->to(route('import.index').'#onizleme')->withInput()
                        ->withErrors(['form' => trans_choice('web.import.recurringUnanswered', $unanswered, ['count' => $unanswered])]);
                }
                $plan = ImportGroups::plan(
                    $draft['rows'],
                    $flip,
                    $choice,
                    $groupDefault,
                    isset($validated['default_category']) ? (int) $validated['default_category'] : null,
                    array_keys(array_filter($validated['link'] ?? [], fn ($v) => ! filter_var($v, FILTER_VALIDATE_BOOLEAN))),
                );

                if ($plan['missing'] > 0) {
                    return redirect()->to(route('import.index').'#onizleme')->withInput()
                        ->withErrors(['form' => trans_choice('import.summary.missingCategory', $plan['missing'], ['count' => $plan['missing']])]);
                }
                if ($plan['rows'] === [] && $updates === []) {
                    return redirect()->to(route('import.index').'#onizleme')->withInput()
                        ->withErrors(['form' => trans_choice('import.summary.selected', 0, ['count' => 0])]);
                }

                // Kullanılan eşleme şablon olarak öğrenilir (API istemcisiyle aynı kural).
                $template = $draft['mapping']['date_column'] !== null
                    ? ['headers' => $draft['headers'], 'mapping' => $draft['mapping'], 'name' => in_array($draft['template']['source'], ['guess', 'manual'], true) ? null : $draft['template']['name']]
                    : null;

                try {
                    $count = $import->handle($userId, (int) $draft['account_id'], $plan['rows'], $template, $draft['as_of'] ?? null, $updates);
                } catch (DomainConflict $e) {
                    // Aynı kayıtlar bu arada eklenmiş: satırlar yeniden işaretlenir, seçimi kullanıcı yeniden onaylar.
                    $rows = array_map(fn (array $r) => [...$r, 'description' => $r['original_description'] ?? $r['description']], $draft['rows']);
                    ImportDraft::put($userId, [...$draft, ...$this->annotated($preview, Account::findOrFail($draft['account_id']), $rows)]);

                    return redirect()->to(route('import.index').'#onizleme')->withErrors(['form' => $e->getMessage()]);
                } catch (ValidationException $e) {
                    // Bölünmüş kaydın payları yeni tutara sığmıyorsa nedeni söylenir.
                    return redirect()->to(route('import.index').'#onizleme')->withInput()->withErrors(['form' => $e->errors()['amount'][0] ?? __('import.summary.failed')]);
                }

                ImportDraft::forget($userId);

                return redirect()->route('transactions.index')->with('status', trim(trans_choice('import.summary.done', $count, ['count' => $count]).' '.trans_choice('sms.summary.corrected', count($updates), ['count' => count($updates)])));
            });
        } catch (LockTimeoutException) {
            return redirect()->route('import.index')->withErrors(['form' => __('web.import.busy')]);
        }
    }

    public function discard(Request $request): RedirectResponse
    {
        ImportDraft::forget((int) $request->user()->id);

        return redirect()->route('import.index');
    }

    public function destroyTemplate(Request $request, int $template): RedirectResponse
    {
        $model = ImportTemplate::where('user_id', $request->user()->id)->whereKey($template)->first() ?? abort(404);
        $model->delete();

        return redirect()->to(route('import.index').'#sablonlar')->with('status', __('import.templates.deleted'));
    }

    /** @return Collection<int, Category> */
    private function categories(int $userId)
    {
        return Category::where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))
            ->orderBy('name')->get(['id', 'name']);
    }
}
