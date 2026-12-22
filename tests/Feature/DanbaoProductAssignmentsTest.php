<?php

namespace Tests\Feature;

use App\Models\AdminUser;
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
