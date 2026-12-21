<?php

namespace Tests\Feature;

use App\Portals\Assistant\AssistantEmailPurchaseSyncService;
use Mockery;
use Tests\TestCase;

class AssistantEmailPurchaseSyncCommandTest extends TestCase
{
    public function test_command_uses_the_automatic_sync(): void
    {
        $sync = Mockery::mock(AssistantEmailPurchaseSyncService::class);
        $sync->shouldReceive('synchronizeAutomatically')
            ->once()
            ->withNoArgs()
            ->andReturn([
                'source_count' => 12,
                'matched_store_count' => 8,
                'unmatched_store_count' => 4,
            ]);
        $this->app->instance(AssistantEmailPurchaseSyncService::class, $sync);

        $this->artisan('assistant:email-purchases:sync')
            ->expectsOutput('Source: 12; purchased stores: 8; other stores: 4.')
            ->assertSuccessful();
    }

    public function test_command_returns_failure_when_synchronization_fails(): void
    {
        $sync = Mockery::mock(AssistantEmailPurchaseSyncService::class);
        $sync->shouldReceive('synchronizeAutomatically')
            ->once()
            ->andThrow(new \RuntimeException('source unavailable'));
        $this->app->instance(AssistantEmailPurchaseSyncService::class, $sync);

        $this->artisan('assistant:email-purchases:sync')
            ->expectsOutputToContain('source unavailable')
            ->assertFailed();
    }
}
