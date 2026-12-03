<?php

namespace App\WorkOrders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class WorkOrderClient
{
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function list(array $query): array
    {
        return $this->data($this->send(fn () => $this->client()->get('/tickets', $query)));
    }

    public function history(WorkOrder $order, int $after = 0, int $limit = 100): array
    {
        $path = $this->ticketPath($order).'/history';
        $data = $this->data($this->send(fn () => $this->client()->get($path, ['after' => $after, 'limit' => $limit])));
        $this->assertTicket($order, $data['ticket'] ?? []);
        if (! is_array($data['items'] ?? null) || ! array_is_list($data['items'])) {
            throw new RemoteWorkOrderException('invalid_response', true);
        }

        return $data;
    }

    public function timeline(WorkOrder $order): array
    {
        $items = [];
        $after = 0;
        do {
            $page = $this->history($order, $after);
            foreach ($page['items'] as $item) {
                if (! is_array($item) || ! is_int($item['id'] ?? null) || ! is_int($item['occurredAt'] ?? null)) {
                    throw new RemoteWorkOrderException('invalid_response', true);
                }
                if (! in_array($item['kind'] ?? null, ['assigned', 'reassigned'], true)) {
                    $items[$item['id']] = $item;
                }
            }
            $next = $page['nextAfter'] ?? null;
            if ($next !== null && (! is_int($next) || $next <= $after)) {
                throw new RemoteWorkOrderException('invalid_response', true);
            }
            $after = $next;
        } while ($after !== null);

        usort($items, fn (array $left, array $right): int =>
            [$right['occurredAt'], $right['id']] <=> [$left['occurredAt'], $left['id']]);

        return ['ticket' => $page['ticket'], 'items' => $items];
    }

    public function create(WorkOrder $order, array $payload): array
    {
        $ticket = $this->data($this->send(fn () => $this->client()->post('/tickets', $payload)));
        $this->assertTicket($order, $ticket);

        return $ticket;
    }

    public function review(WorkOrder $order, array $payload): array
    {
        $path = $this->ticketPath($order).'/reviews';
        $result = $this->data($this->send(fn () => $this->client()->post($path, $payload)));
        if (! in_array($result['status'] ?? null, WorkOrder::STATUSES, true)) {
            throw new RemoteWorkOrderException('invalid_response', true);
        }

        return $result;
    }

    public function upload(string $name, string $mime, string $bytes): string
    {
        $path = '/attachments?'.http_build_query(['name' => $name], '', '&', PHP_QUERY_RFC3986);
        $file = $this->data($this->send(fn () => $this->client()->withBody($bytes, $mime)->post($path)));
        if (! is_string($file['id'] ?? null) || ! preg_match('/^[a-f\d-]{36}$/D', $file['id'])) {
            throw new RemoteWorkOrderException('invalid_response', true);
        }

        return $file['id'];
    }

    public function image(string $id): Response
    {
        $response = $this->send(fn () => $this->client()->accept('image/png, image/jpeg, image/webp')->get('/attachments/'.$id));
        if (! in_array($response->header('Content-Type'), self::IMAGE_TYPES, true) || strlen($response->body()) > 5 * 1024 * 1024) {
            throw new RemoteWorkOrderException('invalid_response');
        }

        return $response;
    }

    private function assertTicket(WorkOrder $order, mixed $ticket): void
    {
        if (! is_array($ticket) || ($ticket['sourceTicketId'] ?? null) !== $order->source_id
            || ! is_int($ticket['id'] ?? null) || $ticket['id'] < 1
            || ($order->remote_id && (int) $order->remote_id !== $ticket['id'])
            || ! is_string($ticket['number'] ?? null) || strlen($ticket['number']) > 80
            || ! in_array($ticket['status'] ?? null, WorkOrder::STATUSES, true)) {
            throw new RemoteWorkOrderException('invalid_response', true);
        }
    }

    private function ticketPath(WorkOrder $order): string
    {
        return '/tickets/'.rawurlencode($order->source_id);
    }

    private function client(): PendingRequest
    {
        $base = rtrim((string) config('work_orders.base_url'), '/');
        $url = parse_url($base);
        $token = (string) config('work_orders.token');
        $local = ! app()->isProduction() && ($url['scheme'] ?? null) === 'http'
            && in_array($url['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);
        if (! is_array($url) || empty($url['host']) || ! in_array($url['path'] ?? '', ['', '/'], true)
            || isset($url['user']) || isset($url['query']) || isset($url['fragment'])
            || (($url['scheme'] ?? null) !== 'https' && ! $local) || strlen($token) < 24) {
            throw new RemoteWorkOrderException('not_configured');
        }

        return Http::baseUrl($base.'/api/integrations/v1')->withToken($token)->acceptJson()
            ->withoutRedirecting()->connectTimeout(3)->timeout(10);
    }

    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new RemoteWorkOrderException('connection', true);
        }

        if (! $response->successful()) {
            $status = $response->status();
            $reason = match (true) {
                $status === 429 => 'rate_limited',
                $status >= 500 => 'unavailable',
                $status === 401 || $status === 403 => 'auth_failed',
                $status === 404 => 'not_found',
                $response->json('error') === 'ORDER_STALE_REVIEW' => 'stale_review',
                $response->json('error') === 'ORDER_DUPLICATE_CONFLICT' => 'duplicate_conflict',
                $response->json('error') === 'ORDER_FILES_INVALID' => 'invalid_files',
                default => 'rejected',
            };
            throw new RemoteWorkOrderException($reason, $status === 429 || $status >= 500);
        }

        return $response;
    }

    private function data(Response $response): array
    {
        $body = $response->json();
        if (! is_array($body) || ($body['code'] ?? null) !== 0 || ! is_array($body['data'] ?? null)) {
            throw new RemoteWorkOrderException('invalid_response', true);
        }

        return $body['data'];
    }
}
