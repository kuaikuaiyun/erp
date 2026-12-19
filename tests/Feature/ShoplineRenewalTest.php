<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DailyShoplineRenewal;
use App\Models\Portal;
use App\Models\Department;
use App\Portals\Assistant\AssistantStoreOwnerService;
use Illuminate\Support\Facades\DB;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use App\Portals\Operation\Http\Controllers\DailySubmissionController;
use App\Portals\Assistant\Http\Controllers\ShoplineRenewalReviewController;
use Illuminate\Http\Request;
use Tests\TestCase;

class ShoplineRenewalTest extends TestCase
{
    private const FORM = '/operation/daily-submissions/shopline-renewal';
    private const REVIEW = '/assistant/daily-submissions/shopline-renewals';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.shopline_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'shopline_test']);
        (require database_path('migrations/2026_12_19_000004_create_daily_shopline_renewals.php'))->up();
        $db = DB::connection('shopline_test');
        $db->statement('CREATE TABLE assistant_projects (id INTEGER, name TEXT, assistant_department_id INTEGER, is_enabled INTEGER, sort INTEGER)');
        $db->statement("INSERT INTO assistant_projects VALUES (1,'Project',1,1,1),(2,'Hidden',2,1,2)");
        $db->statement('CREATE TABLE assistant_domain_stores (id INTEGER, owner_user_id INTEGER, site_builder TEXT, shop_name TEXT, domain TEXT, project TEXT, shop_status TEXT)');
        $db->statement("INSERT INTO assistant_domain_stores VALUES
            (1,15,'shopline','Store','example.com','Project','in_use'),
            (2,16,'shopline','Other','other.com','Project','in_use'),
            (3,15,'shopify','Shopify','shopify.com','Project','in_use'),
            (4,15,'shopline','Missing','','Project','in_use')");
        $owners = $this->mock(AssistantStoreOwnerService::class);
        $owners->shouldReceive('boundBusinessDepartmentForUser')->andReturn((new Department)->forceFill(['id' => 7, 'name' => '运营']));
        $owners->shouldReceive('assistantDepartmentIdsForOperationDepartment')->andReturn([1]);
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
            'user' => $user, 'portal' => (new Portal)->forceFill(['code' => $code])->setRelation('menus', collect()),
        ]);
    }

    public function test_shopline_requests_are_separate_and_scoped(): void
    {
        $this->asPortal('daily-report', 15);
        $data = ['assistant_project_id' => 1, 'store_id' => 1, 'store_name' => 'forged', 'domain' => 'forged.test'];
        $this->postJson(self::FORM, [])->assertJsonValidationErrors(['assistant_project_id', 'store_id', 'item_name']);
        $this->postJson(self::FORM, [...$data, 'assistant_project_id' => 2, 'item_name' => 'other'])
            ->assertJsonValidationErrors(['assistant_project_id', 'item_name']);
        $this->postJson('/operation/daily-submissions/purchase-renewal', [
            'request_type' => 'renewal', 'assistant_project_id' => 1, 'item_name' => 'shopline套餐续费和佣金支付',
        ])->assertJsonValidationErrors('item_name');

        foreach ([2, 3, 4] as $invalidStore) {
            $this->postJson(self::FORM, [...$data, 'store_id' => $invalidStore, 'item_name' => '支付佣金'])
                ->assertJsonValidationErrors('store_id');
        }
        foreach (['续费套餐', '支付佣金'] as $item) {
            $this->post(self::FORM, [...$data, 'item_name' => $item, 'operator_user_id' => 99])
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $form = app(DailySubmissionController::class)->index(Request::create(self::FORM), 'shopline-renewal');
        $this->assertSame([1], $form->getData()['projects']->pluck('id')->all());
        $this->assertSame([1], $form->getData()['shoplineStores']->pluck('id')->all());
        $this->assertSame(2, $form->getData()['history']->total());
        $record = DailyShoplineRenewal::findOrFail(1);
        $this->assertSame('Store', $record->store_name);
        $this->assertSame('example.com', $record->domain);
        $stores = DB::connection('shopline_test')->table('assistant_domain_stores')->where('id', 1);
        $stores->update(['project' => 'Hidden']);
        $this->postJson(self::FORM, [...$data, 'item_name' => '续费套餐'])->assertJsonValidationErrors('assistant_project_id');
        $stores->update(['owner_user_id' => 16]);
        $this->postJson(self::FORM, [...$data, 'item_name' => '续费套餐'])->assertJsonValidationErrors('store_id');
        $this->assertSame(15, $record->operator_user_id);
        $this->assertSame('Project', $record->project_name);
        $this->assertSame('pending', $record->status);
        $this->asPortal('zhuli', 19);
        $this->patch(self::REVIEW.'/1/processing')->assertRedirect();
        $this->assertSame('processing', $record->refresh()->status);
        $reply = ['decision' => 'processed', 'response_text' => '完成'];
        $this->patch(self::REVIEW.'/1/process', $reply)->assertRedirect();
        $this->assertSame('完成', $record->refresh()->response_text);
        $this->assertSame(19, $record->processed_by);
        $this->patch(self::REVIEW.'/1/process', $reply)->assertStatus(422);
        $other = DailyShoplineRenewal::findOrFail(2);
        $other->update(['operation_department_id' => 8]);
        $review = app(ShoplineRenewalReviewController::class)->index(Request::create(self::REVIEW, 'GET', ['store' => 'example']));
        $this->assertSame([1], $review->getData()['submissions']->pluck('id')->all());
        $this->patch(self::REVIEW.'/2/process', $reply)->assertForbidden();
        $this->patch(self::REVIEW.'/2/processing')->assertForbidden();
    }
}
