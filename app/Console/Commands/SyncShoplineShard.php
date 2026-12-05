<?php

namespace App\Console\Commands;

use App\Portals\FashionLogistics\ShoplineSyncShards;
use Illuminate\Console\Command;

class SyncShoplineShard extends Command
{
    protected $signature = 'fashion-logistics:sync-shopline-shard {shard}';

    protected $description = 'Process eligible Shopline stores in one synchronization shard';

    public function handle(ShoplineSyncShards $shards): int
    {
        $shard = filter_var($this->argument('shard'), FILTER_VALIDATE_INT);
        if ($shard === false || $shard < 0 || $shard >= ShoplineSyncShards::count()) {
            return self::INVALID;
        }

        $shards->run($shard);

        return self::SUCCESS;
    }
}
