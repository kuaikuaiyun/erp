<?php

declare(strict_types=1);

use App\Models\LogisticsOrder;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Contracts\Console\Kernel;

const TRACKING_BATCH = <<<'ORDERS'
corzelyn-1167 DYJCN1026195687CN DYJCN1025033599CN
silqira-2015 DHHL56634386CN WY300601702772
smoveep-1118 DHHL56580176CN WY300601478815
aerynix-6697 DHHL56564473CN WY300601423339
silqira-2029 DHHL56624471CN WY300601690838
silqira-2004 DHHL56600079CN WY300601701812
silqira-2053 DHHL56621013CN WY300601504470
silqira-2061 DHHL56629555CN WY300601508368
silqira-2062 DHHL56594106CN WY300601503340
silqira-2059 DHHL56628420CN WY300601501811
nolerima-1957 DHHL56639177CN WY300601421353
silqira-2055 DHHL56588451CN WY300601690925
smoveep-1771 DHHL56630081CN WY300601430763
teronila-1225 DHHL56578929CN WY300601425798
smoveep-1664 DHHL56629760CN WY300601419979
smoveep-1703 DHHL56605262CN WY300601423670
teronila-1160 DHHL56600198CN WY300601429560
silqira-2007 DHHL56633798CN WY300601511277
silqira-2011 DHHL56621379CN WY300601691981
silqira-1996 DHHL56606663CN WY300601508482
teronila-1201 DHHL56604550CN WY300601420745
nolerima-1892 DHHL56599785CN WY300601435655
silqira-2028 DHHL56635163CN WY300601692098
smoveep-1571 DHHL56626112CN WY300601473369
smoveep-2215 DHHL56620981CN WY300601429755
silqira-1991 DHHL56585567CN WY300601701690
smoveep-1842 DHHL56597863CN WY300601422721
smoveep-1682 DHHL56630696CN WY300601428161
teronila-1147 DHHL56564923CN WY300601427134
elmveil-1006 DHHL56600098CN WY300601512935
silqira-2032 DHHL56617750CN WY300601706563
nolerima-1876 DHHL56570005CN WY300601421337
ORDERS;

const READ_SHIPMENT = <<<'GRAPHQL'
query ReadBatchTracking($id: ID!) {
    shop { myshopifyDomain }
    currentAppInstallation { accessScopes { handle } }
    order(id: $id) {
        id
        cancelledAt
        displayFulfillmentStatus
        fulfillments(first: 50) {
            id
            status
            requiresShipping
            trackingInfo(first: 50) { company number url }
        }
    }
}
GRAPHQL;

const UPDATE_TRACKING = <<<'GRAPHQL'
mutation ReplaceBatchTracking($id: ID!, $tracking: FulfillmentTrackingInput!) {
    fulfillmentTrackingInfoUpdate(fulfillmentId: $id, trackingInfoInput: $tracking, notifyCustomer: false) {
        fulfillment { id trackingInfo(first: 2) { company number url } }
        userErrors { field message }
    }
}
GRAPHQL;

function batchMapping(): array
{
    $mapping = [];
    foreach (preg_split('/\R/', trim(TRACKING_BATCH)) as $line) {
        if (!preg_match('/\A([a-z0-9]+-[0-9]+)\h+([A-Z0-9-]+)\h+([A-Z0-9-]+)\z/', trim($line), $match)
            || isset($mapping[$match[1]]) || $match[2] === $match[3]) {
            throw new RuntimeException('批次清单有格式错误或重复订单号。');
        }
        $mapping[$match[1]] = ['新单号' => $match[2], '预期旧单号' => $match[3]];
    }
    if (count($mapping) !== 32 || count(array_unique(array_column($mapping, '新单号'))) !== 32) {
        throw new RuntimeException('批次清单应包含 32 组唯一的订单号和新单号。');
    }

    return $mapping;
}

function orderTarget(LogisticsOrder $order): ?array
{
    $sourceDomain = strtolower(trim((string) $order->source_shop_domain));
    $login = trim((string) $order->store?->shop_login_url);
    $loginDomain = strtolower((string) parse_url(preg_match('#^https?://#i', $login) ? $login : 'https://'.$login, PHP_URL_HOST));
    $orderId = preg_replace('#^gid://shopify/Order/#', '', trim((string) $order->shopify_order_id));
    if (!$order->store || $loginDomain !== $sourceDomain
        || !preg_match('/\A[a-z0-9][a-z0-9-]*\.myshopify\.com\z/', $sourceDomain) || !ctype_digit($orderId)) {
        return null;
    }

    return [
        'ERP系统编号' => $order->getKey(),
        '店铺' => $sourceDomain,
        'Shopify订单ID' => 'gid://shopify/Order/'.$orderId,
    ];
}

function trackingDecision(array $response, array $target): array
{
    $order = $response['data']['order'] ?? null;
    if (($response['data']['shop']['myshopifyDomain'] ?? null) !== $target['店铺']
        || ($order['id'] ?? null) !== $target['Shopify订单ID'] || !is_array($order['fulfillments'] ?? null)) {
        return ['状态' => 'Shopify 未返回可核验的订单'];
    }
    if (!empty($order['cancelledAt'])) {
        return ['状态' => 'Shopify 订单已取消'];
    }
    $fulfillments = $order['fulfillments'];
    if (count($fulfillments) >= 50) {
        return ['状态' => '发货记录过多，需核对'];
    }
    $active = array_values(array_filter($fulfillments, static fn (array $row): bool =>
        !in_array($row['status'], ['CANCELLED', 'ERROR', 'FAILURE'], true)));
    if ($active === []) {
        return ['状态' => '没有有效发货记录'];
    }
    // Shopify may record a tip as a separate, non-shipping fulfillment.
    $shipping = array_values(array_filter($active, static fn (array $row): bool =>
        ($row['requiresShipping'] ?? null) !== false));
    if ($shipping === []) {
        return ['状态' => '没有需要物流的有效发货记录'];
    }
    $shipment = $shipping[0];
    $reasons = [];
    if (count($shipping) !== 1) {
        $reasons[] = '有 '.count($shipping).' 条需要物流或尚未确认是否需要物流的发货记录';
    }
    if (($order['displayFulfillmentStatus'] ?? null) !== 'FULFILLED') {
        $reasons[] = '订单发货状态为 '.($order['displayFulfillmentStatus'] ?? '未返回');
    }
    if (count($shipping) === 1) {
        if (($shipment['status'] ?? null) !== 'SUCCESS') {
            $reasons[] = '发货记录状态为 '.($shipment['status'] ?? '未返回');
        }
        if (($shipment['requiresShipping'] ?? null) !== true) {
            $reasons[] = '发货记录未标明需要物流';
        }
        if (!preg_match('#\Agid://shopify/Fulfillment/[0-9]+\z#', (string) ($shipment['id'] ?? ''))) {
            $reasons[] = '发货记录 ID 缺失或无效';
        }
    }
    if ($reasons !== []) {
        return [
            '状态' => '发货记录未能唯一确认',
            '说明' => implode('；', $reasons),
            '有效发货记录' => array_map(static fn (array $row): array => [
                'Shopify发货ID' => $row['id'] ?? null,
                '发货记录状态' => $row['status'] ?? null,
                '需要物流' => $row['requiresShipping'] ?? null,
                '单号' => array_column($row['trackingInfo'] ?? [], 'number'),
            ], $active),
        ];
    }

    $tracking = $shipment['trackingInfo'] ?? null;
    if (!is_array($tracking) || !array_is_list($tracking)) {
        return ['状态' => 'Shopify 未返回完整运单信息'];
    }
    if (count($tracking) > 1) {
        return ['状态' => '发货记录有多个运单，需核对', 'Shopify当前单号' => array_column($tracking, 'number')];
    }
    $current = trim((string) ($tracking[0]['number'] ?? ''));
    $details = [
        'Shopify当前单号' => $current,
        'Shopify发货ID' => $shipment['id'],
        '无需物流的发货记录数' => count($active) - count($shipping),
    ];
    if ($current === '') {
        return ['状态' => 'Shopify 当前运单号为空'] + $details;
    }
    if (strcasecmp($current, $target['新单号']) === 0) {
        return ['状态' => 'Shopify 已是新单号'] + $details;
    }
    if (strcasecmp($current, $target['预期旧单号']) !== 0) {
        return ['状态' => 'Shopify 当前单号与预期旧号不同'] + $details;
    }
    $scopes = array_column($response['data']['currentAppInstallation']['accessScopes'] ?? [], 'handle');
    if (!array_intersect($scopes, [
        'write_merchant_managed_fulfillment_orders', 'write_assigned_fulfillment_orders', 'write_third_party_fulfillment_orders',
    ])) {
        $fulfillmentScopes = array_values(array_filter($scopes, static fn (string $scope): bool => str_contains($scope, 'fulfillment')));

        return [
            '状态' => '店铺缺少回传运单权限',
            '说明' => '当前物流权限 '.($fulfillmentScopes === [] ? '无' : implode(', ', $fulfillmentScopes)),
            '已授权物流权限' => $fulfillmentScopes,
        ] + $details;
    }

    return ['状态' => '可替换'] + $details;
}

function safeFailure(Throwable $error): string
{
    $message = $error->getMessage();
    if (preg_match('/\AShopify API HTTP ([0-9]{3})/', $message, $match)) {
        return 'Shopify API HTTP '.$match[1];
    }
    foreach (['ACCESS_DENIED', 'THROTTLED'] as $reason) {
        if (str_contains($message, $reason)) {
            return $reason;
        }
    }

    return '请检查店铺授权及服务端日志';
}

function applyRow(ShopifyOrderSyncService $shopify, LogisticsOrder $order, array $current, array $planned): array
{
    foreach (['通途订单号', '新单号', '预期旧单号', 'ERP系统编号', '店铺', 'Shopify订单ID', 'Shopify发货ID', 'Shopify当前单号'] as $field) {
        if (($planned[$field] ?? null) !== $current[$field]) {
            return ['状态' => '订单或发货记录已变更，需重新预览'];
        }
    }

    try {
        $response = $shopify->graphqlForStore($order->store, null, UPDATE_TRACKING, [
            'id' => $current['Shopify发货ID'],
            'tracking' => ['number' => $current['新单号']],
        ]);
    } catch (Throwable $error) {
        return ['状态' => '提交结果待核实', '说明' => safeFailure($error)];
    }
    $result = $response['data']['fulfillmentTrackingInfoUpdate'] ?? [];
    if (!empty($result['userErrors'])) {
        return ['状态' => 'Shopify 拒绝替换', '说明' => implode(' / ', array_column($result['userErrors'], 'message'))];
    }
    $shipment = $result['fulfillment'] ?? [];
    $tracking = $shipment['trackingInfo'] ?? null;
    if (($shipment['id'] ?? null) !== $current['Shopify发货ID'] || !is_array($tracking) || count($tracking) !== 1
        || ($tracking[0]['number'] ?? null) !== $current['新单号']) {
        return ['状态' => '提交结果待核实'];
    }

    return [
        '状态' => '替换成功',
        'Shopify替换后单号' => $tracking[0]['number'],
        'Shopify替换后承运商' => $tracking[0]['company'] ?? null,
        'Shopify替换后查询链接' => $tracking[0]['url'] ?? null,
    ];
}

function runTrackingBatch(array $arguments): int
{
    $mode = $arguments[1] ?? '--preview';
    $apply = $mode === '--apply';
    $options = array_slice($arguments, $apply ? 3 : 2);
    $refreshToken = end($options) === '--refresh-token';
    if ($refreshToken) {
        array_pop($options);
    }
    if ((!$apply && $mode !== '--preview') || ($apply && !isset($arguments[2]))
        || ($options !== [] && (count($options) !== 2 || $options[0] !== '--only'))
        || ($refreshToken && ($apply || $options === []))) {
        throw new RuntimeException('用法为 --preview 或 --apply 预览JSON路径，末尾可加 --only 通途订单号。');
    }
    $mapping = batchMapping();
    $only = $options[1] ?? null;
    if ($only !== null && !isset($mapping[$only])) {
        throw new RuntimeException('指定的通途订单号不在本批清单中。');
    }
    $selected = $only === null ? $mapping : [$only => $mapping[$only]];
    $plan = [];
    if ($apply) {
        $file = $arguments[2];
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('找不到预览报告。');
        }
        $preview = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (($preview['模式'] ?? null) !== '替换预览' || ($preview['清单'] ?? null) !== $selected) {
            throw new RuntimeException('预览报告与本次指定的运单清单不符。');
        }
        foreach ($preview['明细'] ?? [] as $row) {
            if (($row['状态'] ?? null) === '可替换') {
                $plan[$row['通途订单号']] = $row;
            }
        }
    }

    $root = getcwd();
    if (!$root || !is_file($root.'/artisan') || !is_file($root.'/vendor/autoload.php')) {
        throw new RuntimeException('请从 ERP 项目根目录执行。');
    }
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $shopify = $app->make(ShopifyOrderSyncService::class);

    $orders = LogisticsOrder::query()->with('store')->whereIn('tongtu_order_number', array_keys($mapping))->get()
        ->groupBy(static fn (LogisticsOrder $order): string => strtolower(trim((string) $order->tongtu_order_number)));
    $targets = [];
    $targetCounts = [];
    foreach ($orders as $number => $candidates) {
        if ($candidates->count() === 1 && ($target = orderTarget($candidates->first()))) {
            $targets[$number] = $target;
            $key = $target['店铺'].'/'.$target['Shopify订单ID'];
            $targetCounts[$key] = ($targetCounts[$key] ?? 0) + 1;
        }
    }

    $rows = $counts = [];
    foreach ($selected as $number => $tracking) {
        if ($apply && !isset($plan[$number])) {
            continue;
        }
        $row = ['通途订单号' => $number] + $tracking + ($targets[$number] ?? []);
        $candidates = $orders->get($number, collect());
        if ($candidates->isEmpty()) {
            $row['状态'] = 'ERP 未找到订单';
        } elseif ($candidates->count() !== 1) {
            $row['状态'] = 'ERP 同号多笔';
        } elseif (!isset($targets[$number])) {
            $row['状态'] = '原 Shopify 店铺或订单编号未核实';
        } elseif ($targetCounts[$row['店铺'].'/'.$row['Shopify订单ID']] !== 1) {
            $row['状态'] = '清单多条记录指向同一 Shopify 订单';
        } else {
            $order = $candidates->first();
            try {
                $response = $shopify->graphqlForStore(
                    $order->store, null, READ_SHIPMENT, ['id' => $row['Shopify订单ID']], forceTokenRefresh: $refreshToken,
                );
                $row += trackingDecision($response, $row);
                if ($apply && $row['状态'] === '可替换') {
                    $row = array_replace($row, applyRow($shopify, $order, $row, $plan[$number]));
                }
            } catch (Throwable $error) {
                $row['状态'] = '读取 Shopify 失败';
                $row['说明'] = safeFailure($error);
            }
        }
        $rows[] = $row;
        $counts[$row['状态']] = ($counts[$row['状态']] ?? 0) + 1;
        fwrite(STDERR, implode("\t", array_filter([$number, $row['店铺'] ?? null, $row['状态'], $row['说明'] ?? null])).PHP_EOL);
    }

    echo json_encode([
        '模式' => $apply ? '替换提交' : '替换预览',
        '清单' => $selected,
        '统计' => $counts,
        '明细' => $rows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;

    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(runTrackingBatch($argv));
    } catch (Throwable $error) {
        // Do not include transport bodies, credentials, or stack traces in the output.
        $message = $error instanceof RuntimeException && $error::class === RuntimeException::class
            ? $error->getMessage() : safeFailure($error);
        fwrite(STDERR, $message.PHP_EOL);
        exit(1);
    }
}
