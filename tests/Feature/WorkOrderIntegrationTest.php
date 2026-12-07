<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceDingTalkSession;
use App\Http\Middleware\UseEnterpriseSessionDomain;
use App\Models\AdminUser;
use App\WorkOrders\WorkOrder;
use App\WorkOrders\WorkOrderEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkOrderIntegrationTest extends TestCase
{
    private const HOST = 'https://processor.example.test/api/integrations/v1';

    private const OUTBOUND = 'outbound-token-only-for-tests';

    private const INBOUND = 'inbound-token-only-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'work_orders.enabled' => true,
            'work_orders.base_url' => 'https://processor.example.test',
            'work_orders.token' => self::OUTBOUND,
            'work_orders.callback_token' => self::INBOUND,
        ]);
        $this->withoutMiddleware([UseEnterpriseSessionDomain::class, EnforceDingTalkSession::class]);
        (require database_path('migrations/2026_12_03_000001_create_erp_work_order_tables.php'))->up();
        (require database_path('migrations/2026_12_07_000002_add_classification_to_erp_work_orders.php'))->up();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_members_can_report_and_administrators_can_read_but_cannot_act_for_them(): void
    {
        $this->actingAs($this->account(11, false), 'admin');
        $id = $this->createOrder();
        $this->getJson('/work-orders')->assertOk()->assertJsonPath('items.0.id', $id);
        $this->getJson('/work-orders/'.$id)->assertOk()->assertJsonPath('ticket.requesterName', 'User 11');

        $this->actingAs($this->account(12, false), 'admin');
        $second = $this->createOrder();
        $this->getJson('/work-orders')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $second);
        $this->getJson('/work-orders/'.$id)->assertNotFound();
        $this->postJson('/work-orders/'.$id.'/reviews', [])->assertNotFound();
        $this->postJson('/work-orders/'.$id.'/deliveries/1/retry')->assertNotFound();
        $this->getJson('/work-orders/'.$id.'/events/1/attachments/'.Str::uuid())->assertNotFound();

        $event = WorkOrder::findOrFail($id)->events()->firstOrFail();
        $event->update(['state' => 'failed', 'error_code' => 'connection']);
        WorkOrder::findOrFail($id)->update(['submission_id' => (string) Str::uuid(), 'remote_status' => 'inReview']);

        $this->actingAs($this->account(13), 'admin');
        $this->getJson('/work-orders')->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.1.requesterName', 'User 11');
        $this->getJson('/work-orders?keyword=User%2011')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $id);
        $this->getJson('/work-orders/'.$id)->assertOk()->assertJsonPath('canReview', false)
            ->assertJsonPath('deliveries.0.canRetry', false);
        $this->getJson('/work-orders/badge')->assertOk()->assertJsonPath('count', 0);
        $this->postJson('/work-orders/'.$id.'/reviews', [])->assertNotFound();
        $this->postJson('/work-orders/'.$id.'/deliveries/'.$event->getKey().'/retry')->assertNotFound();

        $this->actingAs($this->account(14)->forceFill(['status' => AdminUser::STATUS_BANNED]), 'admin');
        $this->getJson('/work-orders')->assertForbidden();
        $this->getJson('/work-orders/badge')->assertForbidden();
        $this->postJson('/work-orders', [])->assertForbidden();
    }

    public function test_creation_delivery_and_review_rounds_follow_the_processor_contract(): void
    {
        $this->actingAs($this->account(11, false), 'admin');
        $requestId = (string) Str::uuid();
        $id = $this->createOrder($requestId);
        $this->assertSame($id, $this->createOrder($requestId));
        $order = WorkOrder::findOrFail($id);
        $firstRound = (string) Str::uuid();
        $secondRound = (string) Str::uuid();
        $image = (string) Str::uuid();
        $timestamp = now()->getTimestampMs();
        $reviewRequests = [];
        Http::fake(function (Request $request) use ($order, $firstRound, $secondRound, $image, &$timestamp, &$reviewRequests) {
            if ($request->url() === self::HOST.'/tickets' && $request->method() === 'POST') {
                return Http::response(['code' => 0, 'data' => [
                    'id' => 42, 'number' => 'WO-000042', 'sourceTicketId' => $order->source_id, 'status' => 'unassigned',
                    'updatedAt' => $timestamp,
                ]]);
            }
            if (str_contains($request->url(), '/history')) {
                $round = $reviewRequests ? $secondRound : $firstRound;
                $event = ['id' => 4, 'kind' => 'submitted', 'submissionId' => $round, 'occurredAt' => $timestamp, 'attachments' => [
                    ['id' => $image, 'name' => 'result.png'],
                ]];
                return Http::response(['code' => 0, 'data' => [
                    'ticket' => ['id' => 42, 'number' => 'WO-000042', 'sourceTicketId' => $order->source_id,
                        'status' => 'inReview', 'updatedAt' => $timestamp, 'latest' => $event],
                    'items' => [$event], 'nextAfter' => null,
                ]]);
            }
            if (str_ends_with($request->url(), '/reviews')) {
                $reviewRequests[] = $request->data();
                return Http::response(['code' => 0, 'data' => ['status' => $request['decision'] === 'returned' ? 'returned' : 'closed']]);
            }
            if ($request->url() === self::HOST.'/attachments/'.$image) {
                return Http::response('image bytes', 200, ['Content-Type' => 'image/png']);
            }
            if (str_contains($request->url(), '/attachments?')) {
                $this->assertSame('image/png', $request->header('Content-Type')[0]);
                return Http::response(['code' => 0, 'data' => ['id' => $image]]);
            }
            $this->fail('Unexpected method or work order endpoint.');
        });
        $this->artisan('work-orders:deliver')->assertSuccessful();
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === self::HOST.'/tickets'
            && $request['requesterId'] === 'erp-user-11' && $request['requesterName'] === 'User 11'
            && $request['description'] === "处理优先级：低 · 工单类型：Bug 修复\n\nExample request"
            && $request['attachmentIds'] === [$image] && $request->hasHeader('Authorization', 'Bearer '.self::OUTBOUND));
        $this->assertSame('unassigned', $order->fresh()->remote_status);
        $this->assertSame([], Storage::disk('local')->allFiles('work-orders/outgoing'));

        $timestamp += 1000;
        $callback = $this->resultEvent($order, $firstRound, 'work-order-4', $timestamp);
        $this->postJson('/api/integrations/v1/ticket-events', $callback)->assertUnauthorized();
        $this->sendCallback($callback)->assertNoContent();
        $this->sendCallback($callback)->assertNoContent();
        $this->assertSame(1, WorkOrderEvent::where('state', 'received')->count());
        $this->getJson('/work-orders/badge')->assertJsonPath('count', 1);
        $this->getJson('/work-orders/'.$id)->assertJsonPath('canReview', true);
        $this->get('/work-orders/'.$id.'/events/4/attachments/'.$image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/work-orders/'.$id.'/events/4/attachments/'.Str::uuid())->assertNotFound();
        $this->actingAs($this->account(12), 'admin');
        $this->get('/work-orders/'.$id.'/events/4/attachments/'.$image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->account(11, false), 'admin');
        $this->postJson('/work-orders/'.$id.'/reviews', [
            'submission_id' => $firstRound, 'decision' => 'returned',
        ])->assertUnprocessable();
        $this->postJson('/work-orders/'.$id.'/reviews', [
            'submission_id' => $firstRound, 'decision' => 'returned', 'reason' => 'Please revise', 'reason_type' => 'scopeChange',
        ])->assertAccepted();
        $this->artisan('work-orders:deliver')->assertSuccessful();
        $this->assertSame('returned', $order->fresh()->remote_status);
        $this->getJson('/work-orders/badge')->assertJsonPath('count', 0);

        $timestamp += 1000;
        $this->sendCallback($this->resultEvent($order, $secondRound, 'work-order-7', $timestamp))->assertNoContent();
        $this->postJson('/work-orders/'.$id.'/reviews', ['submission_id' => $secondRound, 'decision' => 'approved'])->assertAccepted();
        $this->artisan('work-orders:deliver')->assertSuccessful();
        $this->assertSame('closed', $order->fresh()->remote_status);
        $this->assertCount(2, $reviewRequests);
        $this->assertSame('scopeChange', $reviewRequests[0]['reasonType']);
        $this->assertSame('User 11', $reviewRequests[1]['reviewerName']);
        $this->assertNotSame($reviewRequests[0]['eventId'], $reviewRequests[1]['eventId']);
    }

    public function test_ordinary_members_and_administrators_see_their_respective_work_order_entry(): void
    {
        app()->setLocale('zh-CN');
        $member = $this->account(21, false);
        $administrator = $this->account(22);
        $disabled = $this->account(23, false)->forceFill(['status' => AdminUser::STATUS_BANNED]);

        foreach (['trigger', 'panel'] as $partial) {
            $this->assertStringContainsString('我的工单', view('work-orders.'.$partial, ['workOrderUser' => $member])->render());
            $this->assertStringContainsString('全部工单', view('work-orders.'.$partial, ['workOrderUser' => $administrator])->render());
            $this->assertSame('', trim(view('work-orders.'.$partial, ['workOrderUser' => $disabled])->render()));
        }
    }

    public function test_timeline_reads_later_pages_before_sorting_and_hides_assignment_events(): void
    {
        $this->actingAs($this->account(11), 'admin');
        $id = $this->createOrder();
        $order = WorkOrder::findOrFail($id);
        $order->update(['remote_id' => 42, 'remote_number' => 'WO-000042']);
        $ticket = [
            'id' => 42, 'number' => 'WO-000042', 'sourceTicketId' => $order->source_id,
            'status' => 'closed', 'updatedAt' => 4000, 'estimatedMinutes' => 2894,
            'assigneeName' => 'Hidden',
        ];
        Http::fake(function (Request $request) use ($ticket) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $first = $query['after'] === '0';
            return Http::response(['code' => 0, 'data' => [
                'ticket' => $ticket,
                'items' => $first ? [
                    ['id' => 1, 'occurredAt' => 1000, 'kind' => 'created'],
                    ['id' => 2, 'occurredAt' => 2000, 'kind' => 'assigned'],
                ] : [
                    ['id' => 3, 'occurredAt' => 4000, 'kind' => 'reassigned'],
                    ['id' => 4, 'occurredAt' => 4000, 'kind' => 'submitted'],
                    ['id' => 5, 'occurredAt' => 4000, 'kind' => 'approved'],
                ],
                'nextAfter' => $first ? 2 : null,
            ]]);
        });

        $this->getJson('/work-orders/'.$id)->assertOk()
            ->assertJsonPath('items.0.id', 5)->assertJsonPath('items.1.id', 4)->assertJsonPath('items.2.id', 1)
            ->assertJsonCount(3, 'items')->assertJsonPath('ticket.estimatedMinutes', 2894)
            ->assertJsonMissingPath('ticket.assigneeName');
        Http::assertSentCount(2);
    }

    public function test_retry_preserves_the_exact_outgoing_request_after_failure(): void
    {
        $this->actingAs($this->account(11), 'admin');
        $id = $this->createOrder();
        $order = WorkOrder::findOrFail($id);
        $event = $order->events()->firstOrFail();
        $requests = [];
        Http::fake(function (Request $request) use ($order, &$requests) {
            if (str_contains($request->url(), '/attachments?')) {
                return Http::response(['code' => 0, 'data' => ['id' => '9bce8e7b-e29e-4532-950b-99531b843298']]);
            }
            $requests[] = $request->data();
            if (count($requests) === 1) {
                return Http::response(['error' => 'UNAVAILABLE'], 503);
            }
            if (count($requests) === 2) {
                return Http::response(['error' => 'TOKEN_REJECTED'], 401);
            }
            return Http::response(['code' => 0, 'data' => [
                'id' => 42, 'number' => 'WO-000042', 'sourceTicketId' => $order->source_id, 'status' => 'unassigned',
                'updatedAt' => now()->getTimestampMs(),
            ]]);
        });
        $this->artisan('work-orders:deliver')->assertSuccessful();
        $this->assertSame('pending', $event->fresh()->state);
        $this->assertSame(1, $event->fresh()->attempts);
        $this->travel(1)->minutes();
        $this->artisan('work-orders:deliver')->assertSuccessful();
        $this->assertSame('failed', $event->fresh()->state);
        $this->postJson('/work-orders/'.$id.'/deliveries/'.$event->getKey().'/retry')->assertAccepted();
        $this->artisan('work-orders:deliver')->assertSuccessful();
        $this->assertSame('sent', $event->fresh()->state);
        $this->assertSame($requests[0], $requests[1]);
        $this->assertSame($requests[0], $requests[2]);
        $this->assertCount(1, $requests[0]['attachmentIds']);
    }

    private function account(int $id, bool $administrator = true): AdminUser
    {
        $user = new class extends AdminUser
        {
            public bool $administrator = true;

            public function isAdministrator(): bool
            {
                return $this->administrator;
            }
        };
        $user->administrator = $administrator;

        return $user->forceFill(['id' => $id, 'name' => 'User '.$id, 'username' => 'user'.$id, 'status' => 1]);
    }

    public function test_classification_is_validated_and_displayed_with_compatible_processor_payload(): void
    {
        $user = $this->account(11, false);
        $this->actingAs($user, 'admin');
        $base = ['request_id' => (string) Str::uuid(), 'title' => 'New report', 'description' => 'Please add a report'];
        $this->postJson('/work-orders', $base)->assertUnprocessable()->assertJsonValidationErrors('ticket_type');
        $this->postJson('/work-orders', [...$base, 'priority' => 'urgent', 'ticket_type' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors(['priority', 'ticket_type']);
        $this->postJson('/work-orders', [...$base, 'description' => str_repeat('a', 8000), 'ticket_type' => 'bugFix'])
            ->assertUnprocessable()->assertJsonValidationErrors('description');

        $id = $this->postJson('/work-orders', [...$base, 'priority' => 'high', 'ticket_type' => 'newFeature'])
            ->assertAccepted()->json('id');
        $this->getJson('/work-orders')->assertOk()->assertJsonPath('items.0.priority', 'high')
            ->assertJsonPath('items.0.ticketType', 'newFeature');
        $this->getJson('/work-orders/'.$id)->assertOk()->assertJsonPath('ticket.description', $base['description']);
        $payload = WorkOrder::findOrFail($id)->events()->firstOrFail()->payload['request'];
        $this->assertSame("处理优先级：高 · 工单类型：新功能开发\n\nPlease add a report", $payload['description']);
        $this->assertArrayNotHasKey('priority', $payload);
        $this->assertArrayNotHasKey('ticketType', $payload);
        $panel = view('work-orders.panel', ['workOrderUser' => $user])->render();
        $this->assertMatchesRegularExpression('/<option value="low"\s+selected\b/', $panel);
    }

    private function createOrder(?string $requestId = null): int
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jgS8AAAAASUVORK5CYII=');
        return $this->withHeader('Accept', 'application/json')->post('/work-orders', [
            'request_id' => $requestId ?? (string) Str::uuid(),
            'title' => 'Check order',
            'description' => 'Example request',
            'ticket_type' => 'bugFix',
            'attachments' => [UploadedFile::fake()->createWithContent('source.png', $png)],
        ])->assertAccepted()->json('id');
    }

    private function resultEvent(WorkOrder $order, string $submission, string $event, int $timestamp): array
    {
        return [
            'eventId' => $event, 'type' => 'result.submitted',
            'sourceTicketId' => $order->source_id, 'ticketId' => 42, 'ticketNumber' => 'WO-000042',
            'occurredAt' => \Carbon\CarbonImmutable::createFromTimestampMs($timestamp)->toISOString(),
            'submissionId' => $submission, 'round' => 1, 'text' => 'Result', 'attachments' => [],
        ];
    }

    private function sendCallback(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/integrations/v1/ticket-events', $payload, ['Authorization' => 'Bearer '.self::INBOUND]);
    }
}
