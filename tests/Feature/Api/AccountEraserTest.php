<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\ImportTemplate;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\Demo\DemoData;
use App\Services\Users\AccountEraser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountEraserTest extends TestCase
{
    use RefreshDatabase;

    private User $victim;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->victim = User::factory()->create(['email' => 'silinecek@example.test']);
        $this->other = User::factory()->create(['email' => 'kalacak@example.test']);

        // Gerçekçi veri: hesaplar, işlemler, transferler, kurallar, bütçeler, hedefler, denetim kaydı.
        app(DemoData::class)->populate($this->victim, 1);
        app(DemoData::class)->populate($this->other, 2);

        foreach ([$this->victim, $this->other] as $user) {
            $user->createToken('telefon');
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_CHANGED));
            DB::table('sessions')->insert([
                'id' => 'oturum-'.$user->id, 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
                'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
            ]);
            DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);
            $this->fillTablesDemoDataLeavesEmpty($user);
        }
    }

    /** Demo verisinin dokunmadığı kullanıcı tabloları: şablon, SMS izleri, tekrar anahtarı, bütçe uyarısı. */
    private function fillTablesDemoDataLeavesEmpty(User $user): void
    {
        $seed = (string) $user->id;
        (new ImportTemplate)->forceFill([
            'user_id' => $user->id, 'fingerprint' => hash('sha256', 'sablon'.$seed), 'name' => 'Banka',
            'headers' => ['Tarih', 'Tutar'], 'mapping' => [], 'invert' => false, 'uses' => 1,
        ])->save();
        (new SmsPattern)->forceFill([
            'user_id' => $user->id, 'fingerprint' => hash('sha256', 'kalip'.$seed), 'class' => 'purchase', 'roles' => [], 'uses' => 1,
        ])->save();
        (new SmsReceipt)->forceFill(['user_id' => $user->id, 'digest' => hash('sha256', 'iz'.$seed), 'created_at' => now()])->save();
        DB::table('idempotency_keys')->insert([
            'user_id' => $user->id, 'key' => 'anahtar-'.$seed, 'request_hash' => hash('sha256', $seed), 'created_at' => now(),
        ]);
        DB::table('monthly_summary_deliveries')->insert(['user_id' => $user->id, 'month' => '2026-11', 'created_at' => now()]);
        DB::table('card_payoff_plans')->insert(['user_id' => $user->id, 'monthly_minor' => 100000, 'sort' => 'rate', 'rates' => '{}', 'card_ids' => '[]', 'start_month' => '2027-01-01', 'balances' => '[0]']);
        DB::table('push_devices')->insert(['user_id' => $user->id, 'personal_access_token_id' => $user->tokens()->value('id'), 'token' => "ExponentPushToken[{$seed}]", 'platform' => 'ios']);
        DB::table('payment_reminders')->insert(['user_id' => $user->id, 'kind' => 'card', 'ref_id' => 1, 'due_on' => '2026-11-10', 'created_at' => now()]);
        $transactionId = DB::table('transactions')->where('user_id', $user->id)->value('id');
        DB::table('spending_alerts')->insert(['user_id' => $user->id, 'transaction_id' => $transactionId, 'amount_minor' => 100, 'typical_minor' => 10, 'created_at' => now()]);
        DB::table('recurring_suggestion_notices')->insert(['user_id' => $user->id, 'series_key' => str_repeat('a', 16), 'notified_at' => now(), 'created_at' => now()]);
        DB::table('budget_period_starts')->insert(['user_id' => $user->id, 'month' => '2026-12-01', 'starts_on' => '2026-12-11']);
        DB::table('financial_insights')->insert(['user_id' => $user->id, 'type' => 'income_drop', 'period' => '2026-11', 'severity' => 'medium', 'priority' => 214, 'currency' => 'TRY', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('planning_accounts')->insert(['user_id' => $user->id, 'purpose' => 'spending', 'account_id' => DB::table('accounts')->where('user_id', $user->id)->value('id')]);
        DB::table('inflation_notices')->insert(['user_id' => $user->id, 'period' => '2026-11-01', 'created_at' => now()]);
        DB::table('category_cpi_groups')->insert(['user_id' => $user->id, 'category_id' => DB::table('categories')->where('user_id', $user->id)->value('id'), 'cpi_group' => 'food']);
        $homeId = DB::table('rental_homes')->insertGetId(['user_id' => $user->id, 'name' => 'Daire', 'share_part' => 1, 'share_whole' => 1]);
        DB::table('rental_home_expenses')->insert(['user_id' => $user->id, 'rental_home_id' => $homeId, 'kind' => 'repair', 'spent_on' => '2026-06-01', 'amount_minor' => 100]);
        DB::table('rent_tax_answers')->insert(['user_id' => $user->id, 'year' => 2026, 'business' => false, 'over_limit' => false, 'other_income' => false]);
        $stockId = DB::table('stocks')->where('code', 'THYAO')->value('id') ?? DB::table('stocks')->insertGetId(['code' => 'THYAO', 'live_code' => 'THYAO', 'created_at' => now()]);
        DB::table('stock_watches')->insert(['user_id' => $user->id, 'stock_id' => $stockId, 'note' => 'not']);
        DB::table('salary_links')->insert(['user_id' => $user->id, 'recurring_rule_id' => DB::table('recurring_rules')->where('user_id', $user->id)->where('type', 'income')->value('id')]);
        DB::table('stock_days')->insert(['user_id' => $user->id, 'kind' => 'stock_ipo', 'name' => 'Yeni', 'on_date' => '2027-02-01']);
        // Otomatik birikim planı ve bir aylık çalışması (demo verisi hedefe plan kurmaz).
        $goalId = DB::table('goals')->where('user_id', $user->id)->value('id');
        $planId = DB::table('goal_autosaves')->insertGetId([
            'user_id' => $user->id, 'goal_id' => $goalId, 'mode' => 'fixed', 'amount_minor' => 100, 'day' => 1,
            'next_run_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('goal_autosave_runs')->insert(['goal_id' => $goalId, 'goal_autosave_id' => $planId, 'period' => '2026-11', 'status' => 'saved', 'ran_on' => '2026-11-01']);
        DB::table('budget_alerts')->insert([
            'budget_id' => DB::table('budgets')->where('user_id', $user->id)->value('id'), 'threshold' => 80, 'created_at' => now(),
        ]);
    }

    /**
     * Veritabanında user_id sütunu olan her tablo (ileride eklenecekler dâhil)
     * ve kullanıcıya başka yoldan bağlı tablolar için satır sayıları.
     *
     * @return array<string, int> Ada göre sıralı: tablo listesinin sırası sunucuya bağlıdır.
     */
    private function rowsOf(User $user): array
    {
        $counts = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'user_id')) {
                $counts[$table] = DB::table($table)->where('user_id', $user->id)->count();
            }
        }
        $counts['users'] = DB::table('users')->where('id', $user->id)->count();
        $counts['notifications'] = DB::table('notifications')->where('notifiable_id', $user->id)->where('notifiable_type', $user->getMorphClass())->count();
        $counts['personal_access_tokens'] = DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->where('tokenable_type', $user->getMorphClass())->count();
        $counts['password_reset_tokens'] = DB::table('password_reset_tokens')->where('email', $user->email)->count();
        $counts['budget_alerts'] = DB::table('budget_alerts')->whereIn('budget_id', DB::table('budgets')->where('user_id', $user->id)->select('id'))->count();

        ksort($counts);

        return $counts;
    }

    public function test_erase_leaves_no_row_of_the_user_in_any_table(): void
    {
        $before = $this->rowsOf($this->victim);
        // Kurulum gerçekten her tabloya veri yazmış olmalı; yoksa test hiçbir
        // şey kanıtlamaz. Yeni bir kullanıcı tablosu eklenince bu test, kurulum
        // o tabloyu da doldurana kadar kırmızı kalır.
        $empty = array_keys(array_filter($before, fn (int $count) => $count === 0));
        $this->assertSame([], $empty, 'Kurulumda boş kalan tablolar: '.implode(', ', $empty));

        $this->assertTrue(app(AccountEraser::class)->erase($this->victim));

        $left = array_filter($this->rowsOf($this->victim));
        $this->assertSame([], $left, 'Silinmeyen satırlar: '.json_encode($left));
    }

    public function test_erase_does_not_touch_other_users_or_shared_categories(): void
    {
        $otherBefore = $this->rowsOf($this->other);
        $shared = Category::whereNull('user_id')->count();
        $this->assertGreaterThan(0, $shared);

        app(AccountEraser::class)->erase($this->victim);

        $this->assertSame($otherBefore, $this->rowsOf($this->other));
        $this->assertSame($shared, Category::whereNull('user_id')->count());
    }

    public function test_profile_photo_file_is_removed(): void
    {
        $path = UploadedFile::fake()->create('foto.jpg', 10, 'image/jpeg')->store('profile-photos', 'public');
        $this->victim->forceFill(['profile_photo' => $path])->save();
        $otherPath = UploadedFile::fake()->create('diger.jpg', 10, 'image/jpeg')->store('profile-photos', 'public');
        $this->other->forceFill(['profile_photo' => $otherPath])->save();

        app(AccountEraser::class)->erase($this->victim);

        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertExists($otherPath);
    }

    public function test_guard_can_veto_the_deletion(): void
    {
        $before = $this->rowsOf($this->victim);

        $this->assertFalse(app(AccountEraser::class)->erase($this->victim, fn () => false));

        $this->assertSame($before, $this->rowsOf($this->victim));
    }

    public function test_failure_rolls_back_everything(): void
    {
        $before = $this->rowsOf($this->victim);
        // Başka kullanıcının işlemi bu kullanıcının kategorisine bağlıysa (olmaması gereken
        // durum) kategori silinemez; o ana kadar yapılan bütün silmeler geri alınmalı.
        $category = Category::where('user_id', $this->victim->id)->firstOrFail();
        DB::table('transactions')->where('user_id', $this->other->id)->limit(1)->update(['category_id' => $category->id]);

        try {
            app(AccountEraser::class)->erase($this->victim);
            $this->fail('Silme başarısız olmalıydı.');
        } catch (QueryException) {
        }

        $this->assertSame($before, $this->rowsOf($this->victim));
    }
}
