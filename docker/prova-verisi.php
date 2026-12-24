<?php

/*
 * Yedek ve geri yükleme provasının verisi (CI). tinker içinde çalışır:
 *
 *   docker compose exec -T app php artisan tinker --execute="$(tail -n +2 docker/prova-verisi.php)"
 *
 * Demo verisine, geri yüklemeyi bozabilecek kayıtları ekler: ters kayıtlar
 * (biri asıl harcamadan önceki satırda), kart ayarı geçmişi, döviz bozdurma.
 */

use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transfers\CreateTransfer;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Demo\DemoData;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

$user = User::forceCreate(['name' => 'Prova', 'email' => 'prova-'.bin2hex(random_bytes(4)).'@example.test', 'password' => bin2hex(random_bytes(16))])->refresh();
app(DemoData::class)->populate($user, 2);
$today = BusinessDate::todayString();
$reverse = app(ReverseTransaction::class);
$account = fn (string $name) => Account::where('user_id', $user->id)->where('name', $name)->sole();

// Bölünmüş harcamanın kısmi iadesi ve iptali.
$split = Transaction::where('user_id', $user->id)->has('splits')->firstOrFail();
$reverse->refund($split, ['amount' => '50.00', 'date' => $today]);
$reverse->handle($split, Money::ofMinor(1000, $split->amount->currency), CarbonImmutable::parse($today), ReversalReason::BankCancellation);

// Gelirden çevrilen iade: ters kaydın kimliği asıl harcamanınkinden küçüktür.
$row = ['user_id' => $user->id, 'account_id' => $account('Maaş hesabı')->id, 'category_id' => $split->category_id, 'date' => $today];
$income = Transaction::create([...$row, 'type' => 'income', 'amount' => '75.00', 'description' => 'İade']);
$expense = Transaction::create([...$row, 'type' => 'expense', 'amount' => '200.00', 'description' => 'Prova harcaması']);
$reverse->fromIncome($expense, $income);

// Aynı gün yapılan değişiklik ilk ayarı düzeltir; geçmiş oluşsun diye ilki eskiye alınır.
DB::table('card_cycles')->where('account_id', $account('Kredi kartı')->id)->update(['effective_from' => $user->created_at->subMonths(6)->toDateString()]);
app(AccountService::class)->update($account('Kredi kartı'), ['statement_day' => 31, 'due_shift' => 'after']);
app(CreateTransfer::class)->handle($user->id, ['from_account_id' => $account('Dolar hesabı')->id, 'to_account_id' => $account('Maaş hesabı')->id, 'amount' => '100', 'to_amount' => '4125', 'date' => $today]);

$counts = [
    'proje' => DB::table('projects')->count(),
    'bölme' => DB::table('transaction_splits')->count(),
    'ters kayıt' => DB::table('transactions')->whereNotNull('reverses_transaction_id')->count(),
    'önceki satırdaki ters kayıt' => DB::table('transactions')->whereColumn('reverses_transaction_id', '>', 'id')->count(),
    'değişmiş kart ayarı' => DB::table('card_cycles')->groupBy('account_id')->havingRaw('COUNT(*) > 1')->pluck('account_id')->count(),
    'döviz bozdurma' => DB::table('transfers')->whereColumn('to_currency', '<>', 'currency')->count(),
];
echo json_encode($counts, JSON_UNESCAPED_UNICODE), PHP_EOL, in_array(0, $counts, true) ? 'PROVA VERİSİ EKSİK' : 'PROVA VERİSİ HAZIR', PHP_EOL;
