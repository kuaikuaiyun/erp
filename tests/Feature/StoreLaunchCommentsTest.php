<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DailyStoreLaunch;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StoreLaunchCommentsTest extends TestCase
{
    private string $assistant = '/assistant/daily-submissions/store-launches/1/comments';
    private string $operation = '/operation/daily-submissions/store-launch/1/comments';
    private DailyStoreLaunch $launch;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.launch_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'launch_test']);
        Schema::connection('launch_test')->create('daily_store_launches', function (Blueprint $table) {
            $table->id();
            $table->integer('operation_department_id');
            $table->integer('operator_user_id');
            $table->integer('processed_by');
            $table->string('status');
            $table->string('response_text')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_19_000001_create_daily_store_launch_comments.php'))->up();
        $this->launch = DailyStoreLaunch::create(['operator_user_id' => 15, 'operation_department_id' => 7,
            'processed_by' => 18, 'status' => 'processing']);
        $this->mock(AssistantPortalAuthorizationService::class)->shouldReceive('assertAssistantPortal')->andReturnNull();
        app(AssistantPortalAuthorizationService::class)->shouldReceive('isAssistantDepartmentMember')->andReturn(true);
        $this->mock(DailyReportDepartmentScopeService::class)->shouldReceive('visibleIdsForReview')->andReturn([7]);
    }

    private function asPortal(string $code, int $id): void
    {
        $user = $this->partialMock(AdminUser::class);
        $user->forceFill(['id' => $id, 'name' => '用户'.$id, 'username' => 'user'.$id]);
        $user->shouldReceive('isAdministrator')->andReturn(false);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn([
            'user' => $user, 'portal' => (new Portal)->forceFill(['code' => $code]),
        ]);
    }

    public function test_discussion_is_shared_and_does_not_change_processing_or_result(): void
    {
        $this->asPortal('zhuli', 19);
        $this->postJson($this->assistant, ['body' => '等待邮箱验证', 'side' => 'operation', 'author_id' => 1])
            ->assertOk()->assertJsonPath('comments.0.name', '用户19')->assertJsonPath('comments.0.role', '助理');
        $this->asPortal('daily-report', 15);
        $this->getJson($this->operation)->assertOk()->assertJsonPath('comments.0.body', '等待邮箱验证');
        $this->postJson($this->operation, ['body' => '已验证'])->assertOk()->assertJsonPath('comments.1.role', '运营');
        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertOk()->assertJsonPath('comments.1.body', '已验证');
        $row = DailyStoreLaunch::with('latestComment')->withCount('comments')->firstOrFail();
        $this->assertSame(2, $row->comments_count);
        $this->assertSame('已验证', $row->latestComment->body);
        $this->assertSame('processing', $row->status);
        $this->assertSame(18, $row->processed_by);
        $this->assertNull($row->response_text);
    }

    public function test_other_operator_and_out_of_scope_assistant_cannot_read_or_write(): void
    {
        $this->asPortal('daily-report', 16);
        $this->getJson($this->operation)->assertForbidden();
        $this->postJson($this->operation, ['body' => 'test'])->assertForbidden();
        $this->launch->update(['operation_department_id' => 8]);
        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertForbidden();
        $this->postJson($this->assistant, ['body' => 'test'])->assertForbidden();
        $this->assertSame(0, $this->launch->comments()->count());
    }

    public function test_processed_requests_allow_follow_up_without_changing_the_result(): void
    {
        $this->asPortal('daily-report', 15);
        $this->postJson($this->operation, ['body' => '原留言'])->assertOk();
        $this->launch->update(['status' => 'processed', 'response_text' => '已完成']);

        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertOk()->assertJsonPath('comments.0.body', '原留言');
        $this->postJson($this->assistant, ['body' => '请确认'])->assertOk();
        $this->asPortal('daily-report', 15);
        $this->getJson($this->operation)->assertOk()->assertJsonPath('comments.1.body', '请确认');
        $this->postJson($this->operation, ['body' => '已确认'])->assertOk();
        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertOk()->assertJsonPath('comments.2.body', '已确认');

        $row = $this->launch->refresh();
        $this->assertSame('processed', $row->status);
        $this->assertSame(18, $row->processed_by);
        $this->assertSame('已完成', $row->response_text);
    }

    public function test_rejected_requests_hide_history_and_reject_new_messages_on_both_sides(): void
    {
        $this->asPortal('daily-report', 15);
        $this->postJson($this->operation, ['body' => '原留言'])->assertOk();
        $this->launch->update(['status' => 'rejected']);
        foreach (['daily-report' => $this->operation, 'zhuli' => $this->assistant] as $code => $url) {
            $this->asPortal($code, $code === 'zhuli' ? 19 : 15);
            $this->getJson($url)->assertUnprocessable()->assertDontSee('原留言');
            $this->postJson($url, ['body' => '追加'])->assertUnprocessable();
        }
        $this->assertSame(['原留言'], $this->launch->comments()->pluck('body')->all());
    }

    public function test_empty_and_overlong_comments_are_not_saved(): void
    {
        $this->asPortal('daily-report', 15);
        foreach (['   ', str_repeat('a', 1001)] as $body) {
            $this->postJson($this->operation, compact('body'))->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->assertSame(0, $this->launch->comments()->count());
    }
}
