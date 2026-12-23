<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_lifecycle_is_recorded_with_changed_fields_only(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = ['category_id' => $category->id, 'type' => 'expense', 'amount' => '120.00', 'date' => '2026-12-01'];

        $id = $this->actingAs($user)->postJson('/api/v1/transactions', $payload)->assertCreated()->json('data.id');
        $this->actingAs($user)->putJson("/api/v1/transactions/{$id}", [...$payload, 'amount' => '95.50'])->assertOk();
        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$id}")->assertOk();

        $logs = AuditLog::where('subject_type', 'transaction')->where('subject_id', $id)->orderBy('id')->get();

        $this->assertSame(['transaction.created', 'transaction.updated', 'transaction.deleted'], $logs->pluck('action')->all());
        $this->assertSame(12000, $logs[0]->after['amount_minor']);
        $this->assertSame(['amount_minor' => 12000], $logs[1]->before);
        $this->assertSame(['amount_minor' => 9550], $logs[1]->after);
        $this->assertSame(9550, $logs[2]->before['amount_minor']);
        $this->assertNull($logs[2]->after);
        $this->assertNotNull($logs[0]->request_id);
    }

    public function test_update_without_changes_writes_no_entry(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = ['category_id' => $category->id, 'type' => 'income', 'amount' => '10', 'date' => '2026-12-01'];

        $id = $this->actingAs($user)->postJson('/api/v1/transactions', $payload)->json('data.id');
        $this->actingAs($user)->putJson("/api/v1/transactions/{$id}", $payload)->assertOk();

        $this->assertSame(['transaction.created'], AuditLog::where('subject_id', $id)->where('subject_type', 'transaction')->pluck('action')->all());
    }

    public function test_entries_are_append_only(): void
    {
        $user = User::factory()->create();
        $log = AuditLog::create(['user_id' => $user->id, 'action' => 'x.created', 'subject_type' => 'x', 'subject_id' => 1]);

        try {
            $log->update(['action' => 'x.deleted']);
            $this->fail('Denetim kaydı güncellenebildi.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_endpoint_lists_only_own_history(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $other->id]);
        $this->actingAs($other)->postJson('/api/v1/transactions', [
            'category_id' => $category->id, 'type' => 'expense', 'amount' => '1', 'date' => '2026-12-01',
        ])->assertCreated();

        $this->actingAs($user)->getJson('/api/v1/audit-log')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->getJson('/api/v1/audit-log')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'transaction.created');
    }

    /** Kayıt yazan kodda yeni bir tür eklenince süzgeç geride kalmasın. */
    public function test_filter_accepts_every_recorded_subject_type(): void
    {
        $written = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = (string) file_get_contents((string) $file);
            preg_match_all("/(?:audit->(?:created|createdMany|updated|deleted)\(\s*|audit->record\('[^']+',\s*|'subject_type' => )'([a-z_]+)'/", $source, $found);
            $written = [...$written, ...$found[1]];
        }
        $written = array_values(array_unique($written));
        sort($written);
        $this->assertSame(AuditLog::SUBJECTS, $written);

        $user = User::factory()->create();
        AuditLog::create(['user_id' => $user->id, 'action' => 'loan.created', 'subject_type' => 'loan', 'subject_id' => 7]);
        AuditLog::create(['user_id' => $user->id, 'action' => 'goal.created', 'subject_type' => 'goal', 'subject_id' => 7]);
        $this->actingAs($user)->getJson('/api/v1/audit-log?subject_type=loan&subject_id=7')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'loan.created');
        $this->getJson('/api/v1/audit-log?subject_type=password&subject_id=7')->assertUnprocessable();
    }
}
