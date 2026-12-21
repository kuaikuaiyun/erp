<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DailyAccountOpening;
use App\Models\Portal;
use App\Models\Department;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\AssetManager\SubmissionNotificationService;
use Illuminate\Support\Facades\DB;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountOpeningTest extends TestCase
{
    private string $assistant = '/assistant/daily-submissions/account-openings/1/comments';
    private string $operation = '/operation/daily-submissions/account-opening/1/comments';
    private DailyAccountOpening $opening;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.opening_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'opening_test']);
        Schema::connection('opening_test')->create('daily_account_openings', function (Blueprint $table) {
            $table->id();
            $table->integer('operation_department_id');
            $table->integer('operator_user_id');
            $table->integer('processed_by');
            $table->string('status');
            $table->string('response_text')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_19_000003_add_daily_account_opening_domain_and_comments.php'))->up();
        $this->opening = DailyAccountOpening::create(['operator_user_id' => 15, 'operation_department_id' => 7,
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

    public function test_domain_is_required_only_for_google_and_email_is_still_required(): void
    {
        $this->asPortal('daily-report', 15);
        $owners = $this->mock(AssistantStoreOwnerService::class);
        $owners->shouldReceive('boundBusinessDepartmentForUser')->andReturn((new Department)->forceFill(['id' => 7, 'name' => '运营']));
        $owners->shouldReceive('assistantDepartmentIdsForOperationDepartment')->andReturn([1]);
        $db = DB::connection('opening_test');
        $db->statement('CREATE TABLE assistant_projects (id INTEGER, name TEXT, assistant_department_id INTEGER, is_enabled INTEGER)');
        $db->statement('CREATE TABLE assistant_advertising_agencies (id INTEGER, name TEXT, assistant_department_id INTEGER, is_enabled INTEGER, advertising_media_id INTEGER)');
        $db->statement('CREATE TABLE assistant_advertising_media (id INTEGER, name TEXT)');
        $db->statement("INSERT INTO assistant_projects VALUES (1,'Project',1,1)");
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (1,'Agency',1,1,1),(2,'Agency',1,1,2)");
        $db->statement("INSERT INTO assistant_advertising_media VALUES (1,'Google Ads'),(2,'AppLovin')");
        $saved = [];
        $this->mock(SubmissionNotificationService::class)->shouldReceive('create')->times(4)
            ->andReturnUsing(function ($model, $attributes) use (&$saved) {
                $record = new $model($attributes);
                $saved[] = $record->domain;

                return $record;
            });

        $url = '/operation/daily-submissions/account-opening';
        $data = ['quantity' => 1, 'project_id' => 1, 'agency_id' => 1];
        $this->postJson($url, $data)->assertJsonValidationErrors('email');
        $data['email'] = 'test@example.com';
        $this->postJson($url, $data)->assertJsonValidationErrors(['domain' => 'Google 开户必须填写域名。']);
        $this->postJson($url, $data + ['domain' => '   '])->assertJsonValidationErrors('domain');
        $this->post($url, $data + ['domain' => '无'])->assertSessionHasNoErrors()->assertRedirect();
        $data['domain'] = 'example.com';
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $data['agency_id'] = 2;
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        unset($data['domain']);
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['无', 'example.com', null, null], $saved);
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
        $row = DailyAccountOpening::with('latestComment')->withCount('comments')->firstOrFail();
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
        $this->opening->update(['operation_department_id' => 8]);
        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertForbidden();
        $this->postJson($this->assistant, ['body' => 'test'])->assertForbidden();
        $this->assertSame(0, $this->opening->comments()->count());
    }

    public function test_processed_requests_allow_follow_up_without_changing_the_result(): void
    {
        $this->asPortal('daily-report', 15);
        $this->postJson($this->operation, ['body' => '原留言'])->assertOk();
        $this->opening->update(['status' => 'processed', 'response_text' => '已完成']);

        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertOk()->assertJsonPath('comments.0.body', '原留言');
        $this->postJson($this->assistant, ['body' => '请确认'])->assertOk();
        $this->asPortal('daily-report', 15);
        $this->getJson($this->operation)->assertOk()->assertJsonPath('comments.1.body', '请确认');
        $this->postJson($this->operation, ['body' => '已确认'])->assertOk();
        $this->asPortal('zhuli', 19);
        $this->getJson($this->assistant)->assertOk()->assertJsonPath('comments.2.body', '已确认');

        $row = $this->opening->refresh();
        $this->assertSame('processed', $row->status);
        $this->assertSame(18, $row->processed_by);
        $this->assertSame('已完成', $row->response_text);
    }

    public function test_rejected_requests_hide_history_and_reject_new_messages_on_both_sides(): void
    {
        $this->asPortal('daily-report', 15);
        $this->postJson($this->operation, ['body' => '原留言'])->assertOk();
        $this->opening->update(['status' => 'rejected']);
        foreach (['daily-report' => $this->operation, 'zhuli' => $this->assistant] as $code => $url) {
            $this->asPortal($code, $code === 'zhuli' ? 19 : 15);
            $this->getJson($url)->assertUnprocessable()->assertDontSee('原留言');
            $this->postJson($url, ['body' => '追加'])->assertUnprocessable();
        }
        $this->assertSame(['原留言'], $this->opening->comments()->pluck('body')->all());
    }

    public function test_empty_and_overlong_comments_are_not_saved(): void
    {
        $this->asPortal('daily-report', 15);
        foreach (['   ', str_repeat('a', 1001)] as $body) {
            $this->postJson($this->operation, compact('body'))->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->assertSame(0, $this->opening->comments()->count());
    }
}
