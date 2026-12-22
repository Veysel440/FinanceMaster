<?php

namespace Tests\Feature\Console;

use App\Interface\ReportRepositoryInterface;
use App\Jobs\SendMonthlySummary;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\MonthlySummaryNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonthlySummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_queues_one_job_per_user_for_last_month(): void
    {
        Queue::fake();
        User::factory()->count(3)->create();

        $this->artisan('finance:send-monthly-summaries', ['--month' => '2026-11'])->assertSuccessful();

        Queue::assertPushed(SendMonthlySummary::class, 3);
        Queue::assertPushed(SendMonthlySummary::class, fn ($job) => $job->startDate === '2026-11-01' && $job->endDate === '2026-11-30');
    }

    public function test_job_summarises_only_that_users_month_without_auth(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $other = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        foreach ([[$user, 'income', 3000, '2026-11-05'], [$user, 'expense', 1200, '2026-11-20'],
            [$user, 'expense', 999, '2026-12-01'], [$other, 'expense', 777, '2026-11-10']] as [$u, $type, $amount, $date]) {
            Transaction::factory()->create([
                'user_id' => $u->id, 'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $date,
            ]);
        }

        // Komut satırında oturum yoktur; eski kod Auth::id() kullandığı için null'a düşüyordu.
        (new SendMonthlySummary($user->id, '2026-11-01', '2026-11-30'))->handle(app(ReportRepositoryInterface::class));

        Notification::assertSentTo($user, MonthlySummaryNotification::class, function ($n) use ($user) {
            $data = $n->toArray($user);

            return str_contains($data['body'], '3.000,00') && str_contains($data['body'], '1.200,00') && $data['url'] === '/reports';
        });
    }

    public function test_job_skips_users_without_activity(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        (new SendMonthlySummary($user->id, '2026-11-01', '2026-11-30'))->handle(app(ReportRepositoryInterface::class));

        Notification::assertNothingSent();
    }

    public function test_missed_first_day_is_caught_up_but_newcomers_get_no_old_summary(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-04 09:00:00');
        $old = User::factory()->create(['created_at' => '2026-11-20']);
        User::factory()->create(['created_at' => '2026-12-02']);

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'finance:send-monthly-summaries'));
        $this->assertSame('0 8 1-7 * *', $event->expression);
        $this->artisan('finance:send-monthly-summaries')->assertSuccessful();

        Queue::assertPushed(SendMonthlySummary::class, 1);
        Queue::assertPushed(SendMonthlySummary::class, fn ($job) => $job->userId === $old->id && $job->startDate === '2026-11-01');
    }

    public function test_schedule_registers_monthly_summary(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('finance:send-monthly-summaries')->assertSuccessful();
    }
}
