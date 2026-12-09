<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\Department;
use App\Models\InternalMessage;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AssistantStoreOrderAlertTest extends TestCase
{
    private const PATH = '/api/integrations/v1/assistant/store-order-alert';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = bin2hex(random_bytes(24));
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null,
            'assistant_order_alerts.token' => $this->token,
            'assistant_order_alerts.reserve_owner_ids' => null,
            'assistant_order_alerts.brush_owner_id' => '10',
            'assistant_order_alerts.reserve_owner_id' => '11',
        ]);
        DB::purge('sqlite');

        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('admin_role_users', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->string('position')->nullable();
            $table->string('position_slot')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
        $root = Department::create(['name' => 'Assistant', 'slug' => 'dept-000004']);
        $first = Department::create(['name' => 'First Assistant department', 'slug' => 'dept-000013', 'parent_id' => $root->id]);
        $second = Department::create(['name' => 'Second Assistant department', 'slug' => 'second', 'parent_id' => $root->id]);
        $third = Department::create(['name' => 'Third Assistant department', 'slug' => 'third', 'parent_id' => $root->id]);
        $reserve = Department::create(['name' => 'Reserve Operations department', 'slug' => 'reserve']);
        foreach ([
            '2026_09_30_000013_create_assistant_domain_store_tables.php',
            '2026_10_09_000001_add_assistant_domain_store_department_access.php',
            '2026_10_20_000002_add_assistant_store_ownership.php',
            '2026_10_30_000002_create_internal_messages.php',
            '2026_10_30_000003_create_assistant_domain_store_owner_histories.php',
            '2026_11_11_000001_add_operation_department_to_assistant_store_ownership.php',
            '2026_12_05_000001_add_notification_center_fields.php',
            '2026_12_09_000002_add_order_alert_to_assistant_domain_stores.php',
            '2026_12_10_000001_link_store_order_alert_messages_to_stores.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        DB::table('admin_users')->insert([
            ['id' => 10, 'name' => 'Brush owner', 'username' => 'shuadan', 'status' => 1],
            ['id' => 11, 'name' => 'Reserve owner', 'username' => 'beiyong', 'status' => 1],
            ['id' => 12, 'name' => 'Normal owner', 'username' => 'operator', 'status' => 1],
            ['id' => 13, 'name' => 'Shared member', 'username' => 'shared', 'status' => 1],
            ['id' => 14, 'name' => 'Authorized member', 'username' => 'authorized', 'status' => 1],
            ['id' => 15, 'name' => 'Disabled member', 'username' => 'disabled', 'status' => 0],
            ['id' => 16, 'name' => 'Unrelated member', 'username' => 'unrelated', 'status' => 1],
            ['id' => 17, 'name' => 'Non-authorized Assistant member', 'username' => 'other-assistant', 'status' => 1],
        ]);
        DB::table('admin_role_users')->insert([
            ['user_id' => 12, 'role_id' => $reserve->id],
            ['user_id' => 13, 'role_id' => $first->id],
            ['user_id' => 13, 'role_id' => $second->id],
            ['user_id' => 14, 'role_id' => $second->id],
            ['user_id' => 15, 'role_id' => $first->id],
            ['user_id' => 16, 'role_id' => $reserve->id],
            ['user_id' => 17, 'role_id' => $third->id],
        ]);
    }

    private function store(string $name, ?int $ownerId, string $domain = 'example.test'): AssistantDomainStore
    {
        return AssistantDomainStore::create(['shop_name' => $name, 'domain' => $domain, 'owner_user_id' => $ownerId]);
    }

    private function sendAlert(string $name, bool $alert): TestResponse
    {
        return $this->postJson(self::PATH, ['shop_name' => $name, 'order_alert' => $alert], [
            'Authorization' => 'Bearer '.$this->token,
        ]);
    }

    public function test_reserve_alert_notifies_only_authorized_active_departments_once(): void
    {
        $store = $this->store('shop-alert', null);
        $store->authorizedDepartments()->attach(Department::query()->whereIn('slug', ['dept-000013', 'second', 'reserve'])->pluck('id'));

        $this->sendAlert($store->shop_name, true)->assertOk()->assertExactJson(['result' => 'raised', 'order_alert' => true]);
        $this->sendAlert($store->shop_name, true)->assertOk()->assertExactJson(['result' => 'unchanged', 'order_alert' => true]);
        self::assertTrue($store->fresh()->order_alert);
        self::assertSame($store->updated_at->format('Y-m-d H:i:s'), $store->fresh()->updated_at->format('Y-m-d H:i:s'));
        $message = InternalMessage::query()->sole();
        self::assertTrue($message->isNotice());
        self::assertSame($store->id, (int) $message->order_alert_store_id);
        self::assertSame([13, 14], $message->recipients()->orderBy('recipient_user_id')->pluck('recipient_user_id')->all());

        $this->sendAlert($store->shop_name, false)->assertOk()->assertExactJson(['result' => 'cleared', 'order_alert' => false]);
        $this->sendAlert($store->shop_name, false)->assertOk()->assertJsonPath('result', 'unchanged');
        self::assertFalse($store->fresh()->order_alert);
        self::assertSame(1, InternalMessage::query()->count());
    }

    public function test_only_the_two_configured_accounts_are_treated_as_reserve_and_assignment_clears_alert(): void
    {
        $brush = $this->store('brush', 10);
        $reserve = $this->store('reserve', 11);
        $normal = $this->store('normal', 12);
        $this->sendAlert($brush->shop_name, true)->assertOk()->assertJsonPath('order_alert', true);
        $this->sendAlert($reserve->shop_name, true)->assertOk()->assertJsonPath('order_alert', true);
        $this->sendAlert($normal->shop_name, true)->assertOk()->assertExactJson(['result' => 'not_needed', 'order_alert' => false]);
        self::assertSame(0, InternalMessage::query()->count());

        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id');
            $table->dateTime('order_created_at');
        });
        $timeline = app(AssistantStoreOwnerTimelineService::class);
        $timeline->ensureBaseline($reserve, from: Carbon::parse('2026-01-01 00:00:00', 'UTC'));
        $timeline->assign($reserve->fresh(), AdminUser::findOrFail(12), null, Carbon::parse('2026-01-02 00:00:00', 'UTC'));

        self::assertFalse($reserve->fresh()->order_alert);
        self::assertTrue($brush->fresh()->order_alert);
        self::assertSame(2, $reserve->ownerHistories()->count());
        $this->sendAlert($reserve->shop_name, true)->assertOk()->assertJsonPath('result', 'not_needed');
    }

    public function test_authentication_validation_and_ambiguous_names_do_not_change_records(): void
    {
        $this->store('duplicate', null, 'first.test');
        $this->store('duplicate', null, 'second.test');

        $this->postJson(self::PATH, ['shop_name' => 'duplicate', 'order_alert' => true])->assertUnauthorized();
        $this->postJson(self::PATH, ['shop_name' => 'duplicate', 'order_alert' => 'true'], [
            'Authorization' => 'Bearer '.$this->token,
        ])->assertUnprocessable()->assertJsonValidationErrors('order_alert');
        $this->sendAlert('duplicate', true)->assertConflict();
        $this->sendAlert('missing shop', true)->assertNotFound();
        config(['assistant_order_alerts.reserve_owner_id' => null]);
        $this->sendAlert('duplicate', false)->assertStatus(503);

        self::assertSame(0, AssistantDomainStore::query()->where('order_alert', true)->count());
    }

    public function test_reserve_owner_list_accepts_multiple_ids_and_overrides_legacy_settings(): void
    {
        config(['assistant_order_alerts.reserve_owner_ids' => '10, 11, 13']);
        foreach ([10, 11, 13] as $ownerId) {
            $store = $this->store('store-'.$ownerId, $ownerId);
            $this->sendAlert($store->shop_name, true)->assertOk()->assertJsonPath('order_alert', true);
        }

        config(['assistant_order_alerts.reserve_owner_ids' => '13, 13']);
        $store = $this->store('formerly-reserve', 10);
        $this->sendAlert($store->shop_name, true)->assertOk()->assertExactJson(['result' => 'not_needed', 'order_alert' => false]);
    }

    public function test_invalid_list_does_not_apply_a_partial_configuration(): void
    {
        config(['assistant_order_alerts.reserve_owner_ids' => '10,invalid']);
        $store = $this->store('reserve-with-invalid-config', 10);
        $this->sendAlert($store->shop_name, true)->assertStatus(503);
        self::assertFalse($store->fresh()->order_alert);
    }

    public function test_list_filter_respects_assistant_department_store_scope(): void
    {
        $department = Department::query()->where('slug', 'second')->value('id');
        $visiblePending = $this->store('visible pending', null);
        $visibleNormal = $this->store('visible normal', 12);
        $unshared = $this->store('unshared pending', null);
        foreach ([$visiblePending, $visibleNormal] as $visible) {
            $visible->authorizedDepartments()->attach($department);
        }
        $this->sendAlert($visiblePending->shop_name, true)->assertOk();
        $this->sendAlert($unshared->shop_name, true)->assertOk();

        $controller = app(DomainStoreController::class);
        $filters = new \ReflectionMethod($controller, 'filters');
        $storeQuery = new \ReflectionMethod($controller, 'storeQuery');
        $user = AdminUser::findOrFail(14);
        foreach (['1' => $visiblePending->id, '0' => $visibleNormal->id] as $choice => $expected) {
            $request = Request::create('/domain-stores', 'GET', ['order_alert' => $choice]);
            $query = $storeQuery->invoke($controller, $user, $filters->invoke($controller, $request));
            self::assertSame([$expected], $query->pluck('id')->all());
        }
    }
}
