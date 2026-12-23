<?php

declare(strict_types=1);

use App\Models\LogisticsOrder;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Contracts\Console\Kernel;

const TRACKING_BATCH = <<<'ORDERS'
wenpilo-1060	DYJCN1025076535CN
wenpilo-1059	DYJCN1030205467CN
wenpilo-1056	DYJCN1025081203CN
wenpilo-1051	DYJCN1025087413CN
wenpilo-1047	DYJCN1030193406CN
wenpilo-1043	DYJCN1030159926CN
wenpilo-1042	DYJCN1026172771CN
unvash-1009	DYJCN1026173123CN
teronila-1243	DYJCN1025073886CN
teronila-1242	DYJCN1025059933CN
teronila-1240	DYJCN1025073990CN
teronila-1238	DYJCN1025050545CN
teronila-1236	DYJCN1025091495CN
teronila-1231	DYJCN1025095513CN
teronila-1230	DYJCN1029015998CN
teronila-1224	DYJCN1025061597CN
teronila-1222	DYJCN1025106563CN
teronila-1219	DYJCN1025060298CN
teronila-1218	DYJCN1025101712CN
teronila-1211	DYJCN1030200963CN
teronila-1207	DYJCN1025101295CN
teronila-1206	DYJCN1025045101CN
teronila-1198	DYJCN1025051887CN
teronila-1194	DYJCN1025073879CN
teronila-1193	DYJCN1025106249CN
teronila-1192	DYJCN1025054559CN
teronila-1190	DYJCN1030205037CN
teronila-1183	DYJCN1025091977CN
teronila-1172	DYJCN1025092227CN
teronila-1150	DYJCN1025072318CN
teronila-1142	DYJCN1025066230CN
sylruni-1452	DYJCN1025073259CN
smoveep-2367	DYJCN1025100511CN
smoveep-2361	DYJCN1026196398CN
smoveep-2340	DYJCN1025051662CN
smoveep-2336	DYJCN1025093985CN
smoveep-2317	DYJCN1027899292CN
smoveep-2314	DYJCN1025055708CN
smoveep-2307	DYJCN1029164670CN
smoveep-2306	DYJCN1030414309CN
smoveep-2177	DYJCN1025104636CN
smoveep-2156	DYJCN1025094096CN
smoveep-2126	DYJCN1026217843CN
smoveep-2125	DYJCN1025090294CN
smoveep-1957	DYJCN1025082415CN
smoveep-1740	DYJCN1025076352CN
smoveep-1726	DYJCN1025092223CN
smoveep-1606	DYJCN1025102009CN
smoveep-1400	DYJCN1025095158CN
smoveep-1349	DYJCN1025097254CN
smoveep-1339	DYJCN1025072944CN
smoveep-1336	DYJCN1025061830CN
smoveep-1240	DYJCN1030177558CN
silqira-2122	DYJCN1030407575CN
silqira-2121	DYJCN1026217987CN
silqira-2118	DYJCN1026201264CN
silqira-2113	DYJCN1026216042CN
silqira-2112	DYJCN1025073922CN
silqira-2110	DYJCN1026197636CN
silqira-2106	DYJCN1029718875CN
silqira-2105	DYJCN1026183553CN
silqira-2100	DYJCN1026210004CN
silqira-2099	DYJCN1030386949CN
silqira-2095	DYJCN1025078001CN
silqira-2090	DYJCN1026171253CN
silqira-2087	DYJCN1026187911CN
silqira-2082	DYJCN1029810823CN
silqira-2067	DYJCN1026179212CN
silqira-2057	DYJCN1029771976CN
silqira-2050	DYJCN1026163061CN
silqira-2048	DYJCN1030413108CN
silqira-2046	DYJCN1026183306CN
silqira-2045	DYJCN1026210172CN
silqira-2044	DYJCN1026205755CN
silqira-2041	DYJCN1026196858CN
silqira-2040	DYJCN1026190771CN
silqira-2038	DYJCN1026221569CN
silqira-2027	DYJCN1024981025CN
silqira-2022	DYJCN1026181440CN
silqira-2012	DYJCN1030362210CN
silqira-2006	DYJCN1026218162CN
silqira-2003	DYJCN1030403903CN
scarbical-1007	DYJCN1025057040CN
qoneli-1105	DYJCN1025105090CN
qoneli-1104	DYJCN1025064895CN
qoneli-1103	DYJCN1025082778CN
qoneli-1102	DYJCN1025105708CN
qoneli-1100	DYJCN1025081929CN
pimzora-1094	DYJCN1025053408CN
oakglint-1059	DYJCN1026167329CN
nolerima-1986	DYJCN1025044097CN
nolerima-1980	DYJCN1030196518CN
nolerima-1979	DYJCN1025083197CN
nolerima-1973	DYJCN1030201043CN
nolerima-1972	DYJCN1030164271CN
nolerima-1971	DYJCN1030214865CN
nolerima-1970	DYJCN1025053213CN
nolerima-1966	DYJCN1025068352CN
nolerima-1964	DYJCN1025050306CN
nolerima-1963	DYJCN1025083141CN
nolerima-1962	DYJCN1030195035CN
nolerima-1961	DYJCN1025075219CN
nolerima-1942	DYJCN1025079822CN
nolerima-1938	DYJCN1030159874CN
nolerima-1931	DYJCN1025070722CN
nolerima-1928	DYJCN1025076990CN
nolerima-1926	DYJCN1025063682CN
nolerima-1925	DYJCN1025104016CN
nolerima-1923	DYJCN1025100740CN
nolerima-1919	DYJCN1025070248CN
nolerima-1914	DYJCN1025068843CN
nolerima-1912	DYJCN1025081029CN
nolerima-1910	DYJCN1025048853CN
nolerima-1906	DYJCN1025099105CN
nolerima-1905	DYJCN1025042815CN
nolerima-1898	DYJCN1030182687CN
nolerima-1894	DYJCN1025062268CN
nolerima-1890	DYJCN1030217748CN
nolerima-1889	DYJCN1025055452CN
nolerima-1887	DYJCN1025071600CN
nolerima-1885	DYJCN1025066762CN
nolerima-1882	DYJCN1025083078CN
nolerima-1875	DYJCN1025051588CN
nolerima-1874	DYJCN1025053363CN
nolerima-1873	DYJCN1025063161CN
nolerima-1871	DYJCN1025090648CN
nilelia-1074	DYJCN1025094178CN
morvethi-1300	DYJCN1026160074CN
morvethi-1265	DYJCN1025026001CN
morvethi-1226	DYJCN1025037900CN
morvethi-1225	DYJCN1026182534CN
morvethi-1217	DYJCN1029766910CN
melupio-1034	DYJCN1029775378CN
lomupi-1271	DYJCN1025069681CN
krethu-1327	DYJCN1030364185CN
krethu-1322	DYJCN1026193367CN
komelie-1174	DYJCN1026173360CN
jorpina-1014	DYJCN1026219566CN
gempira-1011	DYJCN1025094501CN
gempira-1006	DYJCN1025052732CN
elmglint-1001	DYJCN1025044713CN
demiyne-1020	DYJCN1029158745CN
demiyne-1016	DYJCN1030154559CN
demiyne-1014	DYJCN1030186054CN
corzelyn-1167	DYJCN1026195687CN
briellev-2837	DYJCN1030167852CN
afzoria-2001	DYJCN1025089905CN
aerynix-7713	DYJCN1025060515CN
aerynix-7712	DYJCN1029032335CN
aerynix-7711	DYJCN1025045561CN
aerynix-7705	DYJCN1025078776CN
aerynix-7698	DYJCN1025088519CN
aerynix-7696	DYJCN1025084586CN
aerynix-7690	DYJCN1030396934CN
aerynix-7680	DYJCN1026160453CN
aerynix-7665	DYJCN1025103562CN
aerynix-7664	DYJCN1026168264CN
aerynix-7660	DYJCN1025048345CN
aerynix-7643	DYJCN1025106180CN
aerynix-7631	DYJCN1025107881CN
aerynix-7629	DYJCN1026209326CN
aerynix-7616	DYJCN1030368608CN
aerynix-7601	DYJCN1030389319CN
aerynix-7593	DYJCN1028986695CN
aerynix-7578	DYJCN1025057147CN
aerynix-7559	DYJCN1025091372CN
aerynix-7557	DYJCN1029124326CN
aerynix-7556	DYJCN1029711754CN
aerynix-7549	DYJCN1025047794CN
aerynix-7546	DYJCN1025107114CN
aerynix-7529	DYJCN1026163165CN
aerynix-7525	DYJCN1026214775CN
aerynix-7522	DYJCN1025098450CN
aerynix-7518	DYJCN1025069757CN
aerynix-7517	DYJCN1025083443CN
aerynix-7489	DYJCN1026163260CN
aerynix-7486	DYJCN1025078502CN
aerynix-7479	DYJCN1025106256CN
aerynix-7469	DYJCN1026172617CN
aerynix-7438	DYJCN1026177513CN
aerynix-7436	DYJCN1030388402CN
aerynix-7420	DYJCN1025051251CN
aerynix-7417	DYJCN1025093564CN
aerynix-7362	DYJCN1026193293CN
aerynix-7359	DYJCN1026193436CN
aerynix-7358	DYJCN1024988855CN
aerynix-7340	DYJCN1026186225CN
aerynix-7337	DYJCN1025082042CN
aerynix-7323	DYJCN1025022575CN
aerynix-7310	DYJCN1026194713CN
aerynix-7294	DYJCN1029776502CN
aerynix-7272	DYJCN1025045850CN
aerynix-7178	DYJCN1029744160CN
aerynix-7167	DYJCN1029779923CN
aerynix-7162	DYJCN1026171868CN
aerynix-7144	DYJCN1026180031CN
aerynix-7134	DYJCN1026202285CN
aerynix-7115	DYJCN1024994916CN
aerynix-7113	DYJCN1026169952CN
aerynix-7086	DYJCN1029725630CN
aerynix-7070	DYJCN1029702835CN
aerynix-7009	DYJCN1029713131CN
aerynix-6990	DYJCN1026211824CN
aerynix-6978	DYJCN1026165890CN
aerynix-6970	DYJCN1025030780CN
aerynix-6969	DYJCN1028961334CN
aerynix-6960	DYJCN1026161931CN
aerynix-6957	DYJCN1026206090CN
aerynix-6954	DYJCN1029726137CN
aerynix-6946	DYJCN1026204626CN
aerynix-6944	DYJCN1029745464CN
aerynix-6938	DYJCN1026183153CN
aerynix-6888	DYJCN1025048737CN
aerynix-6870	DYJCN1025035213CN
aerynix-6777	DYJCN1025008216CN
aerynix-6449	DYJCN1025079045CN
aerynix-6112	DYJCN1026206776CN
silqira-2015	DHHL56634386CN
smoveep-1118	DHHL56580176CN
aerynix-6697	DHHL56564473CN
silqira-2029	DHHL56624471CN
silqira-2004	DHHL56600079CN
silqira-2053	DHHL56621013CN
silqira-2061	DHHL56629555CN
silqira-2062	DHHL56594106CN
silqira-2059	DHHL56628420CN
nolerima-1957	DHHL56639177CN
silqira-2055	DHHL56588451CN
smoveep-1771	DHHL56630081CN
teronila-1225	DHHL56578929CN
smoveep-1664	DHHL56629760CN
smoveep-1703	DHHL56605262CN
teronila-1160	DHHL56600198CN
silqira-2007	DHHL56633798CN
silqira-2011	DHHL56621379CN
silqira-1996	DHHL56606663CN
teronila-1201	DHHL56604550CN
nolerima-1892	DHHL56599785CN
silqira-2028	DHHL56635163CN
smoveep-1571	DHHL56626112CN
smoveep-2215	DHHL56620981CN
silqira-1991	DHHL56585567CN
smoveep-1842	DHHL56597863CN
smoveep-1682	DHHL56630696CN
teronila-1147	DHHL56564923CN
elmveil-1006	DHHL56600098CN
silqira-2032	DHHL56617750CN
nolerima-1876	DHHL56570005CN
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
mutation FillMissingTracking($id: ID!, $tracking: FulfillmentTrackingInput!) {
    fulfillmentTrackingInfoUpdate(fulfillmentId: $id, trackingInfoInput: $tracking, notifyCustomer: false) {
        fulfillment { id trackingInfo(first: 50) { number } }
        userErrors { field message }
    }
}
GRAPHQL;

function batchMapping(): array
{
    $mapping = [];
    foreach (preg_split('/\R/', trim(TRACKING_BATCH)) as $line) {
        if (!preg_match('/\A([a-z0-9]+-[0-9]+)\h+([A-Z0-9-]+)\z/', trim($line), $match) || isset($mapping[$match[1]])) {
            throw new RuntimeException('批次清单有格式错误或重复订单号。');
        }
        $mapping[$match[1]] = $match[2];
    }
    if (count($mapping) !== 248 || count(array_unique($mapping)) !== 248) {
        throw new RuntimeException('批次清单应包含 248 组唯一的订单号和物流单号。');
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

function trackingDecision(array $response, array $target, string $number): array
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
    $existing = [];
    $hasTrackingMetadata = false;
    foreach ($active as $shipment) {
        if (!is_array($shipment['trackingInfo'] ?? null) || count($shipment['trackingInfo']) >= 50) {
            return ['状态' => 'Shopify 未返回完整运单信息'];
        }
        foreach ($shipment['trackingInfo'] as $info) {
            if (trim((string) ($info['number'] ?? '')) !== '') {
                $existing[] = trim((string) $info['number']);
            }
            if (!empty($info['company']) || !empty($info['url'])) {
                $hasTrackingMetadata = true;
            }
        }
    }
    $existing = array_values(array_unique($existing));
    if (in_array($number, $existing, true)) {
        return ['状态' => '已回传相同单号', 'Shopify已有单号' => $existing];
    }
    if ($existing !== []) {
        return ['状态' => '已有不同单号，需核对', 'Shopify已有单号' => $existing];
    }
    if ($hasTrackingMetadata) {
        return ['状态' => '已有承运商或查询链接，需核对'];
    }
    if ($active === []) {
        return ['状态' => '没有有效发货记录，需确认是否新建'];
    }
    $shipment = $active[0];
    if (count($active) !== 1 || ($order['displayFulfillmentStatus'] ?? null) !== 'FULFILLED'
        || ($shipment['status'] ?? null) !== 'SUCCESS' || ($shipment['requiresShipping'] ?? null) !== true
        || !preg_match('#\Agid://shopify/Fulfillment/[0-9]+\z#', (string) ($shipment['id'] ?? ''))) {
        return ['状态' => '发货记录未能唯一确认'];
    }
    $scopes = array_column($response['data']['currentAppInstallation']['accessScopes'] ?? [], 'handle');
    if (!array_intersect($scopes, [
        'write_merchant_managed_fulfillment_orders', 'write_assigned_fulfillment_orders', 'write_third_party_fulfillment_orders',
    ])) {
        return ['状态' => '店铺缺少回传运单权限'];
    }

    return ['状态' => '可补写', 'Shopify发货ID' => $shipment['id']];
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
    foreach (['通途订单号', '物流单号', 'ERP系统编号', '店铺', 'Shopify订单ID', 'Shopify发货ID'] as $field) {
        if (($planned[$field] ?? null) !== $current[$field]) {
            return ['状态' => '订单或发货记录已变更，需重新预览'];
        }
    }

    try {
        $response = $shopify->graphqlForStore($order->store, null, UPDATE_TRACKING, [
            'id' => $current['Shopify发货ID'],
            'tracking' => ['number' => $current['物流单号']],
        ]);
    } catch (Throwable $error) {
        return ['状态' => '提交结果待核实', '说明' => safeFailure($error)];
    }
    $result = $response['data']['fulfillmentTrackingInfoUpdate'] ?? [];
    if (!empty($result['userErrors'])) {
        return ['状态' => 'Shopify 拒绝补写', '说明' => implode(' / ', array_column($result['userErrors'], 'message'))];
    }
    $shipment = $result['fulfillment'] ?? [];
    if (($shipment['id'] ?? null) !== $current['Shopify发货ID']
        || !in_array($current['物流单号'], array_column($shipment['trackingInfo'] ?? [], 'number'), true)) {
        return ['状态' => '提交结果待核实'];
    }

    return ['状态' => '补写成功'];
}

function runTrackingBatch(array $arguments): int
{
    $mode = $arguments[1] ?? '--preview';
    $apply = $mode === '--apply';
    $options = array_slice($arguments, $apply ? 3 : 2);
    if ((!$apply && $mode !== '--preview') || ($apply && !isset($arguments[2]))
        || ($options !== [] && (count($options) !== 2 || $options[0] !== '--only'))) {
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
        if (($preview['模式'] ?? null) !== '预览' || ($preview['清单'] ?? null) !== $selected) {
            throw new RuntimeException('预览报告与本次指定的运单清单不符。');
        }
        foreach ($preview['明细'] ?? [] as $row) {
            if (($row['状态'] ?? null) === '可补写') {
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
        $row = ['通途订单号' => $number, '物流单号' => $tracking] + ($targets[$number] ?? []);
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
                $response = $shopify->graphqlForStore($order->store, null, READ_SHIPMENT, ['id' => $row['Shopify订单ID']]);
                $row += trackingDecision($response, $row, $tracking);
                if ($apply && $row['状态'] === '可补写') {
                    $row = array_replace($row, applyRow($shopify, $order, $row, $plan[$number]));
                }
            } catch (Throwable $error) {
                $row['状态'] = '读取 Shopify 失败';
                $row['说明'] = safeFailure($error);
            }
        }
        $rows[] = $row;
        $counts[$row['状态']] = ($counts[$row['状态']] ?? 0) + 1;
        fwrite(STDERR, $number."\t".$row['状态'].PHP_EOL);
    }

    echo json_encode([
        '模式' => $apply ? '提交' : '预览',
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
