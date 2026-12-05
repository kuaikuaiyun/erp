<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\InternalMessage;
use App\Models\InternalMessageRecipient;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Services\DepartmentAuthorizationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InternalMessagePreviewTest extends TestCase
{
    private const PREVIEW = 'operation.internal-messages.preview';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'admin.database.connection' => null,
            'work_orders.enabled' => false,
        ]);

        (require database_path('migrations/2026_09_28_000004_create_system_settings_tables.php'))->up();
        (require database_path('migrations/2026_10_30_000002_create_internal_messages.php'))->up();
        (require database_path('migrations/2026_10_30_000003_add_internal_message_processing.php'))->up();
        (require database_path('migrations/2026_12_05_000001_add_notification_center_fields.php'))->up();

        $user = (new AdminUser)->forceFill(['id' => 11, 'name' => '运营甲', 'status' => AdminUser::STATUS_ACTIVE]);
        $user->setRelation('roles', new Collection);
        $this->mock(DepartmentAuthorizationService::class)->shouldReceive('managedDepartmentIds')->andReturn(collect());
        $portal = new Portal(['code' => 'daily-report', 'name' => '日常提报系统']);
        $portal->setRelation('menus', new Collection);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn(compact('user', 'portal'));
    }

    public function test_read_and_work_states_are_filtered_independently_for_the_current_recipient(): void
    {
        $this->deliver('未读待办');
        $this->deliver('已读待办', read: true);
        $completed = $this->deliver('未读完结', completed: true);
        $this->deliver('已读完结', read: true, completed: true);
        $this->deliver('其他人的消息', userId: 12, source: 'review-center');

        $this->get(route(self::PREVIEW))
            ->assertOk()
            ->assertViewHas('stats', ['total' => 4, 'unread' => 2, 'read' => 2, 'pending' => 2, 'completed' => 2])
            ->assertViewHas('sources', fn ($sources) => $sources->keys()->all() === ['zhuli'])
            ->assertDontSee('其他人的消息');

        $this->get(route(self::PREVIEW, ['read_state' => 'unread', 'work_state' => 'completed']))
            ->assertOk()
            ->assertViewHas('recipients', fn (LengthAwarePaginator $recipients) => $recipients->pluck('internal_message_id')->all() === [$completed->id])
            ->assertViewHas('stats', ['total' => 1, 'unread' => 1, 'read' => 0, 'pending' => 0, 'completed' => 1]);
    }

    public function test_detail_with_attachment_does_not_update_either_recipient_or_legacy_counts(): void
    {
        $message = $this->deliver('带图片的历史消息');
        $message->recipients()->create(['recipient_user_id' => 12]);
        $image = $message->images()->create(['path' => 'test.png', 'original_name' => '测试图片.png']);
        $imageUrl = route('internal-messages.images.show', [$message, $image]);
        $imageContents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR0sAAAAASUVORK5CYII=');
        Storage::fake('public')->put($image->path, $imageContents);
        $expectedStates = $message->recipients()->orderBy('id')->get()->toArray();

        $this->get(route(self::PREVIEW, ['message' => $message->id]))
            ->assertOk()
            ->assertSee('测试图片.png')
            ->assertSee($imageUrl);
        $this->assertSame($imageContents, $this->get($imageUrl)->assertOk()->streamedContent());
        $this->assertSame($expectedStates, $message->recipients()->orderBy('id')->get()->toArray());

        $this->getJson(route('internal-messages.unread'))->assertOk()->assertJsonPath('unread_count', 1);
        $this->getJson(route('operation.internal-messages.pending-count'))->assertOk()->assertJsonPath('count', 1);
        $this->postJson(route('internal-messages.read', $message))->assertOk();

        $this->get(route(self::PREVIEW))
            ->assertOk()
            ->assertViewHas('stats', ['total' => 1, 'unread' => 0, 'read' => 1, 'pending' => 1, 'completed' => 0]);
        $this->assertNull($message->recipients()->where('recipient_user_id', 12)->firstOrFail()->read_at);
    }

    public function test_keyword_and_source_keep_the_requested_page_size_and_reject_foreign_details(): void
    {
        $foreign = $this->deliver('不属于我的消息', userId: 12);
        $this->deliver('折扣100元');
        $this->deliver('折扣100%', source: 'caigou');
        $this->get(route(self::PREVIEW, ['message' => $foreign->id]))->assertNotFound();

        for ($index = 1; $index <= 22; $index++) {
            $this->deliver('折扣100% '.$index);
        }

        $this->get(route(self::PREVIEW, ['keyword' => '100%', 'source' => 'zhuli', 'per_page' => 20, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('recipients', fn (LengthAwarePaginator $recipients) => $recipients->total() === 22
                && $recipients->currentPage() === 2 && $recipients->perPage() === 20 && $recipients->count() === 2
                && str_contains($recipients->previousPageUrl(), 'keyword=100%25'));
    }

    public function test_route_is_disabled_in_production(): void
    {
        $this->app->instance('env', 'production');

        $this->get(route(self::PREVIEW))->assertNotFound();
    }

    private function deliver(string $title, bool $read = false, bool $completed = false, int $userId = 11, string $source = 'zhuli'): InternalMessage
    {
        $message = InternalMessage::query()->create([
            'title' => $title,
            'content' => '一条历史消息',
            'sender_user_id' => 90,
            'sender_name' => '测试发送人',
            'sender_portal_code' => $source,
            'sender_portal_name' => $source,
            'published_at' => now(),
        ]);

        InternalMessageRecipient::query()->create([
            'internal_message_id' => $message->id,
            'recipient_user_id' => $userId,
            'read_at' => $read ? now() : null,
            'processed_at' => $completed ? now() : null,
        ]);

        return $message;
    }
}
