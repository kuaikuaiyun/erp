<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceDingTalkSession;
use App\Models\AdminUser;
use App\Models\AiProductListingTask;
use App\Models\AiProductShopifyPublication;
use App\Models\AikaipinProduct;
use App\Models\AssistantDomainStore;
use App\Models\InternalMessage;
use App\Models\LogisticsOrder;
use App\Models\Portal;
use App\Models\PortalMenu;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Services\PortalDomainService;
use App\Portals\Logistics\AbnormalOrderService;
use App\Portals\ReviewCenter\ReviewCenterPendingCountService;
use App\Services\AiProductListingPushService;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MessageCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnforceDingTalkSession::class);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'admin.database.connection' => null]);
        require_once database_path('migrations/2016_01_04_173148_create_admin_tables.php');
        (new \CreateAdminTables)->up();
        foreach (['2026_10_30_000002_create_internal_messages.php',
            '2026_10_30_000003_add_internal_message_processing.php', '2026_12_05_000001_add_notification_center_fields.php',
            '2026_11_16_000005_create_ai_product_listing_tasks.php',
            '2026_11_16_000006_allow_multiple_ai_product_listing_tasks_per_department.php',
            '2026_11_04_000005_create_abnormal_order_records_and_menus.php',
            '2026_09_30_000013_create_assistant_domain_store_tables.php',
            '2026_12_09_000002_add_order_alert_to_assistant_domain_stores.php',
            '2026_12_10_000001_link_store_order_alert_messages_to_stores.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('admin_users', fn (Blueprint $table) => $table->integer('status')->default(1));
        Schema::table('admin_roles', function (Blueprint $table): void {
            $table->unsignedInteger('parent_id')->nullable();
            $table->integer('sort')->default(0);
        });
        Schema::table('admin_role_users', function (Blueprint $table): void {
            $table->string('position');
            $table->integer('position_slot')->nullable();
            $table->boolean('is_primary')->default(false);
        });
        DB::table('admin_roles')->insert(['id' => 40, 'name' => '运营组', 'slug' => 'operations']);
        foreach ([1 => 'manager', 2 => 'member', 3 => 'deputy', 4 => 'member'] as $id => $position) {
            DB::table('admin_users')->insert(['id' => $id, 'username' => 'tester_'.$id, 'name' => '运营 '.$id, 'password' => '', 'status' => $id === 4 ? 0 : 1]);
            DB::table('admin_role_users')->insert(['role_id' => 40, 'user_id' => $id, 'position' => $position]);
        }
        DB::table('admin_roles')->insert(['id' => 41, 'name' => '系统超管', 'slug' => 'administrator']);
        DB::table('admin_users')->insert(['id' => 5, 'username' => 'tester_admin', 'name' => '系统超管', 'password' => '', 'status' => 1]);
        DB::table('admin_role_users')->insert(['role_id' => 41, 'user_id' => 5, 'position' => 'member']);
        DB::table('admin_roles')->insert(['id' => 42, 'name' => '入录审核部门', 'slug' => 'dept-000015']);
        DB::table('admin_roles')->insert(['id' => 43, 'name' => '审核部门', 'slug' => 'entry-review-child', 'parent_id' => 42]);
        DB::table('admin_users')->insert(['id' => 6, 'username' => 'entry_reviewer', 'name' => '入录审核员', 'password' => '', 'status' => 1]);
        DB::table('admin_role_users')->insert(['role_id' => 43, 'user_id' => 6, 'position' => 'member']);
        $domains = $this->mock(PortalDomainService::class);
        $domains->shouldReceive('isMainRequest')->andReturn(true);
        $domains->shouldReceive('mainAdminUrl')->andReturn('/kky');
        $domains->shouldReceive('portalForRequest')->andReturn(null);
        $domains->shouldReceive('portalUrl')->andReturnUsing(static fn ($portal, $path) => 'http://'.$portal.'.test'.$path);
    }

    public function test_unauthorized_users_cannot_send_and_each_recipient_acknowledges_independently(): void
    {
        $payload = ['title' => '跨组通知', 'content' => '测试内容', 'popup' => true, 'recipient_ids' => [2, 3]];
        $portal = new Portal(['code' => 'caigou', 'name' => '采购']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturnUsing(
            fn () => ['portal' => $portal, 'user' => Admin::user()],
        );
        foreach ([1, 2, 3] as $id) {
            $this->login($id);
            $this->getJson(route('message-center.feed'))->assertOk()->assertJsonPath('canSend', false);
            $this->getJson(route('message-center.recipients'))->assertForbidden();
            $this->postJson(route('message-center.store'), $payload)->assertForbidden();
            $this->postJson(route('internal-messages.store'), $payload)->assertForbidden();
        }
        $this->assertDatabaseCount('internal_messages', 0);

        $this->login(5);
        $this->getJson(route('message-center.recipients'))->assertOk()->assertJsonMissing(['username' => 'tester_4']);
        $this->postJson(route('message-center.store'), array_replace($payload, ['recipient_ids' => [2, 4]]))->assertUnprocessable();
        $this->postJson(route('message-center.store'), $payload)->assertCreated();
        $message = InternalMessage::query()->sole();
        $this->get(route('message-center.index', ['tab' => 'sent', 'message' => $message->id]))->assertOk()->assertSee('运营 2');
        $this->getJson(route('message-center.feed'))->assertJsonPath('canSend', true)->assertJsonPath('unread', 0);

        $this->login(2);
        $this->get(route('message-center.index', ['tab' => 'sent', 'message' => $message->id]))->assertNotFound();
        $this->get(route('message-center.index', ['message' => $message->id]))->assertOk()->assertSee('跨组通知');
        $this->withHeader('X-Message-Center', 'dialog')->get(route('message-center.index', [
            'tab' => 'unread', 'message' => $message->id, 'keyword' => '跨组', 'per_page' => 20,
        ]))->assertOk()->assertSee('data-mc-history-fragment', false)
            ->assertSee('data-mc-history-read', false)->assertSee('返回通知列表')->assertSee('per_page=20')
            ->assertDontSee('<!doctype html>', false)->assertDontSee('flt-filter-grid', false);
        $this->getJson(route('message-center.feed'))->assertJsonPath('popups.0.id', $message->id);
        $this->getJson(route('message-center.feed', ['tab' => 'pending']))->assertJsonCount(0, 'items')->assertJsonCount(1, 'popups');
        $this->postJson(route('message-center.read', $message))->assertOk();
        $this->getJson(route('message-center.feed', ['tab' => 'read']))->assertJsonCount(0, 'popups')->assertJsonCount(1, 'items');

        $this->login(3);
        $this->getJson(route('message-center.feed'))->assertJsonPath('unread', 1)->assertJsonCount(1, 'popups');
        $this->login(5);
        $this->postJson(route('message-center.store'), array_replace($payload, ['popup' => false, 'recipient_ids' => [2]]))->assertCreated();
        $this->login(2);
        $this->getJson(route('message-center.feed'))->assertJsonPath('unread', 1)->assertJsonCount(0, 'popups');
    }

    public function test_entry_review_department_tree_members_can_send_messages(): void
    {
        $this->login(6);
        $this->getJson(route('message-center.feed'))->assertOk()->assertJsonPath('canSend', true);
        $this->getJson(route('message-center.recipients'))->assertOk()->assertJsonFragment(['username' => 'tester_2']);
        $this->postJson(route('message-center.store'), [
            'title' => '入录审核通知',
            'content' => '请处理商品信息',
            'popup' => true,
            'recipient_ids' => [2],
        ])->assertCreated();

        $this->assertDatabaseHas('internal_messages', [
            'title' => '入录审核通知',
            'sender_user_id' => 6,
        ]);
    }

    public function test_store_order_alerts_share_one_popup_without_combining_messages_or_reads(): void
    {
        $makeStore = function (string $name, bool $pending): AssistantDomainStore {
            $store = AssistantDomainStore::create(['shop_name' => $name, 'domain' => 'example.test']);
            $store->forceFill(['order_alert' => $pending])->save();

            return $store;
        };
        $first = $makeStore('Ap-27', true);
        $second = $makeStore('Ap-28', true);
        $resolved = $makeStore('Ap-29', false);
        $ordinary = InternalMessage::create([
            'title' => '普通弹窗', 'kind' => InternalMessage::KIND_NOTICE, 'popup' => true,
            'sender_user_id' => 5, 'sender_name' => '管理员', 'sender_portal_code' => 'zhuli',
            'sender_portal_name' => '助理系统', 'published_at' => now(),
        ]);
        $ordinary->recipients()->create(['recipient_user_id' => 2]);
        $alert = fn (AssistantDomainStore $store) => $this->storeOrderNotice($store->shop_name, $store->id);
        $a = $alert($first);
        $b = $alert($second);
        $duplicate = $alert($second);
        $closed = $alert($resolved);
        $a->recipients()->create(['recipient_user_id' => 3]);

        $this->login(2);
        $feed = $this->getJson(route('message-center.feed'))->assertOk()->assertJsonPath('unread', 5)
            ->assertJsonCount(5, 'items')->assertJsonCount(2, 'popups')->assertJsonPath('popups.0.id', $ordinary->id);
        $popup = $feed->json('popups.1');
        self::assertStringContainsString('「Ap-28」、「Ap-27」', $popup['content']);
        self::assertSame(1, substr_count($popup['content'], 'Ap-28'));
        self::assertStringNotContainsString('Ap-29', $popup['content']);
        self::assertSame([$duplicate->id, $b->id, $a->id], $popup['messageIds']);

        $new = $alert($makeStore('Ap-30', true));
        $this->postJson($popup['readUrl'], ['message_ids' => [...$popup['messageIds'], $ordinary->id]])->assertOk();
        $read = fn (InternalMessage $message) => $message->recipients()->where('recipient_user_id', 2)->value('read_at');
        foreach ([$a, $b, $duplicate] as $message) {
            self::assertNotNull($read($message));
        }
        foreach ([$ordinary, $closed, $new] as $message) {
            self::assertNull($read($message));
        }
        self::assertNull($a->recipients()->where('recipient_user_id', 3)->value('read_at'));
        self::assertTrue($first->fresh()->order_alert);
        $this->getJson(route('message-center.feed'))->assertJsonPath('unread', 3)
            ->assertJsonPath('popups.1.messageIds', [$new->id]);
    }

    public function test_migration_links_only_existing_order_notices_with_unique_store_names(): void
    {
        $migration = require database_path('migrations/2026_12_10_000001_link_store_order_alert_messages_to_stores.php');
        $migration->down();
        $unique = AssistantDomainStore::create(['shop_name' => 'unique', 'domain' => 'example.test']);
        AssistantDomainStore::create(['shop_name' => 'ambiguous', 'domain' => 'a.test']);
        AssistantDomainStore::create(['shop_name' => 'ambiguous', 'domain' => 'b.test']);
        $existing = $this->storeOrderNotice('unique');
        $ambiguous = $this->storeOrderNotice('ambiguous');
        $ordinary = $this->storeOrderNotice('unique', senderId: 5);

        $migration->up();

        self::assertSame($unique->id, (int) $existing->fresh()->order_alert_store_id);
        self::assertNull($ambiguous->fresh()->order_alert_store_id);
        self::assertNull($ordinary->fresh()->order_alert_store_id);
    }

    private function storeOrderNotice(string $shopName, ?int $storeId = null, int $senderId = 0): InternalMessage
    {
        $message = InternalMessage::create([
            'title' => __('assistant.domain_stores.order_alert.notice_title', [], 'zh-CN'),
            'content' => __('assistant.domain_stores.order_alert.notice_body', ['store' => $shopName], 'zh-CN'),
            'kind' => InternalMessage::KIND_NOTICE,
            'sender_user_id' => $senderId, 'sender_name' => '系统',
            'sender_portal_code' => 'zhuli', 'sender_portal_name' => '助理系统', 'published_at' => now(),
            ...($storeId === null ? [] : ['order_alert_store_id' => $storeId]),
        ]);
        $message->recipients()->create(['recipient_user_id' => 2]);

        return $message;
    }

    public function test_sidebars_hide_legacy_message_links_while_the_original_routes_still_work(): void
    {
        (require database_path('migrations/2026_09_28_000004_create_system_settings_tables.php'))->up();
        $this->login(2);
        $user = Admin::user();
        $portal = new Portal(['code' => 'yunying', 'name' => '运营']);
        $menus = collect([
            (new PortalMenu(['path' => '/internal-messages', 'title' => 'Legacy sender sidebar', 'parent_id' => 0, 'is_enabled' => true]))->forceFill(['id' => 10]),
            (new PortalMenu(['path' => '/operation', 'title' => 'Operations sidebar', 'parent_id' => 0, 'is_enabled' => true]))->forceFill(['id' => 11]),
            (new PortalMenu(['path' => '/operation/internal-messages/?status=pending', 'title' => 'Legacy inbox sidebar', 'parent_id' => 11, 'is_enabled' => true]))->forceFill(['id' => 12]),
            (new PortalMenu(['path' => '/abnormal-orders', 'title' => 'Orders sidebar', 'parent_id' => 11, 'is_enabled' => true]))->forceFill(['id' => 13]),
        ]);
        $portal->setRelation('menus', $menus);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturnUsing(
            fn () => ['portal' => $portal, 'user' => Admin::user()],
        );
        app(PortalDomainService::class)->shouldReceive('portalPath')->andReturnUsing(static fn ($portal, $path = '/') => $path);

        $message = $this->legacyTodo(2);
        $this->get(route('operation.internal-messages.index'))->assertOk()->assertSee($message->title)
            ->assertSee('data-message-center', false)->assertSee('Orders sidebar')
            ->assertDontSee('Legacy sender sidebar')->assertDontSee('Legacy inbox sidebar')
            ->assertDontSee('operation-internal-message-badge')->assertDontSee('/api/operation/internal-messages/pending-count');
        $this->getJson(route('operation.internal-messages.pending-count'))->assertOk()->assertJsonPath('count', 1);

        $portal->code = 'caigou';
        $legacyFormAction = 'action="'.route('internal-messages.store').'"';
        $this->get(route('internal-messages.index'))->assertOk()->assertSee('发布记录')
            ->assertSee('data-message-center', false)->assertDontSee('Legacy sender sidebar')->assertDontSee('name="recipient_ids[]"', false)
            ->assertDontSee($legacyFormAction, false);
        $this->login(5);
        $this->get(route('internal-messages.index'))->assertOk()->assertSee($legacyFormAction, false);
        $this->postJson(route('internal-messages.store'), [])->assertUnprocessable()->assertJsonValidationErrors('title');

        $portal->code = 'review-center';
        $this->login(2);
        $this->mock(ReviewCenterPendingCountService::class)->shouldReceive('forUser')->andReturn([]);
        $this->view('portals.review-center.layout', compact('portal', 'user'))
            ->assertSee('data-message-center', false)->assertSee('Orders sidebar')
            ->assertDontSee('Legacy sender sidebar')->assertDontSee('Legacy inbox sidebar');
    }

    public function test_abnormal_order_processing_and_reopening_preserve_read_state_and_do_not_send_another_message(): void
    {
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('shopify_order_number');
            $table->integer('assigned_owner_user_id');
            $table->string('assigned_owner_name');
            $table->timestamps();
        });
        Schema::create('logistics_order_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('logistics_order_id');
        });
        $orderId = DB::table('logistics_orders')->insertGetId([
            'shopify_order_number' => '900', 'assigned_owner_user_id' => 2, 'assigned_owner_name' => '运营 2',
        ]);
        $this->mock(AbnormalOrderService::class, function ($service): void {
            $service->shouldReceive('query')->andReturnUsing(fn () => LogisticsOrder::query());
            $service->shouldReceive('effectiveOwner')->andReturn(['user_id' => 2, 'name' => '运营 2']);
            $service->shouldReceive('details')->andReturn([]);
            $service->shouldReceive('messageContent')->andReturn('订单 900');
        });
        $portal = new Portal(['code' => 'caigou', 'name' => '采购']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturnUsing(
            fn () => ['portal' => $portal, 'user' => Admin::user()],
        );

        $this->login(1);
        $this->post(route('abnormal-orders.notify', $orderId))->assertRedirect();
        $message = InternalMessage::query()->sole();
        $this->assertSame($orderId, (int) $message->logistics_order_id);
        $portal->code = 'yunying';
        $this->login(2);
        $this->get(route('message-center.index', ['message' => $message->id]))
            ->assertOk()->assertSee('查看异常订单')->assertDontSee(route('message-center.process', $message), false);
        $this->postJson(route('message-center.process', $message))->assertUnprocessable();
        $this->postJson(route('message-center.read', $message))->assertOk();
        $before = $message->recipients()->sole()->read_at->toDateTimeString();
        $this->patch(route('abnormal-orders.status', $orderId), ['status' => 'processed'])->assertRedirect();
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonPath('items.0.id', $message->id);
        $this->patch(route('abnormal-orders.status', $orderId), ['status' => 'pending'])->assertRedirect();
        $this->getJson(route('message-center.feed', ['tab' => 'pending']))->assertJsonPath('items.0.id', $message->id);
        $this->assertSame($before, $message->recipients()->sole()->read_at->toDateTimeString());
        $this->assertDatabaseCount('internal_messages', 1);
    }

    public function test_recharge_receipts_are_visible_as_notices_even_before_they_have_a_type(): void
    {
        $this->login(2);
        $message = InternalMessage::query()->create([
            'title' => '广告充值处理完成通知', 'content' => '您提交的以下广告充值记录已处理完成：测试',
            'sender_user_id' => 1, 'sender_name' => '助理', 'sender_portal_code' => 'zhuli',
            'sender_portal_name' => '运营助理', 'published_at' => now(),
        ]);
        $message->recipients()->create(['recipient_user_id' => 2]);
        $this->getJson(route('message-center.feed'))->assertJsonPath('items.0.id', $message->id);
        $this->getJson(route('message-center.feed', ['tab' => 'pending']))->assertJsonCount(0, 'items');
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonCount(0, 'items');
        $this->postJson(route('message-center.process', $message))->assertUnprocessable();
        $this->assertNull($message->recipients()->sole()->read_at);
    }

    public function test_legacy_todo_can_only_be_completed_by_its_recipient_and_retries_keep_the_original_status(): void
    {
        Storage::fake('public');
        $message = $this->legacyTodo(2);
        $attachment = $message->images()->create([
            'path' => 'internal-messages/historical.png', 'original_name' => 'historical.png',
            'mime_type' => 'image/png', 'sort' => 0,
        ]);
        Storage::disk('public')->put($attachment->path, 'historical attachment');
        $imageUrl = route('message-center.image', [$message, $attachment], false);
        $url = route('message-center.process', $message);
        $this->login(3);
        $this->postJson($url)->assertNotFound();
        $this->get($imageUrl)->assertNotFound();
        $this->assertNull($message->recipients()->sole()->processed_at);

        $this->login(2);
        $this->withHeader('X-Message-Center', 'dialog')->get(route('message-center.index', ['message' => $message->id]))
            ->assertOk()->assertSee($url, false)->assertSee('标记为已处理')->assertSee($imageUrl, false);
        $this->assertSame('historical attachment', $this->get($imageUrl)->assertOk()->streamedContent());
        $this->postJson($url)->assertOk();
        $receipt = $message->recipients()->sole();
        $this->assertNotNull($receipt->read_at);
        $this->assertNotNull($receipt->processed_at);
        $this->assertEquals(2, $receipt->processed_by);
        $this->travel(1)->minute();
        $this->postJson($url)->assertOk();
        $this->assertEquals($receipt->processed_at, $receipt->fresh()->processed_at);
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonPath('items.0.id', $message->id);

        $legacyMessage = $this->legacyTodo(2);
        $portal = new Portal(['code' => 'yunying', 'name' => '运营']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn(['portal' => $portal, 'user' => Admin::user()]);
        $this->post(route('operation.internal-messages.process', $legacyMessage))->assertRedirect();
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonPath('items.0.id', $legacyMessage->id);
    }

    public function test_listing_assignment_and_publication_keep_each_recipients_task_independent(): void
    {
        Schema::create('aikaipin_products', function (Blueprint $table): void {
            $table->id();
            $table->string('product_code');
            $table->string('name');
            $table->timestamps();
        });
        $product = AikaipinProduct::query()->create(['product_code' => 'AI-082', 'name' => '测试商品']);
        $managerMessage = $this->legacyTodo(1);
        $task = AiProductListingTask::query()->create([
            'aikaipin_product_id' => $product->id, 'department_id' => 40, 'manager_user_id' => 1,
            'manager_recipient_id' => $managerMessage->recipients()->sole()->id, 'status' => AiProductListingTask::STATUS_PENDING_ASSIGNMENT,
        ]);
        $url = route('message-center.assign', $managerMessage);
        $this->login(2);
        $this->postJson($url, ['assignee_id' => '2'])->assertNotFound();

        $this->login(1);
        $this->withHeader('X-Message-Center', 'dialog')->get(route('message-center.index', ['message' => $managerMessage->id]))
            ->assertOk()->assertSee($url, false)->assertSee('本部门全部运营（2 人）')->assertDontSee('tester_4');
        $this->postJson(route('message-center.process', $managerMessage))->assertUnprocessable();
        $this->postJson($url, ['assignee_id' => '4'])->assertUnprocessable();
        $this->postJson($url, ['assignee_id' => 'all'])->assertOk();
        $this->postJson($url, ['assignee_id' => '2'])->assertUnprocessable();
        $this->assertDatabaseCount('internal_messages', 3);
        $this->assertDatabaseCount('ai_product_listing_tasks', 2);
        $this->assertNotNull($managerMessage->recipients()->sole()->processed_at);

        $assignedMessageId = DB::table('internal_message_recipients')->where('id', $task->fresh()->assignee_recipient_id)->value('internal_message_id');
        $this->login(2);
        $this->get(route('message-center.index', ['message' => $assignedMessageId]))
            ->assertOk()->assertSee('去上架商品')->assertSee('/operation/ai-product-library?keyword=AI-082', false);
        $this->postJson(route('message-center.process', $assignedMessageId))->assertUnprocessable();
        $publication = new AiProductShopifyPublication(['id' => 90]);
        $this->assertSame(1, app(AiProductListingPushService::class)->completeForPublication($product, Admin::user(), $publication));
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonPath('items.0.id', $assignedMessageId);
        $this->login(3);
        $this->getJson(route('message-center.feed', ['tab' => 'pending']))->assertJsonCount(1, 'items');
        $this->getJson(route('message-center.feed', ['tab' => 'processed']))->assertJsonCount(0, 'items');

        $this->login(1);
        $singleMessage = $this->legacyTodo(1);
        $singleTask = AiProductListingTask::query()->create([
            'aikaipin_product_id' => $product->id, 'department_id' => 40, 'manager_user_id' => 1,
            'manager_recipient_id' => $singleMessage->recipients()->sole()->id, 'status' => AiProductListingTask::STATUS_PENDING_ASSIGNMENT,
        ]);
        $this->postJson(route('message-center.assign', $singleMessage), ['assignee_id' => '3'])->assertOk();
        $this->assertEquals(3, $singleTask->fresh()->assignee_user_id);
        $this->get(route('message-center.index', ['tab' => 'sent', 'message' => $singleMessage->id]))
            ->assertOk()->assertSee('运营 1')->assertDontSee(route('message-center.assign', $singleMessage), false);
    }

    public function test_popup_image_only_notice_is_private_and_invalid_files_are_rejected(): void
    {
        Storage::fake('local');
        $this->login(5);
        $headers = ['Accept' => 'application/json'];
        $fields = ['title' => '图片通知', 'popup' => '1', 'recipient_ids' => [2]];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR0sAAAAASUVORK5CYII=');

        $this->post(route('message-center.store'), $fields, $headers)->assertUnprocessable()->assertJsonValidationErrors('content');
        $textFile = UploadedFile::fake()->createWithContent('fake.txt', 'not an image');
        $this->post(route('message-center.store'), $fields + [
            'images' => [new UploadedFile($textFile->getPathname(), 'fake.png', 'image/png', null, true)],
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->post(route('message-center.store'), $fields + [
            'images' => [UploadedFile::fake()->createWithContent('sample.png', $png)],
        ], $headers)->assertCreated();

        $message = InternalMessage::query()->sole();
        $attachment = $message->images()->sole();
        $url = route('message-center.image', [$message, $attachment], false);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertNull($message->content);
        $this->assertSame($png, $this->get($url)->assertOk()->streamedContent());

        $this->login(2);
        $this->getJson(route('message-center.feed'))->assertJsonPath('popups.0.images.0.url', $url);
        $this->assertSame($png, $this->get($url)->assertOk()->streamedContent());
        $this->assertNull($message->recipients()->sole()->read_at);

        $this->login(3);
        $this->get($url)->assertNotFound();
        $this->getJson(route('message-center.feed'))->assertJsonCount(0, 'popups');
    }

    private function login(int $id): void
    {
        Admin::guard()->setUser(AdminUser::query()->findOrFail($id));
    }

    private function legacyTodo(int $recipientId): InternalMessage
    {
        $message = InternalMessage::query()->create([
            'title' => '测试待办', 'sender_user_id' => 1, 'sender_name' => '运营 1',
            'sender_portal_code' => 'yunying', 'sender_portal_name' => '运营', 'published_at' => now(),
        ]);
        $message->recipients()->create(['recipient_user_id' => $recipientId]);

        return $message;
    }
}
