<?php

namespace App\Console\Commands;

use App\WorkOrders\WorkOrderDelivery;
use Illuminate\Console\Command;

final class DeliverWorkOrders extends Command
{
    protected $signature = 'work-orders:deliver {--limit=12}';

    public function handle(WorkOrderDelivery $delivery): int
    {
        if (config('work_orders.enabled')) {
            $delivery->run(max(1, min(50, (int) $this->option('limit'))));
        }

        return self::SUCCESS;
    }
}
