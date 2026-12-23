<?php

namespace Tests\Feature;

use App\Http\Controllers\AiProductPlacementTrackingController;
use App\Models\AdminUser;
use App\Models\AiProductPlacementTracking;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Http\Request;
use App\Models\AikaipinProduct;
use App\Models\AiProductListingTask;
use App\Services\AiProductListingPushService;
use App\Services\DanbaoProductAssignments as Grants;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DanbaoProductAssignmentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'assignment_test',
            'admin.database.connection' => 'assignment_test',
            'database.connections.assignment_test' => ['driver'=>'sqlite', 'database'=>':memory:'],
        ]);
        DB::statement('CREATE TABLE admin_users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, status INTEGER DEFAULT 1, employment_status TEXT)');
        DB::statement('CREATE TABLE admin_roles (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, parent_id INTEGER)');
        DB::statement('CREATE TABLE admin_role_users (user_id INTEGER, role_id INTEGER, position TEXT, position_slot INTEGER, is_primary INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE aikaipin_products (id INTEGER PRIMARY KEY, source_platform TEXT, is_published INTEGER, product_code TEXT, name TEXT)');
        (require database_path('migrations/2026_12_02_000002_install_ai_product_placement_tracking.php'))->up();
        DB::statement('CREATE TABLE ai_product_shopify_publications (id INTEGER PRIMARY KEY, aikaipin_product_id INTEGER, status TEXT, published_by INTEGER)');
        DB::statement('CREATE TABLE ai_product_listing_tasks (id INTEGER PRIMARY KEY, aikaipin_product_id INTEGER, department_id INTEGER, manager_user_id INTEGER, assignee_user_id INTEGER, assignee_recipient_id INTEGER, status TEXT, assigned_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE internal_messages (id INTEGER PRIMARY KEY, title TEXT, content TEXT, sender_user_id INTEGER, sender_name TEXT, sender_portal_code TEXT, sender_portal_name TEXT, published_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE internal_message_recipients (id INTEGER PRIMARY KEY, internal_message_id INTEGER, recipient_user_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO admin_roles VALUES (10,'单包百货项目','dbbh',NULL),(11,'A','a',10),(12,'B','b',10),(13,'其他','other',NULL)");
        DB::statement("INSERT INTO aikaipin_products VALUES (21,'shopline',1,'A','A'),(22,'xshoppy',1,'B','B')");
        foreach ([[2,11,'manager'],[3,11,'member'],[4,11,'deputy'],[5,12,'manager'],[6,12,'member'],[7,13,'manager']] as [$user,$role,$position]) {
            DB::table('admin_users')->insert(['id'=>$user,'name'=>"user$user",'username'=>"user$user"]);
            DB::table('admin_role_users')->insert(['user_id'=>$user,'role_id'=>$role,'position'=>$position]);
        }
        (require database_path('migrations/2026_12_22_000001_create_danbao_product_assignments.php'))->up();
        (require database_path('migrations/2026_12_22_000002_add_danbao_ai_leaders_and_placement_menu.php'))->up();
    }

    public function test_visibility_push_and_revocation_are_scoped_by_product_and_team(): void
    {
        $push = app(AiProductListingPushService::class);
        $a = AdminUser::findOrFail(2);
        $member = AdminUser::findOrFail(3);
        $b = AdminUser::findOrFail(5);
        $product = AikaipinProduct::findOrFail(21);
        $task = new AiProductListingTask(['department_id'=>11, 'manager_user_id'=>2, 'aikaipin_product_id'=>21]);
        $this->assertSame(2, Grants::visibleProducts($a)->count());
        $this->assertSame(0, Grants::visibleProducts($member)->count());
        $this->assertFalse($push->canPushFromLibrary(AdminUser::findOrFail(7), true));
        $this->assertEmpty($push->libraryPushMembers($product, $a));
        Grants::save($product, $a, [3,4]);
        Grants::save($product, $b, [6]);
        $this->assertSame([21], Grants::visibleProducts($member)->pluck('id')->all());
        $this->assertSame([3,4], $push->libraryPushMembers($product, $a)->pluck('id')->all());
        Grants::save($product, $a, [3]);
        $this->assertSame([3], $push->eligibleAssignees($task)->pluck('id')->all());
        $this->assertSame([3], $push->libraryPushMembers($product, $a)->pluck('id')->all());
        $this->assertSame(1, $push->pushFromLibrary($product, $a, [3])['pushed']);
        $this->assertSame([3], DB::table('internal_message_recipients')->pluck('recipient_user_id')->all());
        Grants::save($product, $a, []);
        $this->assertSame(0, Grants::visibleProducts($member)->count());
        $this->assertSame([6], $push->libraryPushMembers($product, $b)->pluck('id')->all());
        $this->expectException(ValidationException::class);
        $push->pushFromLibrary($product, $a, [3]);
    }

    public function test_ai_department_and_subteams_can_view_published_products_without_assignment_or_push_rights(): void
    {
        DB::statement("INSERT INTO admin_roles VALUES (14,'AI开品','dept-000029',NULL),(15,'开品组','ai-team',14)");
        DB::statement("INSERT INTO aikaipin_products VALUES (23,'shopline',0,'C','C'),(24,'shopify',1,'D','D')");
        $viewer = AdminUser::findOrFail(3);
        $membership = DB::table('admin_role_users')->where('user_id', 3);
        foreach ([14, 15] as $departmentId) {
            $membership->update(['role_id' => $departmentId]);
            $this->assertSame([21, 22], Grants::visibleProducts($viewer)->orderBy('id')->pluck('id')->all());
            $this->assertTrue(Grants::visibleProducts($viewer)->whereKey(22)->exists());
            $this->assertTrue(Grants::managedIds($viewer)->isEmpty());
            $this->assertFalse(app(AiProductListingPushService::class)->canPushFromLibrary($viewer, true));
        }

        $membership->update(['role_id' => 11]);
        $this->assertFalse(Grants::visibleProducts($viewer)->exists());
    }

    public function test_leader_access_is_scoped_to_membership_and_preserves_individual_grants(): void
    {
        $actor = AdminUser::findOrFail(2);
        $member = AdminUser::findOrFail(3);
        Grants::save(AikaipinProduct::findOrFail(21), $actor, [3]);
        Grants::setLeader($actor, 11, 3, true);
        Grants::setLeader($actor, 11, 4, true);
        $this->assertSame([3, 4], Grants::leaderCandidates($actor, 11)->where('leader', true)->pluck('id')->all());
        $this->assertSame(2, Grants::visibleProducts($member)->count());
        $this->assertFalse(app(AiProductListingPushService::class)->canPushFromLibrary($member, true));
        Grants::setLeader($actor, 11, 3, false);
        $this->assertSame([21], Grants::visibleProducts($member)->pluck('id')->all());
        DB::table('admin_role_users')->where('user_id', 4)->update(['role_id' => 12]);
        $this->assertFalse(Grants::visibleProducts(AdminUser::findOrFail(4))->exists());
    }

    public function test_leader_can_assign_and_revoke_only_in_their_department(): void
    {
        $manager = AdminUser::findOrFail(2);
        $leader = AdminUser::findOrFail(3);
        $member = AdminUser::findOrFail(4);
        $product = AikaipinProduct::findOrFail(21);
        Grants::save($product, $manager, [3]);
        Grants::save($product, AdminUser::findOrFail(5), [6]);
        Grants::setLeader($manager, 11, 3, true);
        $this->assertSame([4], Grants::members($product, $leader)->pluck('id')->all());
        Grants::save($product, $leader, [4]);
        $this->assertTrue(Grants::visibleProducts($member)->whereKey(21)->exists());
        $this->assertFalse(app(AiProductListingPushService::class)->canPushFromLibrary($leader, true));
        $this->assertTrue(Grants::managedIds($leader)->isEmpty());
        try {
            Grants::save($product, $leader, [6]);
            $this->fail('Cross-department assignment was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('member_ids', $e->errors());
        }
        Grants::save($product, $leader, []);
        $this->assertFalse(Grants::visibleProducts($member)->exists());
        $this->assertSame([3, 6], DB::table('danbao_product_assignments')->orderBy('user_id')->pluck('user_id')->all());
        Grants::setLeader($manager, 11, 3, false);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        Grants::save($product, $leader, [4]);
    }

    public function test_dual_role_can_assign_but_not_push_in_led_department(): void
    {
        $actor = AdminUser::findOrFail(5);
        DB::table('admin_role_users')->insert(['role_id' => 11, 'user_id' => 5, 'position' => 'member']);
        Grants::setLeader(AdminUser::findOrFail(2), 11, 5, true);
        $product = AikaipinProduct::findOrFail(21);
        Grants::save($product, $actor, [3, 6]);
        $this->assertSame([6], app(AiProductListingPushService::class)->libraryPushMembers($product, $actor)->pluck('id')->all());
        DB::table('admin_role_users')->where(['role_id' => 11, 'user_id' => 5])->delete();
        $this->assertSame([12], Grants::assignableIds($actor)->all());
    }

    public function test_leader_grants_reject_self_promotion_other_teams_and_resigned_users(): void
    {
        DB::table('admin_users')->where('id', 4)->update(['employment_status' => 'resigned']);
        foreach ([[3, 11, 3], [2, 12, 6], [2, 11, 6], [2, 11, 4]] as [$actor, $department, $member]) {
            try {
                Grants::setLeader(AdminUser::findOrFail($actor), $department, $member, true);
                $this->fail('Unexpected leader grant');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertSame(0, DB::table('danbao_product_leaders')->count());
    }

    public function test_placement_list_detail_and_edits_follow_grants_and_ownership(): void
    {
        DB::statement('ALTER TABLE aikaipin_products ADD COLUMN categories TEXT');
        DB::statement('CREATE TABLE assistant_domain_stores (id INTEGER PRIMARY KEY, shop_name TEXT)');
        $user = AdminUser::findOrFail(3);
        $manager = AdminUser::findOrFail(2);
        $portal = (new Portal())->forceFill(['code' => 'danbao-general'])->setRelation('menus', collect());
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn(compact('user', 'portal'));
        $controller = app(AiProductPlacementTrackingController::class);
        $route = app('router')->getRoutes()->getByName('danbao-general.ai-product-reference.placement-evaluations.index');
        $request = Request::create('/'.$route->uri(), 'GET', ['tab' => 'all']);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $mine = AiProductPlacementTracking::create(['operator_id' => 3, 'assistant_domain_store_id' => 1, 'aikaipin_product_id' => 21]);
        $other = AiProductPlacementTracking::create(['operator_id' => 4, 'assistant_domain_store_id' => 2, 'aikaipin_product_id' => 22]);
        $this->assertSame(0, $controller->operationIndex($request)->getData()['trackings']->total());
        Grants::setLeader($manager, 11, 3, true);
        $this->assertSame(2, $controller->operationIndex($request)->getData()['trackings']->total());
        $this->assertFalse($controller->showOperation($request, $other)->getData(true)['can_edit']);
        $request->merge(['status' => 'running', 'started_on' => '2026-12-01', 'data_cutoff_on' => '2026-12-02',
            'metrics' => [['platform' => 'google', 'currency' => 'usd', 'orders' => 3, 'actual_spend' => 12, 'roi' => 2]]]);
        $this->assertSame(200, $controller->update($request, $mine)->getStatusCode());
        $this->assertSame(3, DB::table('ai_product_placement_snapshot_metrics')->value('orders'));
        try {
            $controller->update($request, $other);
            $this->fail('Leaders cannot edit other operators’ data');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Grants::setLeader($manager, 11, 3, false);
        try {
            $controller->showOperation($request, $mine);
            $this->fail('Revoked product should no longer be visible');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_cannot_assign_people_outside_managed_team(): void
    {
        $this->expectException(ValidationException::class);
        Grants::save(AikaipinProduct::findOrFail(22), AdminUser::findOrFail(2), [6]);
    }

    public function test_member_cannot_grant_themselves_access(): void
    {
        try {
            Grants::save(AikaipinProduct::findOrFail(21), AdminUser::findOrFail(3), [3]);
            $this->fail('Only managers can grant product access.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame(0, DB::table('danbao_product_assignments')->count());
    }

    public function test_transfer_removes_visibility_and_push_eligibility_for_old_team(): void
    {
        $product = AikaipinProduct::findOrFail(22);
        $manager = AdminUser::findOrFail(2);
        $member = AdminUser::findOrFail(3);
        Grants::save($product, $manager, [3]);
        $this->assertTrue(Grants::visibleProducts($member)->whereKey(22)->exists());
        DB::table('admin_role_users')->where('user_id', 3)->update(['role_id'=>12]);
        $this->assertFalse(Grants::visibleProducts($member)->whereKey(22)->exists());
        $this->assertEmpty(app(AiProductListingPushService::class)->libraryPushMembers($product, $manager));
        $this->assertEmpty(app(AiProductListingPushService::class)->libraryPushMembers($product, AdminUser::findOrFail(5)));
    }
}
