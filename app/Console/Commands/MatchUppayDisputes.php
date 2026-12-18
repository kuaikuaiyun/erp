<?php

namespace App\Console\Commands;

use App\Portals\Uppay\DisputeInbox;
use Illuminate\Console\Command;

final class MatchUppayDisputes extends Command
{
    protected $signature = 'uppay:match-disputes';

    protected $description = '重新匹配单包百货财务回传的待处理争议订单';

    public function handle(DisputeInbox $inbox): int
    {
        $this->info('本次匹配回传记录 '.$inbox->retry().' 笔');

        return self::SUCCESS;
    }
}
