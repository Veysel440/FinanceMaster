<?php

namespace App\Services\Stocks;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Domain\Money\Currency;
use App\Models\Stock;
use App\Models\Transaction;
use App\Services\CategoryService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Temettü (ADR 0081): hisseye bağlı TL gelir işlemi. Ayrı tablosu yoktur; tutarı ve günü işlemden düzeltilir. */
final class StockDividends
{
    public function __construct(
        private CreateTransaction $create,
        private UpdateTransaction $update,
        private CategoryService $categories,
    ) {}

    /** @param  array{account_id: int, amount: string, date: string, description: string|null}  $data */
    public function create(int $userId, Stock $stock, array $data): Transaction
    {
        return DB::transaction(fn () => $this->create->handle($userId, [
            ...$data,
            'description' => $data['description'] ?? __('stocks.dividend.description', ['code' => $stock->code]),
            'type' => 'income',
            'category_id' => $this->categories->dividend($userId)->id,
            'stock_id' => $stock->id,
        ]));
    }

    /** Kayıtlı geliri hisseye bağlar ya da bağını kaldırır; gelirin kendisi değişmez. */
    public function link(Transaction $income, ?int $stockId): void
    {
        $this->update->handle($income, ['stock_id' => $stockId]);
    }

    /** @param  list<int>  $stockIds Bu hisselerin temettü toplamı, kuruş. */
    public function total(int $userId, array $stockIds): int
    {
        return (int) Transaction::where('user_id', $userId)->whereIn('stock_id', $stockIds)->sum('amount_minor');
    }

    /** @return Collection<int, Transaction> Hissenin temettüleri, yeniden eskiye. */
    public function of(int $userId, int $stockId): Collection
    {
        return Transaction::with('account')->where('user_id', $userId)->where('stock_id', $stockId)->orderByDesc('date')->orderByDesc('id')->get();
    }

    /** @return Collection<int, Transaction> Temettü olabilecek, hisseye bağlanmamış son TL gelirler. */
    public static function incomesFor(int $userId, int $limit = 30): Collection
    {
        return Transaction::with('category')->where('user_id', $userId)->where('type', 'income')->where('currency', Currency::TRY->value)->whereNull('stock_id')
            ->orderByDesc('date')->orderByDesc('id')->limit($limit)->get();
    }
}
