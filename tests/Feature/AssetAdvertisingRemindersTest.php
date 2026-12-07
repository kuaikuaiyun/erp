<?php

namespace Tests\Feature;

require_once __DIR__.'/AssetRemindersTest.php';

use App\Models\AdminUser;
use App\Portals\AssetManager\ReminderAdvertisingService;
use App\Portals\AssetManager\ReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AssetAdvertisingRemindersTest extends TestCase
{
    use AssetRemindersEnvironment;

    private function report(AdminUser $owner, string $source = 'operation', string $date = '2026-11-18', array $extra = []): int
    {
        $table = $source === 'operation' ? 'operation_reports' : 'fashion_advertising_reports';
        $key = $source === 'operation' ? 'operator_user_id' : 'submitter_id';
        $values = [$key => $owner->id, 'report_date' => $date, 'status' => 'pending', 'created_at' => now('UTC'), 'updated_at' => now('UTC')];
        if ($source !== 'operation') $values['project_code'] = $source;
        return DB::table($table)->insertGetId(array_replace($values, $extra));
    }

    private function summary(object $rule): array
    {
        return app(ReminderAdvertisingService::class)->summary([$rule], now('Asia/Shanghai'));
    }

    public function test_any_of_five_systems_completes_member_and_all_statuses_count(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        foreach (['operation', 'fuzhuang', 'baokuan-fashion', 'baokuan-general', 'danbao-general'] as $i => $source) {
            $person = $this->hrMember($this->teamA);
            $this->report($person, $source, extra: ['status' => ['pending', 'approved', 'rejected'][$i % 3]]);
        }
        $missing = $this->hrMember($this->teamA);
        $summary = $this->summary($rule);
        $this->assertSame(1, $summary['count']);
        $this->assertSame([$missing->id], array_column($summary['departments'][$this->teamA->id], 'id'));
        $this->assertSame('2026-11-18', $summary['date']);
        Http::assertNothingSent();
    }

    public function test_cross_department_and_cross_source_members_are_deduplicated(): void
    {
        $group = $this->reminderGroup();
        $a = $this->reminderRule($group); $b = $this->reminderRule($group, ['department_id' => $this->teamB->id]);
        $member = $this->hrMember($this->teamA); $member->roles()->attach($this->teamB->id, ['position' => 'member']);
        $service = app(ReminderAdvertisingService::class);
        $summary = $service->summary([$b, $a], now('Asia/Shanghai'));
        $this->assertSame(1, $summary['count']);
        $this->assertSame([$this->teamA->id, $this->teamB->id], array_keys($summary['departments']));
        foreach ($summary['departments'] as $members) $this->assertSame([$member->id], array_column($members, 'id'));
        $this->report($member); $this->report($member, 'fuzhuang');
        $completed = $service->summary([$a, $b], now('Asia/Shanghai'));
        $this->assertSame(0, $completed['count']); $this->assertSame([], $completed['departments']);
    }

    public function test_exempt_people_follow_rule_scope_in_preview_and_scheduled_delivery(): void
    {
        $group = $this->reminderGroup();
        $exempt = $this->hrMember($this->teamA);
        $missing = $this->hrMember($this->teamA);
        $otherTeam = $this->hrMember($this->teamB);
        $outsideScope = $this->hrMember($this->outside);

        $options = collect($this->getJson($this->remindersUrl.'/options?advertising_members=1')
            ->assertOk()->json('advertising_members'))->keyBy('id');
        $this->assertSame([$this->teamA->id], $options[$exempt->id]['department_ids']);
        $this->assertFalse($options->has($outsideScope->id));

        $this->postJson($this->remindersUrl.'/rules', $this->ruleValues($group, ['exempt_user_ids' => [$otherTeam->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('exempt_user_ids');
        $id = $this->postJson($this->remindersUrl.'/rules', $this->ruleValues($group, ['exempt_user_ids' => [$exempt->id]]))
            ->assertOk()->json('id');
        $message = $this->getJson($this->remindersUrl.'/rules/'.$id.'/preview')->assertOk()->json('message');
        $this->assertStringContainsString('本次未填写：1 人', $message);
        $this->assertStringContainsString($missing->name, $message);
        $this->assertStringNotContainsString($exempt->name, $message);

        $update = $this->ruleValues($group, ['version' => 1, 'exempt_user_ids' => [$exempt->id, $missing->id]]);
        $this->putJson($this->remindersUrl.'/rules/'.$id, $update)->assertOk();
        $this->assertSame(0, app(ReminderService::class)->process(now('Asia/Shanghai')));
        $this->assertSame('skipped', DB::table('asset_reminder_runs')->first()->status);
        Http::assertNothingSent();

        $update = $this->ruleValues($group, ['version' => 2, 'exempt_user_ids' => []]);
        $this->putJson($this->remindersUrl.'/rules/'.$id, $update)->assertOk();
        $this->assertSame(2, $this->summary(DB::table('asset_reminder_rules')->find($id))['count']);
    }

    public function test_person_exempt_from_one_rule_still_counts_in_the_other_department(): void
    {
        $group = $this->reminderGroup();
        $shared = $this->hrMember($this->teamA);
        $shared->roles()->attach($this->teamB->id, ['position' => 'member']);
        $a = $this->reminderRule($group, ['exempt_user_ids' => [$shared->id]]);
        $b = $this->reminderRule($group, ['department_id' => $this->teamB->id]);

        $summary = app(ReminderAdvertisingService::class)->summary([$a, $b], now('Asia/Shanghai'));
        $this->assertSame(1, $summary['count']);
        $this->assertSame([$this->teamB->id], array_keys($summary['departments']));
        $this->assertSame([$shared->id], array_column($summary['departments'][$this->teamB->id], 'id'));
    }

    public function test_one_rule_lists_member_in_each_selected_department_but_not_unselected_memberships(): void
    {
        $rule = $this->reminderRule($this->reminderGroup(), ['department_ids' => [$this->teamA->id, $this->teamB->id]]);
        $shared = $this->hrMember($this->teamA);
        $shared->roles()->attach($this->teamB->id, ['position' => 'member']);
        $shared->roles()->attach($this->outside->id, ['position' => 'member']);
        $single = $this->hrMember($this->teamA);
        $summary = $this->summary($rule);
        $this->assertSame(2, $summary['count']);
        $this->assertSame([$shared->id, $single->id], array_column($summary['departments'][$this->teamA->id], 'id'));
        $this->assertSame([$shared->id], array_column($summary['departments'][$this->teamB->id], 'id'));
        $this->assertArrayNotHasKey($this->outside->id, $summary['departments']);
        $message = app(ReminderService::class)->build([$rule], now('Asia/Shanghai'), 1, false, true)['text'];
        $this->assertStringContainsString('本次未填写：2 人', $message);
        $this->assertStringNotContainsString('按账号去重', $message);
        $this->assertStringContainsString('Team A（2人）', $message);
        $this->assertStringContainsString('Team B（1人）', $message);
        $this->report($shared, 'fuzhuang');
        $completed = $this->summary($rule);
        $this->assertSame(1, $completed['count']);
        $this->assertArrayNotHasKey($this->teamB->id, $completed['departments']);
        $this->assertSame([$single->id], array_column($completed['departments'][$this->teamA->id], 'id'));
    }

    public function test_scheduled_reminder_runs_without_the_monthly_roster_table(): void
    {
        $this->reminderRule($this->reminderGroup());
        $this->hrMember($this->teamA);
        Schema::drop('asset_advertising_reminder_days');

        $this->assertSame(0, app(ReminderService::class)->process(now('Asia/Shanghai')));
        $run = DB::table('asset_reminder_runs')->first();
        $this->assertSame('accepted', $run->status);
        $this->assertSame('2026-11-19', $run->data_date);
        $this->assertSame('2026-11-18', json_decode($run->snapshot, true)['date']);
        $this->assertStringNotContainsString('本月当前仍未提交', $run->message);
        $this->assertStringNotContainsString('统计期间', $run->message);
    }

    public function test_only_active_employed_selected_members_are_expected_without_order_requirements(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $eligible = $this->hrMember($this->teamA);
        $disabled = $this->hrMember($this->teamA); $disabled->forceFill(['status' => 0])->save();
        $resigned = $this->hrMember($this->teamA); $resigned->forceFill(['employment_status' => 'resigned'])->save();
        $newHire = $this->hrMember($this->teamA); $newHire->forceFill(['hired_at' => '2026-11-19'])->save();
        $departed = $this->hrMember($this->teamA); $departed->forceFill(['resigned_at' => '2026-11-18'])->save();
        $this->hrMember($this->outside);
        $queries = []; DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $summary = $this->summary($rule);
        $this->assertSame(1, $summary['count']);
        $this->assertSame($eligible->id, $summary['departments'][$this->teamA->id][0]['id']);
        $this->assertStringNotContainsString('logistics', implode(' ', $queries));
    }

    public function test_all_positions_are_checked_when_the_account_belongs_to_selected_department(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $this->hrMember($this->teamA, 'manager');
        $this->hrMember($this->teamA, 'deputy');
        $this->hrMember($this->teamA, 'member');
        $this->hrOwner->roles()->attach($this->teamA->id, ['position' => 'member']);
        $this->assertSame(4, $this->summary($rule)['count']);
    }

    public function test_report_business_date_owner_and_soft_deletion_determine_completion(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $a = $this->hrMember($this->teamA); $b = $this->hrMember($this->teamA);
        // A clicked submit on B's behalf; only B has completed.
        $this->report($b, extra: ['submitted_by' => $a->id]);
        $this->report($a, date: '2026-11-17');
        $this->report($a, date: '2026-11-19');
        $deleted = $this->report($a, 'fuzhuang', extra: ['deleted_at' => now('UTC')]);
        $this->report($a, 'not-a-supported-system');
        $this->assertSame([$a->id], array_column($this->summary($rule)['departments'][$this->teamA->id], 'id'));
        DB::table('fashion_advertising_reports')->where('id', $deleted)->update(['deleted_at' => null]);
        $this->assertSame(0, $this->summary($rule)['count']);
    }

    public function test_current_department_and_account_changes_are_reflected_on_the_next_check(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $member = $this->hrMember($this->teamA);
        $other = $this->hrMember($this->teamB);
        $this->assertSame([$member->id], array_column($this->summary($rule)['departments'][$this->teamA->id], 'id'));
        $member->forceFill(['status' => 0])->save();
        $this->assertSame(0, $this->summary($rule)['count']);

        $rule->department_id = $this->teamB->id; $rule->department_ids = json_encode([$this->teamB->id]);
        $this->assertSame([$other->id], array_column($this->summary($rule)['departments'][$this->teamB->id], 'id'));
    }

    public function test_preview_checks_yesterday_in_china_across_month_boundary(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $person = $this->hrMember($this->teamA);
        $this->travelTo(Carbon::parse('2026-11-30 16:05', 'UTC')); // December 1, 00:05 in China.
        $this->report($person, date: '2026-11-30');
        $this->report($this->hrMember($this->teamA), date: '2026-12-01');

        $message = $this->getJson($this->remindersUrl.'/rules/'.$rule->id.'/preview')->assertOk()->json('message');
        $this->assertStringContainsString('应填报日期：2026年11月30日', $message);
        $this->assertStringContainsString('本次未填写：1 人', $message);
        $this->assertStringContainsString('各部门未填写人员', $message);
        $this->assertStringContainsString('[进入系统填报]', $message);
        $this->assertStringNotContainsString('本月当前仍未提交', $message);
        $this->assertStringNotContainsString('统计期间', $message);
        $this->assertSame(0, DB::table('asset_advertising_reminder_days')->count());
        $this->assertSame(0, DB::table('asset_reminder_runs')->count()); Http::assertNothingSent();
    }

    public function test_every_round_rechecks_and_zero_missing_skips_real_send_but_explicit_test_is_allowed(): void
    {
        $rule = $this->reminderRule($this->reminderGroup(), ['starts_on' => '2026-11-19']);
        $person = $this->hrMember($this->teamA);
        $service = app(ReminderService::class);
        $this->assertSame(0, $service->process(now('Asia/Shanghai')));
        $this->assertSame('accepted', DB::table('asset_reminder_runs')->first()->status);
        $this->report($person);
        $this->travelTo(Carbon::parse('2026-11-19 14:00', 'Asia/Shanghai'));
        $this->assertSame(0, $service->process(now('Asia/Shanghai')));
        $this->assertSame('skipped', DB::table('asset_reminder_runs')->orderByDesc('id')->first()->status);
        $this->assertSame(0, $service->process(now('Asia/Shanghai'))); Http::assertSentCount(1);
        $this->postJson($this->remindersUrl.'/rules/'.$rule->id.'/test', ['confirmed' => true])->assertOk();
        Http::assertSentCount(2);
        $testRun = DB::table('asset_reminder_runs')->where('is_test', true)->first();
        $this->assertStringContainsString('应填报日期：2026年11月18日', $testRun->message);
        $this->assertStringContainsString('本次未填写：0 人', $testRun->message);
    }

    public function test_same_day_effective_rule_runs_and_missing_report_source_fails_closed(): void
    {
        $rule = $this->reminderRule($this->reminderGroup(), ['starts_on' => '2026-11-19']); $this->hrMember($this->teamA);
        Schema::drop('fashion_advertising_reports');
        $this->assertSame(1, app(ReminderService::class)->process(now('Asia/Shanghai')));
        $run = DB::table('asset_reminder_runs')->first();
        $this->assertSame('failed', $run->status); $this->assertNull($run->message);
        $this->assertStringNotContainsString('SELECT', $run->error); Http::assertNothingSent();
        $this->assertNotNull(DB::table('asset_reminder_rules')->find($rule->id)->last_error);
    }

    public function test_rollout_does_not_resend_a_round_already_sent_by_old_pure_reminder(): void
    {
        $group = $this->reminderGroup(); $rule = $this->reminderRule($group); $this->hrMember($this->teamA);
        DB::table('asset_reminder_runs')->insert(['delivery_key' => str_repeat('a', 64), 'group_id' => $group, 'type' => 'advertising',
            'data_date' => '2026-11-18', 'slot' => '10:00', 'round' => 1, 'rule_ids' => json_encode([$rule->id]),
            'department_ids' => json_encode([$this->teamA->id]), 'status' => 'accepted', 'is_test' => false,
            'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $this->assertSame(0, app(ReminderService::class)->process(now('Asia/Shanghai')));
        $this->assertSame(1, DB::table('asset_reminder_runs')->count()); Http::assertNothingSent();
    }

    public function test_migration_is_repeatable_and_existing_pure_reminder_history_is_not_modified(): void
    {
        $rule = $this->reminderRule($this->reminderGroup());
        $before = (array) DB::table('asset_reminder_rules')->find($rule->id);
        $migration = require database_path('migrations/2026_11_21_000100_add_asset_advertising_reminder_days.php');
        $migration->up(); $migration->up(); $migration->down();
        $this->assertSame($before, (array) DB::table('asset_reminder_rules')->find($rule->id));
        $this->assertSame(0, DB::table('asset_advertising_reminder_days')->count());
    }

}
