<?php

namespace App\Console\Commands;

use App\Models\AssistantDomainStore as Store;
use App\Models\AssistantDomainStoreOperationHistory as History;
use App\Portals\Assistant\StoreOperations;
use Illuminate\Console\Command;

class InitializeStoreOperations extends Command
{
    protected $signature = 'assistant:initialize-store-operations {--apply}';
    protected $description = 'Preview store operation baselines or create missing baselines with --apply';

    public function handle(StoreOperations $operations): int
    {
        if (!$operations->installed()) {
            $this->error(__('assistant.operations.migrate'));
            return self::FAILURE;
        }
        $apply = $this->option('apply');
        $count = (new Store)->getConnection()->transaction(function () use ($apply, $operations) {
            $stores = Store::query()->whereNotIn('id', History::query()->select('assistant_domain_store_id'));
            if (!$apply) return $stores->count();
            $locked = $stores->with(['ownerUser:id,name,username', 'ownerOperationDepartment:id,name'])
                ->orderBy('id')->lockForUpdate()->get(['id', 'shop_name', 'domain', 'project', 'team', 'region',
                    'owner_user_id', 'owner_operation_department_id']);
            $at = now()->utc()->startOfSecond();
            $count = 0;
            foreach ($locked as $store) {
                if ($operations->baseline($store, $at)) ++$count;
            }
            return $count;
        });
        $this->info(__('assistant.operations.'.($apply ? 'initialized' : 'preview_count'), ['count' => $count]));
        return self::SUCCESS;
    }
}
