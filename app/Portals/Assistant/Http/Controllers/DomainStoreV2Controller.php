<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DomainStoreV2Controller extends Controller
{
    public function __invoke(
        Request $request,
        PortalEntryController $entries,
        AssistantPortalAuthorizationService $authorization,
    ): View|Response {
        $context = $entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $authorization->assertAssistantPortal($context['portal']);
        abort_unless(AssistantPortalAuthorizationService::canPreviewDomainStores($context['user']), 403);

        return view('portals.assistant.domain-stores-v2.index', [
            ...$context,
            'stores' => $this->sampleStores(),
        ]);
    }

    /** 仅用于预览筛选与分页，不依赖店铺、部门或支付账号表。 */
    private function sampleStores(): array
    {
        $samples = __('assistant.domain_stores_v2.samples');
        $prefixes = ['XM', 'SZ', 'ZZ', 'XA', 'YG', 'JZ'];
        $brands = ['northbay', 'fernleaf', 'seablue', 'oaklane', 'lilac', 'pinehill'];
        $stores = [];
        $renewalDays = \App\Models\AssistantDomainStore::DOMAIN_RENEWAL_DAYS;
        $today = now('Asia/Shanghai')->toImmutable()->startOfDay();
        for ($i = 0; $i < 30; $i++) {
            $group = $i % count($prefixes);
            $prefix = $prefixes[$group];
            [$department, $team, $operator] = $samples['groups'][$group];
            $number = 101 + $i;
            $handle = $brands[$i % count($brands)].$number;
            $owner = ['assigned', 'reserve', 'assigned', 'brush', 'unset', 'assigned', 'left'][$i % 7];
            $status = match ($i % 9) {
                6 => 'stopped',
                8 => 'abandoned',
                default => 'in_use',
            };
            $pending = $status === 'in_use' && in_array($owner, ['reserve', 'brush', 'unset'], true)
                && $i % 2 === 1;
            $stores[] = [
                'created_at' => $today->subDays(2 * $i + 1)->toDateString(),
                'updated_at' => $today->subDays($i + 1)->setTime(9, $i)->toDateTimeString(),
                'domain_expires_at' => $today->addDays([0, $renewalDays, $renewalDays + 1, -1][$i] ?? ($i * 3))->toDateString(),
                'plan_expires_at' => $i % 5 === 4 ? '' : $today->addDays(2 * $i + 7)->toDateString(),
                'shop_login_url' => 'https://'.$handle.'.example.com/admin',
                'user_name' => $samples['groups'][($group + 1) % count($prefixes)][2],
                'shop_name' => $prefix.'-'.$number,
                'domain' => $handle.'.example.com',
                'email' => 'shop'.$number.'@example.com',
                'shop_status' => $status,
                'domain_check_status' => ['normal', 'normal', 'review', 'normal', 'not_checked', 'abnormal', 'failed', 'normal'][$i % 8],
                'department' => $department,
                'team' => $i === 18 ? '' : $team,
                'project' => $i === 18 ? '' : $samples['project'][$i % 5],
                'owner_assignment' => $owner,
                'order_alert' => $pending ? 'pending' : 'inactive',
                'site_builder' => $i === 18 ? '' : ['Shopify', 'Shopline', 'Shopyy', 'XShoppy'][$i % 4],
                'erp' => $i === 18 ? '' : $samples['erp'][$i % 3],
                'email_bound' => $i % 5 === 4 ? 'no' : 'yes',
                'email_purchased' => $i % 4 === 3 ? 'no' : 'yes',
                'last_operator' => $operator,
                'credit_card' => ['Visa 1026', 'Mastercard 3865', 'Visa 2189'][$i % 3],
                'wallet' => __('assistant.domain_stores_v2.samples.wallet', ['id' => ['A', 'B', 'C'][$i % 3]]),
                'paypal' => 'PP-'.(101 + $i % 5),
                'other_payment' => $samples['other_payment'][$i % 4],
                'payment_card' => __('assistant.domain_stores_v2.samples.card', ['id' => 8201 + $i % 7]),
                'remark' => $pending ? $samples['pending'] : $samples['notes'][$i % 3],
            ];
        }

        return $stores;
    }
}
