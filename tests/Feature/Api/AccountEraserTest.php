<?php

namespace Tests\Feature\Api;

use App\Models\Category;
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
        }
    }

    /**
     * Veritabanında user_id sütunu olan her tablo (ileride eklenecekler dâhil)
     * ve kullanıcıya başka yoldan bağlı tablolar için satır sayıları.
     *
     * @return array<string, int>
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

        return $counts;
    }

    public function test_erase_leaves_no_row_of_the_user_in_any_table(): void
    {
        $before = $this->rowsOf($this->victim);
        // Kurulum gerçekten her yere veri yazmış olmalı; yoksa test hiçbir şey kanıtlamaz.
        foreach (['transactions', 'accounts', 'transfers', 'budgets', 'goals', 'goal_contributions', 'recurring_rules', 'audit_logs', 'categories', 'sessions', 'notifications', 'personal_access_tokens', 'password_reset_tokens'] as $table) {
            $this->assertGreaterThan(0, $before[$table], "Kurulumda {$table} boş.");
        }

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
