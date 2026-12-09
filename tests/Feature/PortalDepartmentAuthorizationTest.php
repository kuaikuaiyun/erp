<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Department;
use App\Models\Portal;
use App\Models\PortalDepartment;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Services\PortalAccessService;
use App\Portal\Services\PortalService;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class PortalDepartmentAuthorizationTest extends TestCase
{
    private AdminUser $actor;
    private Portal $portal;
    private Department $root;
    private Department $child;
    private Department $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:', 'admin.database.connection'=>null]);
        DB::purge('sqlite');
        app()->setLocale('zh-CN');
        Schema::create('admin_users', function (Blueprint $t): void { $t->id(); $t->string('username'); $t->string('name'); $t->string('password'); $t->integer('status')->default(1); $t->timestamps(); });
        Schema::create('admin_roles', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->string('slug'); $t->unsignedBigInteger('parent_id')->nullable(); $t->integer('sort')->default(0); $t->timestamps(); });
        Schema::create('admin_role_users', function (Blueprint $t): void { $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('role_id'); $t->string('position')->nullable(); $t->string('position_slot')->nullable(); $t->boolean('is_primary')->default(false); $t->timestamps(); });
        Schema::create('portals', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->string('code'); $t->text('remark')->nullable(); $t->string('status'); $t->timestamps(); });
        Schema::create('portal_menus', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('portal_id');
            $t->unsignedBigInteger('parent_id')->default(0);
            $t->string('code');
            $t->string('title_key');
            $t->string('path');
            $t->string('icon')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('portal_departments', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('portal_id'); $t->unsignedBigInteger('department_id'); $t->boolean('includes_descendants'); $t->unsignedBigInteger('granted_by'); $t->timestamp('granted_at'); $t->timestamps(); });
        Schema::create('portal_change_logs', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('portal_id'); $t->unsignedBigInteger('department_id')->nullable(); $t->string('department_name_snapshot')->nullable(); $t->string('event'); $t->text('payload'); $t->unsignedBigInteger('actor_id'); $t->string('actor_name_snapshot'); $t->timestamps(); });
        (require database_path('migrations/2026_12_09_000001_create_portal_members_table.php'))->up();
        $this->actor = $this->user();
        $this->root = Department::create(['name'=>'Root', 'slug'=>'root']);
        $this->child = Department::create(['name'=>'Child', 'slug'=>'child', 'parent_id'=>$this->root->id]);
        $this->sibling = Department::create(['name'=>'Sibling', 'slug'=>'sibling', 'parent_id'=>$this->root->id]);
        $this->portal = Portal::create(['name'=>'Portal', 'code'=>'test', 'status'=>'enabled']);
    }

    private function user(?Department $department = null): AdminUser
    {
        $user = new AdminUser();
        $user->forceFill(['username'=>'u'.AdminUser::count(), 'name'=>'User', 'password'=>'unused', 'status'=>1])->save();
        if ($department) $user->roles()->attach($department->id, ['position'=>'member']);
        return $user;
    }

    private function saveGrants(array $ids, ?array $members = null, bool $confirmed = false): void
    {
        app(PortalService::class)->update($this->portal, ['name'=>'Portal', 'remark'=>null, 'status'=>'enabled'], $ids, $this->actor, $members, $confirmed);
    }

    public function test_explicit_child_grant_excludes_sibling_and_parent(): void
    {
        $this->saveGrants([$this->child->id]);
        $access = app(PortalAccessService::class);
        $this->assertTrue($access->canEnter($this->portal, $this->user($this->child)));
        $this->assertFalse($access->canEnter($this->portal, $this->user($this->sibling)));
        $this->assertFalse($access->canEnter($this->portal, $this->user($this->root)));
        $this->assertSame([$this->portal->id], $access->accessiblePortalsFor($this->user($this->child))->pluck('id')->all());
        $this->assertCount(0, $access->accessiblePortalsFor($this->user($this->sibling)));
    }

    public function test_legacy_inheritance_survives_until_that_portal_is_saved(): void
    {
        PortalDepartment::create(['portal_id'=>$this->portal->id, 'department_id'=>$this->root->id, 'includes_descendants'=>true, 'granted_by'=>$this->actor->id, 'granted_at'=>now()]);
        $user = $this->user($this->sibling);
        $access = app(PortalAccessService::class);
        $this->assertTrue($access->canEnter($this->portal, $user));
        $this->saveGrants([$this->root->id, $this->child->id]);
        $this->assertFalse($access->canEnter($this->portal, $user));
        $this->assertFalse($this->portal->departmentGrants()->where('includes_descendants', true)->exists());
        $future = Department::create(['name'=>'Future', 'slug'=>'future', 'parent_id'=>$this->root->id]);
        $this->assertFalse($access->canEnter($this->portal, $this->user($future)));
        $this->assertTrue($access->canEnter($this->portal, $this->user($this->root)));
        $this->assertSame(3, $this->portal->changeLogs()->whereIn('event', ['department_revoked','department_granted'])->count());
    }

    public function test_invalid_ids_roll_back_and_empty_selection_revokes_everything(): void
    {
        $this->saveGrants([$this->child->id]);
        try { $this->saveGrants([$this->child->id, 999999]); $this->fail('Expected invalid department'); }
        catch (ValidationException $e) { $this->assertSame([$this->child->id], $this->portal->departmentGrants()->pluck('department_id')->all()); }
        $this->saveGrants([]);
        $this->assertFalse(app(PortalAccessService::class)->canEnter($this->portal, $this->user($this->child)));
    }

    public function test_root_helper_keeps_assistant_membership_semantics(): void
    {
        $this->assertSame([$this->root->id], app(PortalAccessService::class)->authorizedRootDepartmentIds($this->user($this->child))->all());
    }

    public function test_invalid_save_preserves_legacy_scope_and_does_not_touch_other_portals(): void
    {
        $other = Portal::create(['name'=>'Other', 'code'=>'other', 'status'=>'enabled']);
        foreach ([$this->portal, $other] as $portal) {
            PortalDepartment::create(['portal_id'=>$portal->id, 'department_id'=>$this->root->id, 'includes_descendants'=>true, 'granted_by'=>$this->actor->id, 'granted_at'=>now()]);
        }
        try { $this->saveGrants([999999]); $this->fail('Expected invalid department'); }
        catch (ValidationException $e) { $this->assertTrue($this->portal->departmentGrants()->first()->includes_descendants); }
        $this->saveGrants([$this->child->id]);
        $this->assertTrue($other->departmentGrants()->first()->includes_descendants);
        $this->assertTrue(app(PortalAccessService::class)->canEnter($other, $this->user($this->sibling)));
    }

    public function test_banned_accounts_and_disabled_portals_remain_denied(): void
    {
        $this->saveGrants([$this->child->id]);
        $user = $this->user($this->child);
        $user->status = 0; $user->save();
        $access = app(PortalAccessService::class);
        $this->assertFalse($access->canEnter($this->portal, $user));
        $user->status = 1;
        $this->portal->status = Portal::STATUS_DISABLED;
        $this->assertFalse($access->canEnter($this->portal, $user));
        $this->portal->status = Portal::STATUS_MAINTENANCE;
        $this->assertFalse($access->canEnter($this->portal, $user));
    }

    public function test_named_member_can_enter_but_coworker_cannot_access_the_same_link(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'portals.main_domain' => 'admin.erp.test',
            'portals.root_domain' => 'erp.test',
        ]);
        $this->withoutMiddleware(\App\Http\Middleware\EnforceDingTalkSession::class);
        Route::middleware('web')->domain('test.erp.test')->get('/member-test-page', function (Request $request, PortalEntryController $entry): Response {
            $context = $entry->portalContext($request);

            return $context instanceof Response ? $context : response('Authorized portal content');
        });

        $member = $this->user($this->child);
        $coworker = $this->user($this->child);
        $access = app(PortalAccessService::class);
        self::assertFalse($access->canEnter($this->portal, $member));
        $this->saveGrants([], [$member->id]);
        self::assertSame([$this->portal->id], $access->accessiblePortalsFor($member)->modelKeys());
        self::assertSame([], $access->accessiblePortalsFor($coworker)->modelKeys());

        $url = 'http://test.erp.test/member-test-page';
        Admin::guard()->setUser($member);
        $this->get($url)->assertOk()->assertSee('Authorized portal content');
        Admin::guard()->setUser($coworker);
        $this->get($url)->assertViewHas('noticeType', 'denied')->assertDontSee('Authorized portal content');

        $this->saveGrants([], []);
        Admin::guard()->setUser($member);
        $this->get($url)->assertViewHas('noticeType', 'denied')->assertDontSee('Authorized portal content');
        self::assertSame([], $access->accessiblePortalsFor($member)->modelKeys());
    }

    public function test_portal_editor_saves_member_selection_through_its_real_route(): void
    {
        $administrator = $this->user(Department::create(['name' => 'Administrator', 'slug' => Department::SYSTEM_SLUG]));
        $member = $this->user();
        $this->withoutMiddleware([
            \App\Http\Middleware\EnforceDingTalkSession::class,
            \App\Http\Middleware\EnforceAdminLoginExpiration::class,
            \App\Http\Middleware\EnforceAdminMaintenance::class,
            \Ladmin\Middleware\Bootstrap::class,
            \Ladmin\Middleware\LogOperation::class,
            \Ladmin\Middleware\Permission::class,
        ]);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $url = '/kky/portal/portals/'.$this->portal->id;
        $selection = [
            'name' => 'Portal', 'status' => 'enabled', 'authorization_type' => 'member',
            'member_ids' => [$member->id], 'confirm_authorization_switch' => '0',
        ];
        Admin::guard()->setUser($member);
        $this->putJson($url, $selection)->assertForbidden();
        self::assertFalse($this->portal->memberGrants()->exists());

        Admin::guard()->setUser($administrator);
        $this->putJson($url, $selection + ['department_ids' => [$this->child->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('department_ids');
        $this->putJson($url, $selection)->assertRedirect();
        self::assertSame([$member->id], $this->portal->memberGrants()->pluck('user_id')->all());

        $change = array_replace($selection, ['authorization_type' => 'department', 'member_ids' => [], 'department_ids' => [$this->child->id]]);
        $this->putJson($url, $change)->assertUnprocessable()->assertJsonValidationErrors('confirm_authorization_switch');
        $this->putJson($url, array_replace($change, ['confirm_authorization_switch' => '1']))->assertRedirect();
        self::assertFalse($this->portal->memberGrants()->exists());
        self::assertSame([$this->child->id], $this->portal->departmentGrants()->pluck('department_id')->all());
    }

    public function test_switch_requires_confirmation_and_replaces_old_grants_atomically(): void
    {
        $member = $this->user($this->sibling);
        $this->saveGrants([$this->child->id]);

        foreach ([[$this->child->id], []] as $departments) {
            try {
                $this->saveGrants($departments, [$member->id]);
                self::fail('Saved a mixed or unconfirmed change.');
            } catch (ValidationException $exception) {
                self::assertSame([$departments ? 'member_ids' : 'confirm_authorization_switch'], array_keys($exception->errors()));
            }
            self::assertSame([$this->child->id], $this->portal->departmentGrants()->pluck('department_id')->all());
            self::assertFalse($this->portal->memberGrants()->exists());
        }

        try {
            $this->saveGrants([], [999999], true);
            self::fail('Accepted an unknown member.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('member_ids', $exception->errors());
        }
        self::assertTrue($this->portal->departmentGrants()->exists());

        $this->saveGrants([], [$member->id], true);
        $this->saveGrants([], [$member->id]);
        self::assertFalse($this->portal->departmentGrants()->exists());
        self::assertSame([$member->id], $this->portal->memberGrants()->pluck('user_id')->all());

        // A legacy update of the portal fields has no member selection to replace.
        $this->saveGrants([]);
        self::assertTrue($this->portal->memberGrants()->exists());

        $this->saveGrants([$this->child->id], [], true);
        self::assertFalse($this->portal->memberGrants()->exists());
        $this->saveGrants([]);
        self::assertFalse(app(PortalAccessService::class)->canEnter($this->portal, $member));

        $history = app(PortalService::class)->authorizationHistory($this->portal)->where('subject_type', 'member');
        self::assertCount(1, $history);
        self::assertSame($member->id, $history->first()['subject_id']);
        self::assertSame('revoked', $history->first()['status']);
        self::assertSame($this->actor->name, $history->first()['revoked_by']);
    }

    public function test_non_active_members_and_uppay_cannot_use_generic_member_grants(): void
    {
        $member = $this->user();
        $inactive = $this->user();
        $inactive->forceFill(['status' => 0])->save();
        $administrator = $this->user(Department::create(['name' => 'Administrator', 'slug' => Department::SYSTEM_SLUG]));
        $options = app(PortalService::class)->memberOptions([])->modelKeys();
        self::assertContains($member->id, $options);
        self::assertNotContains($inactive->id, $options);
        self::assertNotContains($administrator->id, $options);

        $service = app(PortalService::class);
        foreach ([$inactive, $administrator] as $invalid) {
            try {
                $this->saveGrants([], [$invalid->id]);
                self::fail('Accepted an ineligible member.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('member_ids', $exception->errors());
            }
        }
        $uppay = Portal::create(['name' => 'Uppay', 'code' => Portal::CODE_UPPAY, 'status' => Portal::STATUS_ENABLED]);
        try {
            $service->update($uppay, $uppay->only(['name', 'status']), [], $this->actor, [$member->id]);
            self::fail('Saved a generic grant for Uppay.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('member_ids', $exception->errors());
        }
        $uppay->memberGrants()->create(['user_id' => $member->id, 'granted_by' => $this->actor->id]);
        $access = app(PortalAccessService::class);
        self::assertFalse($access->canEnter($uppay, $member));
        self::assertNotContains($uppay->id, $access->accessiblePortalsFor($member)->modelKeys());

        $this->saveGrants([], [$member->id]);
        self::assertTrue($access->canEnter($this->portal, $member));
        self::assertSame([$this->portal->id], $access->accessiblePortalsFor($member)->modelKeys());
        $this->portal->departmentGrants()->create([
            'department_id' => $this->child->id, 'includes_descendants' => false, 'granted_by' => $this->actor->id, 'granted_at' => now(),
        ]);
        self::assertFalse($access->canEnter($this->portal, $member));
        self::assertNotContains($this->portal->id, $access->accessiblePortalsFor($member)->modelKeys());
        $this->portal->departmentGrants()->delete();
        $member->forceFill(['status' => 0])->save();
        self::assertFalse($access->canEnter($this->portal, $member));
        self::assertSame([], $access->accessiblePortalsFor($member)->modelKeys());
    }
}
