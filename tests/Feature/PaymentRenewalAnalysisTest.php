<?php

namespace Tests\Feature;

use App\Portals\Payment\PaymentRenewalAnalysisService;
use App\Portals\Payment\PaymentRenewalAnalysisExportService;
use App\Portals\Payment\Http\Controllers\PaymentPortalController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PaymentRenewalAnalysisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null, 'cache.default' => 'array']);
        app('db')->purge('sqlite');
        app()->setLocale('zh-CN');
        Schema::create('logistics_paypal_accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('account_name');
            $table->string('merchant_id');
            $table->string('account_email');
            $table->boolean('is_enabled');
        });
        DB::table('logistics_paypal_accounts')->insert([
            ['id'=>1, 'account_name'=>'Same name', 'merchant_id'=>'M-A', 'account_email'=>'a@example.com', 'is_enabled'=>true],
            ['id'=>2, 'account_name'=>'Same name', 'merchant_id'=>'M-B', 'account_email'=>'b@example.com', 'is_enabled'=>false],
        ]);
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['paid_at', 'order_created_at', 'subscription_origin_order_id', 'subscription_type', 'is_add_on', 'operator_name', 'store_name', 'transaction_id', 'shopify_order_id', 'shopify_order_number', 'payment_gateway_order_id', 'bill_number', 'payment_gateway', 'payment_method', 'payment_type', 'paypal_association_source', 'tongtu_order_number', 'buyer_email', 'collection_account', 'collection_account_email', 'logistics_status'] as $field) $table->string($field)->nullable();
            $table->decimal('paid_amount_usd', 16, 4)->default(0);
            $table->text('shopify_payload')->nullable();
            $table->unsignedInteger('paypal_account_id')->nullable();
        });
        Schema::create('logistics_paypal_transactions', function (Blueprint $table): void {
            $table->increments('id'); $table->unsignedInteger('logistics_order_id')->nullable();
            $table->string('event_code')->nullable(); $table->string('status')->nullable(); $table->string('payment_transaction_id')->nullable();
        });
        Schema::create('logistics_order_payment_references', function (Blueprint $table): void {
            $table->increments('id'); $table->unsignedInteger('logistics_order_id'); $table->string('reference_type'); $table->string('gateway_order_id')->nullable(); $table->string('reference_number')->nullable();
        });
        foreach (['logistics_paypal_refunds', 'logistics_paypal_disputes', 'logistics_credit_card_refunds'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->increments('id'); $table->unsignedInteger('logistics_order_id');
                foreach (['manual_reason', 'refund_reason', 'event_code', 'status', 'refunded_at', 'reason', 'dispute_created_at', 'occurred_at'] as $field) $table->string($field)->nullable();
                foreach (['refund_amount_usd', 'dispute_amount_usd', 'original_amount'] as $field) $table->decimal($field, 16, 4)->nullable();
            });
        }
        $this->order(1, '2026-10-02 12:00:00', '订阅首次购买', 'paypal');
        $this->order(2, '2026-10-02 12:00:00', '订阅首次购买', 'credit_card');
        $this->order(3, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '1');
        $this->order(4, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '2');
        $this->order(5, '2026-11-01 12:00:00', '订阅首次购买', 'paypal');
        $this->order(6, '2026-11-01 12:00:00', '无订阅', 'credit_card');
        DB::table('logistics_credit_card_refunds')->insert(['logistics_order_id' => 6, 'refund_amount_usd' => 5, 'refund_reason' => '质量问题']);
        DB::table('logistics_paypal_refunds')->insert(['logistics_order_id' => 5, 'refund_amount_usd' => 10, 'manual_reason' => '测试退款', 'status' => 'COMPLETED']);
        $this->order(7, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'Other');
        $this->order(8, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'Test', ['is_add_on' => '已加购']);
        $this->order(9, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'Test', ['operator_name' => '刷单']);
        $this->order(11, '2026-11-02 12:00:00', '订阅复购', 'paypal', '1');
        $this->order(10, '2026-11-01 12:00:00', '无订阅', 'credit_card', '999');
    }

    private function order(int $id, string $time, string $type, string $channel, string $origin = '', string $store = 'Test', array $extra = []): void
    {
        DB::table('logistics_orders')->insert(array_merge([
            'id' => $id, 'paid_at' => $time, 'subscription_type' => $type, 'payment_gateway' => $channel,
            'paid_amount_usd' => 20, 'subscription_origin_order_id' => $origin, 'store_name' => $store,
            'payment_type' => $channel, 'payment_method' => $channel === 'paypal' ? 'pp' : 'cc',
            'tongtu_order_number' => 'T-'.$id, 'transaction_id' => 'TX-'.$id,
            'paypal_account_id' => $channel === 'paypal' ? 1 : null,
            'paypal_association_source' => $channel === 'paypal' ? 'actual_transaction' : null,
        ], $extra));
        if ($channel === 'paypal') DB::table('logistics_paypal_transactions')->insert(['logistics_order_id' => $id, 'event_code'=>'T0006', 'status'=>'S']);
    }

    private function filters(array $overrides = []): array
    {
        return array_merge([
            'initial_date_from' => '2026-11-01', 'initial_date_to' => '2026-11-01', 'initial_timezone' => '+08:00', 'initial_store' => 'Test',
            'renewal_date_from' => '2026-11-01', 'renewal_date_to' => '2026-11-01', 'renewal_timezone' => '+08:00', 'renewal_store' => 'Test',
            'stage' => '', 'stage_page' => 1, 'risk_date_mode' => 'payment', 'channel' => 'paypal',
        ], $overrides);
    }

    public function test_initial_method_and_merchant_filters_match_real_associations_in_stats_details_and_exports(): void
    {
        $this->order(101, '2026-11-01 13:00:00', '无订阅', 'paypal', '', 'Test', [
            'payment_method'=>'AP', 'paypal_account_id'=>2, 'collection_account'=>'Same name',
        ]);
        $this->order(102, '2026-11-01 13:01:00', '无订阅', 'paypal', '', 'Test', [
            'paypal_association_source'=>null, 'collection_account_email'=>'a@example.com',
        ]);
        $this->order(103, '2026-11-01 13:02:00', '订阅复购1次', 'paypal', '1', 'Test', [
            'payment_method'=>'gp', 'paypal_account_id'=>2,
        ]);
        $service = app(PaymentRenewalAnalysisService::class);
        $options = $service->merchantOptions();
        self::assertSame(['paypal:ap','gp'], $options[2]['methods']);
        self::assertFalse($options[2]['enabled']);
        $filters = $this->filters(['initial_methods'=>['pp','ap'], 'initial_merchants'=>['1','2']]);
        $result = $service->dashboard($filters);
        self::assertSame($service->dashboard($this->filters())['stages'], $result['stages']);
        self::assertEquals(50, $result['summary']['subscription_rate']['total']['rate']);
        self::assertSame(2, $result['initial_refunds']['total']['orders']);
        self::assertEquals(10, $result['initial_refunds']['total']['refund_amount']);
        self::assertSame(0, $result['initial_order_values']['renewal']['orders']);
        self::assertSame(1, $result['initial_delivery_by_type']['total']['subscription']['undelivered']['orders']);
        self::assertSame(['total','method_pp','method_paypal:ap'], array_keys($service::visibleGroups($filters, 'initial')));
        $details = $service->initialOrderDetails($filters, $this->detailFilters());
        self::assertSame([101,5], array_column($details['rows'], 'erp_order_id'));
        self::assertSame([101,5], $service->exportData($filters)['initial_rows']->pluck('erp_order_id')->all());
        $export = $service->initialOrderExport($filters, $this->detailFilters());
        self::assertSame([101,5], $export['rows']->pluck('erp_order_id')->all());
        self::assertSame(2, $export['totals']()['summary']['orders']);
        foreach (['1'=>[5], '2'=>[101], 'unmatched'=>[102]] as $id=>$expected) {
            $data = $service->initialOrderDetails([...$filters, 'initial_merchants'=>[(string)$id]], $this->detailFilters());
            self::assertSame($expected, array_column($data['rows'], 'erp_order_id'));
        }
    }

    public function test_ap_filters_split_shopify_types_without_double_counting_or_leaking_into_merchants(): void
    {
        // A stale account link on Apple Pay must never turn it into a PayPal order.
        foreach ([
            610=>['paypal', 1], 611=>['paypal', null], 612=>['apple_pay', 2],
            613=>['apple_pay', null], 614=>[null, null], 615=>['credit_card', 2],
        ] as $id=>[$type, $account]) {
            $this->order($id, '2026-11-01 12:00:00', $id === 610 ? '订阅首次购买' : '无订阅', 'credit_card', '', 'AP', [
                'payment_method'=>' Ap ', 'payment_type'=>$type, 'paypal_account_id'=>$account,
                'paypal_association_source'=>$account ? 'actual_transaction' : null,
                'paid_amount_usd'=>$id === 612 ? 40 : 20, 'logistics_status'=>'已签收',
            ]);
        }
        $this->order(616, '2026-11-01 12:00:00', '无订阅', 'paypal', '', 'AP', ['payment_method'=>'ap-extra']);
        DB::table('logistics_credit_card_refunds')->insert(['logistics_order_id'=>612,'refund_amount_usd'=>8]);
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['initial_store'=>'AP','initial_methods'=>['ap','apple_pay:ap','paypal:ap']]);
        $result = $service->dashboard($filters, 'initial');
        $allAp = $service->dashboard([...$filters,'initial_methods'=>['ap']], 'initial');
        self::assertSame($allAp['initial_refunds_by_type'], $result['initial_refunds_by_type']);
        self::assertSame($allAp['summary'], $result['summary']);
        self::assertSame(['total','method_paypal:ap','method_apple_pay:ap'], array_keys($service::visibleGroups($filters, 'initial')));
        self::assertSame(['AP（全部支付类型）'], array_values($service->paymentScopeLabels($filters, 'initial')));
        $rates = $result['summary']['subscription_rate'];
        self::assertSame(6, $rates['total']['total_orders']);
        self::assertSame(2, $rates['unknown']['total_orders']);
        self::assertSame(2, $rates['paypal']['total_orders']);
        self::assertEquals(50, $rates['method_paypal:ap']['rate']);
        self::assertSame(2, $rates['apple_pay']['total_orders']);
        self::assertEquals(8, $result['initial_delivery_by_type']['method_apple_pay:ap']['all']['delivered']['refund_amount']);
        self::assertEquals(0, $result['initial_refunds']['method_paypal:ap']['refund_amount']);
        self::assertSame([], $service->merchantOptions()[2]['methods']);
        $apple = [...$filters, 'initial_methods'=>['apple_pay:ap']];
        self::assertEquals(30, $service->dashboard($apple, 'initial')['initial_order_values']['non_subscription']['average']);
        self::assertSame(4, $service->dashboard([...$filters,'initial_methods'=>['paypal:ap','apple_pay:ap']], 'initial')['initial_refunds']['total']['orders']);
        foreach (['1'=>[610], '2'=>[], 'unmatched'=>[611]] as $account=>$ids) {
            $scope = [...$filters, 'initial_merchants'=>[(string)$account]];
            self::assertSame($ids, $service->exportData($scope)['initial_rows']->pluck('erp_order_id')->all());
            self::assertSame(['total','method_paypal:ap'], array_keys($service::visibleGroups($scope, 'initial')));
        }
        foreach (['ap'=>6, 'paypal:ap'=>2, 'apple_pay:ap'=>2, 'ap_other'=>2] as $method=>$count) {
            $detail = $this->detailFilters(['detail_group'=>'method_ap','detail_method'=>$method]);
            self::assertSame($count, $service->initialOrderDetails($filters, $detail)['summary']['orders']);
            self::assertSame($count, $service->initialOrderExport($filters, $detail)['rows']->count());
        }
    }

    public function test_ap_rates_use_each_stages_payment_type_and_keep_unrenewed_paypal_roots(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-20 12:00:00 UTC'));
        foreach ([701=>'paypal',702=>'paypal',703=>'apple_pay',704=>null] as $id=>$type) {
            $extra = ['payment_method'=>'AP','payment_type'=>$type];
            $this->order($id, '2026-10-02 12:00:00', '订阅首次购买', 'paypal', '', 'AP', $extra);
            if ($id !== 702) {
                $this->order($id+10, '2026-11-01 12:00:00', '订阅复购1次', 'paypal', (string)$id, 'AP', $extra);
            }
        }
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['renewal_store'=>'AP','renewal_methods'=>['ap','paypal:ap']]);
        foreach ([$filters, [...$filters,'renewal_mode'=>'linked','renewal_date_from'=>'2026-10-02','renewal_date_to'=>'2026-10-02']] as $scope) {
            $data = $service->dashboard($scope, 'renewal');
            $stage = $data['stages'][0];
            self::assertSame(4, $stage['previous_orders']);
            self::assertSame(3, $stage['orders']);
            self::assertEquals(75, $stage['rate']);
            self::assertEquals(50, $stage['by_channel']['method_paypal:ap']['rate']);
            self::assertEquals(100, $stage['by_channel']['method_apple_pay:ap']['rate']);
            foreach (['paypal','apple_pay','unknown'] as $channel) {
                self::assertSame(1, $data['risk_by_channel'][$channel]['orders']);
            }
            $paypal = [...$scope, 'renewal_merchants'=>['1']];
            $selected = $service->dashboard($paypal, 'renewal')['stages'][0];
            self::assertSame(2, $selected['previous_orders']);
            self::assertEquals(50, $selected['rate']);
            self::assertSame([711], $service->exportData($paypal)['rows']->pluck('erp_order_id')->all());
            self::assertSame([713], $service->exportData([...$scope,'renewal_methods'=>['apple_pay:ap']])['rows']->pluck('erp_order_id')->all());
        }
    }

    public function test_linked_filters_keep_unrenewed_roots_and_follow_the_selected_merchant_across_later_payments(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 12:00:00 UTC'));
        foreach ([301=>1,302=>1,303=>2] as $id=>$account) {
            $this->order($id, '2026-10-02 12:00:00', '订阅首次购买', 'paypal', '', 'Cohort', ['paypal_account_id'=>$account]);
        }
        $this->order(304, '2026-11-01 12:00:00', '订阅复购1次', 'paypal', '301', 'Cohort', ['paypal_account_id'=>null,'paypal_association_source'=>null]);
        $this->order(305, '2026-11-01 12:00:00', '订阅复购1次', 'paypal', '303', 'Cohort');
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['renewal_mode'=>'linked','renewal_store'=>'Cohort','renewal_methods'=>['pp'],
            'renewal_merchants'=>['1'],'renewal_date_from'=>'2026-10-02','renewal_date_to'=>'2026-10-02']);
        $data = $service->dashboard($filters);
        self::assertSame(2, $data['stages'][0]['previous_orders']);
        self::assertSame(1, $data['stages'][0]['rate_orders']);
        self::assertEquals(50, $data['stages'][0]['rate']);
        self::assertSame([304], $service->exportData($filters)['rows']->pluck('erp_order_id')->all());
        $normal = [...$filters,'renewal_mode'=>'normal','renewal_date_from'=>'2026-11-01','renewal_date_to'=>'2026-11-01'];
        self::assertSame([305], $service->exportData($normal)['rows']->pluck('erp_order_id')->all());
        self::assertSame($data['initial_refunds'], $service->dashboard($normal)['initial_refunds']);
    }

    public function test_normal_mode_keeps_stage_numbers_when_earlier_payments_are_filtered_out(): void
    {
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['renewal_date_from'=>'2026-11-02','renewal_date_to'=>'2026-11-02',
            'renewal_methods'=>['pp','gp'],'renewal_merchants'=>['1'],'initial_methods'=>['cc']]);
        $data = $service->dashboard($filters);
        self::assertSame('renewal_2', $data['stages'][0]['key']);
        self::assertSame(1, $data['stages'][0]['orders']);
        self::assertSame(0, $data['stages'][0]['previous_orders']);
        self::assertSame([11], $service->exportData($filters)['rows']->pluck('erp_order_id')->all());
        self::assertSame(2, $data['initial_refunds']['total']['orders']);
    }

    public function test_payment_methods_override_gateway_and_account_and_reconcile_all_groups(): void
    {
        foreach (['ap', 'gp', 'pp', 'cc', '', 'other'] as $index => $method) {
            // Deliberately conflicting gateway and PayPal account for cc; method must win.
            $this->order(100+$index, '2026-10-02 12:00:00', '订阅首次购买', 'paypal', '', 'Methods', ['payment_method'=>$method]);
            $this->order(110+$index, '2026-11-01 12:00:00', '订阅复购', 'paypal', (string)(100+$index), 'Methods', ['payment_method'=>$method]);
            $this->order(120+$index, '2026-11-01 12:00:00', $index % 2 ? '无订阅' : '订阅首次购买', 'paypal', '', 'Methods', ['payment_method'=>$method]);
        }
        $this->order(140, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '100', 'Methods', ['payment_method'=>' GP ']);
        DB::table('logistics_credit_card_refunds')->insert(['logistics_order_id'=>113,'refund_amount_usd'=>4,'refund_reason'=>'质量问题']);
        DB::table('logistics_paypal_refunds')->insert(['logistics_order_id'=>110,'refund_amount_usd'=>3]);
        $data = app(PaymentRenewalAnalysisService::class)->dashboard($this->filters(['initial_store'=>'Methods','renewal_store'=>'Methods']));
        $stage = $data['stages'][0];
        self::assertSame(6, $stage['orders']);
        self::assertSame(3, $stage['by_channel']['paypal']['orders']);
        self::assertSame(1, $stage['by_channel']['credit_card']['orders']);
        self::assertSame(2, $stage['by_channel']['unknown']['orders']);
        foreach (['paypal:ap','gp','pp','cc'] as $method) {
            self::assertSame(1, $stage['by_channel']['method_'.$method]['previous_orders']);
            self::assertSame(1, $stage['by_channel']['method_'.$method]['orders']);
            self::assertEquals(100, $stage['by_channel']['method_'.$method]['rate']);
        }
        self::assertEquals(4, $stage['by_channel']['method_cc']['refund_amount']);
        self::assertEquals(3, $stage['by_channel']['method_paypal:ap']['refund_amount']);
        $second = $data['stages'][1]['by_channel']['method_gp'];
        self::assertSame(1, $second['orders']);
        self::assertSame(0, $second['previous_orders']);
        self::assertNull($second['rate']);
        $refunds = $data['initial_refunds_by_type'];
        foreach (['orders','revenue','refund_order_count','refund_amount'] as $metric) {
            self::assertEquals($refunds['total']['all'][$metric],
                $refunds['paypal']['all'][$metric]+$refunds['apple_pay']['all'][$metric]+$refunds['credit_card']['all'][$metric]+$refunds['unknown']['all'][$metric]);
            self::assertEquals($refunds['paypal']['all'][$metric],
                $refunds['method_paypal:ap']['all'][$metric]+$refunds['method_gp']['all'][$metric]+$refunds['method_pp']['all'][$metric]);
        }
        $rates = $data['summary']['subscription_rate'];
        self::assertSame(6, $rates['total']['total_orders']);
        self::assertSame(2, $rates['unknown']['total_orders']);
        self::assertSame(1, $rates['method_cc']['total_orders']);
        self::assertSame(3, $rates['total']['subscription_orders']);
        $this->order(150, '2026-10-02 12:00:00', '订阅首次购买', 'credit_card', '', 'Methods', ['payment_type'=>'paypal', 'payment_method'=>' AP ']);
        $this->order(151, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '150', 'Methods', ['payment_method'=>' GP ']);
        // An ap first purchase without a matched PayPal transaction is included.
        $this->order(152, '2026-11-01 12:00:00', '订阅首次购买', 'credit_card', '', 'Methods', ['payment_type'=>'paypal', 'payment_method'=>'ap']);
        \Illuminate\Support\Facades\Cache::flush();
        $updated = app(PaymentRenewalAnalysisService::class)->dashboard($this->filters(['initial_store'=>'Methods','renewal_store'=>'Methods']));
        self::assertEquals(50, $updated['stages'][0]['by_channel']['method_paypal:ap']['rate']);
        self::assertEquals(200, $updated['stages'][0]['by_channel']['method_gp']['rate']);
        self::assertSame(7, $updated['summary']['subscription_rate']['total']['total_orders']);
        self::assertSame(7, $updated['initial_refunds']['total']['orders']);
    }

    public function test_first_purchase_rate_does_not_require_tongtu_or_paypal_transaction_matching(): void
    {
        foreach (['pp','ap','gp','cc'] as $i=>$method) {
            foreach (['订阅首次购买','无订阅'] as $j=>$type) {
                $id=500+$i*2+$j;
                $this->order($id,'2026-11-01 12:00:00',$type,'credit_card','','NoMatching',[
                    'payment_type'=>$method==='ap' ? 'paypal' : 'credit_card', 'payment_method'=>$method, 'tongtu_order_number'=>$j===0 ? null : '',
                    'paypal_account_id'=>null, 'paypal_association_source'=>null, 'is_add_on'=>'已加购',
                ]);
            }
        }
        $this->order(520,'2026-11-01 12:00:00','订阅首次购买','credit_card','','NoMatching',['operator_name'=>'刷单']);
        $this->order(521,'2026-11-02 12:00:00','订阅首次购买','credit_card','','NoMatching');
        $this->order(522,'2026-11-01 12:00:00','订阅复购','credit_card','','NoMatching');
        $this->order(523,'2026-11-01 12:00:00','订阅首次购买','credit_card','','Other');
        DB::table('logistics_orders')->insert(['id'=>524,'subscription_type'=>'订阅首次购买','store_name'=>'NoMatching','payment_method'=>'pp']);
        $filters=$this->filters(['initial_store'=>'NoMatching']);
        $service=app(PaymentRenewalAnalysisService::class);
        $data=$service->dashboard($filters);
        $rates=$data['summary']['subscription_rate'];
        self::assertSame(8,$rates['total']['total_orders']);
        self::assertSame(4,$rates['total']['subscription_orders']);
        self::assertEquals(50,$rates['total']['rate']);
        foreach (['pp','paypal:ap','gp','cc'] as $method) {
            self::assertSame(2,$rates['method_'.$method]['total_orders']);
            self::assertSame(1,$rates['method_'.$method]['subscription_orders']);
            self::assertEquals(50,$rates['method_'.$method]['rate']);
        }
        self::assertSame($rates,$service->exportData($filters)['summary']['subscription_rate']);
    }

    public function test_add_on_status_does_not_exclude_first_purchases_or_renewal_history(): void
    {
        $flag = ['is_add_on'=>'已加购'];
        $this->order(400,'2026-09-02 12:00:00','订阅首次购买','credit_card','', 'AddOn', $flag);
        $this->order(401,'2026-10-02 12:00:00','订阅复购','credit_card','400', 'AddOn', $flag);
        $this->order(402,'2026-11-01 12:00:00','订阅复购','credit_card','400', 'AddOn', $flag);
        $this->order(403,'2026-11-01 12:00:00','订阅首次购买','credit_card','', 'AddOn', $flag);
        $this->order(404,'2026-11-01 12:00:00','无订阅','credit_card','', 'AddOn', $flag);
        DB::table('logistics_credit_card_refunds')->insert([
            ['logistics_order_id'=>402,'refund_amount_usd'=>3,'refund_reason'=>'质量问题'],
            ['logistics_order_id'=>404,'refund_amount_usd'=>5,'refund_reason'=>'质量问题'],
        ]);
        $filters = $this->filters(['initial_store'=>'AddOn','renewal_store'=>'AddOn']);
        $service = app(PaymentRenewalAnalysisService::class);
        $data = $service->dashboard($filters);
        self::assertSame(2, $data['summary']['subscription_rate']['total']['total_orders']);
        self::assertSame(1, $data['summary']['subscription_rate']['total']['subscription_orders']);
        self::assertEquals(50, $data['summary']['subscription_rate']['total']['rate']);
        self::assertSame(2, $data['initial_refunds']['total']['orders']);
        self::assertSame(1, $data['initial_refunds_by_type']['total']['subscription']['orders']);
        self::assertSame(1, $data['initial_refunds_by_type']['total']['non_subscription']['orders']);
        $stages = array_column($data['stages'],null,'key');
        self::assertSame(1, $stages['renewal_2']['orders']);
        self::assertSame(1, $stages['renewal_2']['previous_orders']);
        self::assertEquals(100, $stages['renewal_2']['rate']);
        self::assertEquals(3, $stages['renewal_2']['refund_amount']);
        $detail = $service->initialOrderDetails($filters,$this->detailFilters());
        self::assertSame([404,403],array_column($detail['rows'],'erp_order_id'));
        self::assertSame(1, $detail['summary']['refund_order_count']);
        self::assertEquals(5, $detail['summary']['refund_amount']);
        $refunds = $service->initialOrderDetails($filters,$this->detailFilters(['detail_kind'=>'refunds']));
        self::assertSame([404],array_column($refunds['rows'],'erp_order_id'));
        self::assertSame(2, $service->exportData($filters)['initial_refunds']['total']['orders']);
    }

    public function test_renewal_number_and_comparison_count_include_history_before_both_periods(): void
    {
        $this->order(450, '2026-09-02 12:00:00', '订阅首次购买', 'credit_card', '', 'Historical', [
            'shopify_order_number' => 'ROOT-450',
            'bill_number' => '000450',
        ]);
        $this->order(451, '2026-09-15 12:00:00', '订阅复购', 'credit_card', '450', 'Historical');
        $this->order(452, '2026-10-02 12:00:00', '订阅复购', 'credit_card', 'ROOT-450', 'Historical');
        $this->order(453, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '000450', 'Historical');

        $filters = $this->filters(['renewal_store' => 'Historical']);
        $service = app(PaymentRenewalAnalysisService::class);
        DB::enableQueryLog();
        $data = $service->dashboard($filters, 'renewal');
        $historyQueries = array_values(array_filter(DB::getQueryLog(), static fn ($query) =>
            str_contains($query['query'], 'where "subscription_origin_order_id" in (')));
        DB::disableQueryLog();
        self::assertCount(1, $historyQueries);
        foreach (['450', 'ROOT-450', '000450'] as $reference) {
            self::assertContains($reference, $historyQueries[0]['bindings']);
        }
        self::assertNotContains(450, $historyQueries[0]['bindings']);
        self::assertSame(['renewal_3'], array_column($data['stages'], 'key'));
        $stage = $data['stages'][0];
        self::assertSame(1, $stage['orders']);
        self::assertSame(1, $stage['previous_orders']);
        self::assertEquals(100, $stage['rate']);
        $rows = $service->exportData($filters)['rows']->all();
        self::assertSame([453], array_column($rows, 'erp_order_id'));
        self::assertSame([3], array_column($rows, 'stage_number'));
    }

    public function test_linked_mode_follows_only_selected_first_orders_and_reuses_the_summary(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 12:00:00 UTC'));
        $this->order(460, '2026-10-10 12:00:00', '订阅首次购买', 'credit_card', '', 'Linked', ['bill_number' => '000460']);
        $this->order(461, '2026-10-12 12:00:00', '订阅首次购买', 'credit_card', '', 'Linked');
        $this->order(462, '2026-10-09 12:00:00', '订阅复购', 'credit_card', '460', 'Linked');
        $this->order(463, '2026-10-20 12:00:00', '订阅复购', 'credit_card', '000460', 'Linked');
        $this->order(464, '2026-11-20 12:00:00', '订阅复购', 'credit_card', 'TX-460', 'Linked');
        $this->order(465, '2026-09-20 12:00:00', '订阅首次购买', 'credit_card', '', 'Linked');
        $this->order(466, '2026-10-20 12:00:00', '订阅复购', 'credit_card', '465', 'Linked');
        DB::table('logistics_credit_card_refunds')->insert([
            'logistics_order_id' => 464, 'refund_amount_usd' => 5, 'occurred_at' => '2026-11-22 12:00:00',
        ]);
        $filters = $this->filters(['renewal_date_from' => '2026-10-01', 'renewal_date_to' => '2026-10-31',
            'renewal_store' => 'Linked', 'renewal_mode' => 'linked']);
        $service = app(PaymentRenewalAnalysisService::class);
        $normal = $service->dashboard([...$filters, 'renewal_mode' => 'normal'], 'renewal');

        DB::enableQueryLog();
        $data = $service->dashboard($filters, 'renewal');
        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
        self::assertStringNotContainsString('"transaction_id" in (', $queries);
        self::assertStringContainsString('"subscription_origin_order_id" in (', $queries);
        DB::flushQueryLog();
        $filtered = $service->dashboard([...$filters, 'stage' => 'renewal_2'], 'renewal');
        self::assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        self::assertNotSame($normal['stages'], $data['stages']);
        self::assertSame(['renewal_1', 'renewal_2'], array_column($data['stages'], 'key'));
        self::assertSame([2, 1], array_column($data['stages'], 'previous_orders'));
        self::assertSame([1, 1], array_column($data['stages'], 'orders'));
        self::assertEquals([50, 100], array_column($data['stages'], 'rate'));
        self::assertEquals(5, $filtered['stages'][0]['refund_amount']);
        $rows = $service->exportData($filters)['rows']->all();
        self::assertSame([463, 464], array_column($rows, 'erp_order_id'));
        self::assertSame([1, 2], array_column($rows, 'stage_number'));

        $export = app(PaymentRenewalAnalysisExportService::class)->download($filters);
        ob_start();
        $export->sendContent();
        $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'renewal-linked-');
        try {
            file_put_contents($path, $bytes);
            $book = IOFactory::load($path);
            $sheet = $book->getSheet(2);
            self::assertSame('还原关联模式', $this->exportedValue($sheet, 'B3'));
            self::assertSame('同批上一阶段订单数', $this->exportedValue($sheet, 'C6'));
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_linked_maturity_changes_with_the_cohort_stage_and_local_query_date(): void
    {
        $this->order(501, '2026-10-25 12:00:00', '订阅首次购买', 'credit_card', '', 'Maturity', ['order_created_at' => '2026-10-25 10:10:00']);
        $this->order(502, '2026-10-26 12:00:00', '订阅首次购买', 'credit_card', '', 'Maturity', ['order_created_at' => '2026-10-26 11:55:00']);
        $this->order(503, '2026-10-31 12:00:00', '订阅首次购买', 'credit_card', '', 'Maturity', ['order_created_at' => '2026-10-24 11:20:00']);
        $this->order(504, '2026-11-24 12:00:00', '订阅复购', 'credit_card', '502', 'Maturity', ['order_created_at' => '2026-11-24 10:05:00']);
        $this->order(505, '2026-11-01 12:00:00', '订阅复购', 'credit_card', '503', 'Maturity', ['order_created_at' => '2026-11-01 08:45:00']);
        $this->order(506, '2026-09-25 12:00:00', '订阅首次购买', 'credit_card', '', 'Maturity');
        $this->order(507, '2026-09-26 12:00:00', '订阅首次购买', 'credit_card', '', 'Maturity');
        $this->order(508, '2026-10-25 12:00:00', '订阅复购', 'credit_card', '506', 'Maturity', ['order_created_at' => '2026-10-25 09:15:00']);
        $this->order(509, '2026-10-26 12:00:00', '订阅复购', 'credit_card', '507', 'Maturity');
        $this->order(510, '2026-11-24 12:00:00', '订阅复购', 'credit_card', '507', 'Maturity');
        $this->order(511, '2026-09-25 12:00:00', '订阅首次购买', 'credit_card', '', 'DueWithoutRenewal');
        $this->order(512, '2026-10-25 12:00:00', '订阅复购', 'credit_card', '511', 'DueWithoutRenewal');

        $service = app(PaymentRenewalAnalysisService::class);
        $october = $this->filters(['renewal_date_from' => '2026-10-01', 'renewal_date_to' => '2026-10-31',
            'renewal_store' => 'Maturity', 'renewal_mode' => 'linked']);
        $september = [...$october, 'renewal_date_from' => '2026-09-01', 'renewal_date_to' => '2026-09-30'];
        $this->travelTo(\Carbon\Carbon::parse('2026-11-25 15:59:00 UTC'));

        $dashboard = $service->dashboard($october, 'renewal');
        $first = $dashboard['stages'][0];
        self::assertSame([2, 1, 1, 2], [$first['previous_orders'], $first['pending_orders'], $first['rate_orders'], $first['orders']]);
        self::assertEquals(50, $first['rate']);
        $html = view('portals.payment.partials.renewal-analysis-section', [
            'module' => 'renewal', 'dashboard' => $dashboard, 'errors' => new \Illuminate\Support\ViewErrorBag(),
        ])->render();
        self::assertStringContainsString('<small>不含 <strong>1</strong> 单未到期订单</small>', $html);
        self::assertSame('2026-11-01 16:45:00', $first['rate_order_created_to']);
        self::assertSame($first['rate_order_created_to'], $first['by_channel']['method_cc']['rate_order_created_to']);
        self::assertNull($first['by_channel']['method_pp']['rate_order_created_to']);
        self::assertSame('2026-10-25 18:10:00', $first['base_order_created_to']);
        self::assertSame($first['base_order_created_to'], $first['by_channel']['method_cc']['base_order_created_to']);
        self::assertNull($first['by_channel']['method_pp']['base_order_created_to']);
        self::assertMatchesRegularExpression('/<td class="payment-renewal-stage-count">\s*<strong>2<\/strong>\s*<small>末次下单：<strong>2026-10-25 18:10:00<\/strong><\/small>/', $html);
        self::assertMatchesRegularExpression('/<td class="payment-renewal-stage-count">\s*<strong>1<\/strong>\s*<small>末次下单：<strong>2026-11-01 16:45:00<\/strong><\/small>/', $html);
        self::assertMatchesRegularExpression('/<header class="payment-renewal-stage-heading">.*?<span>截至 2026-11-25 23:59:00（含当天）<\/span>.*?<\/header>/s', $html);

        $stages = array_column($service->dashboard($september, 'renewal')['stages'], null, 'number');
        self::assertSame([2, 0, 2], [$stages[1]['previous_orders'], $stages[1]['pending_orders'], $stages[1]['rate_orders']]);
        self::assertSame([1, 1, 0], [$stages[2]['previous_orders'], $stages[2]['pending_orders'], $stages[2]['rate_orders']]);
        self::assertSame('2026-10-25 17:15:00', $stages[2]['base_order_created_to']);
        $due = $service->dashboard([...$september, 'renewal_store' => 'DueWithoutRenewal', 'stage' => 'renewal_2'], 'renewal')['stages'][0];
        self::assertSame([1, 0], [$due['previous_orders'], $due['rate_orders']]);
        self::assertEquals(0, $due['rate']);

        $this->travelTo(\Carbon\Carbon::parse('2026-11-25 16:00:00 UTC'));
        $afterMidnight = $service->dashboard($september, 'renewal');
        self::assertSame('2026-11-26', $afterMidnight['calculation']['as_of']);
        $second = array_column($afterMidnight['stages'], null, 'number')[2];
        self::assertSame([2, 0, 1], [$second['previous_orders'], $second['pending_orders'], $second['rate_orders']]);
    }

    public function test_linked_maturity_uses_february_end_and_restores_original_billing_day(): void
    {
        $service = app(PaymentRenewalAnalysisService::class);
        $dueNumber = new \ReflectionMethod($service, 'dueRenewalNumber');
        foreach ([
            ['2026-01-29', '2026-02-27', 0],
            ['2026-01-30', '2026-02-28', 1],
            ['2028-01-30', '2028-02-28', 0],
            ['2028-01-30', '2028-02-29', 1],
            ['2026-01-30', '2026-03-29', 1],
            ['2026-01-30', '2026-03-30', 2],
            ['2026-01-31', '2026-02-01', 1],
            ['2026-01-31', '2026-03-01', 2],
        ] as [$paid, $asOf, $expected]) {
            self::assertSame($expected, $dueNumber->invoke($service,
                \Carbon\Carbon::parse($paid, '+08:00'), \Carbon\Carbon::parse($asOf, '+08:00')));
        }
    }

    public function test_recorded_renewal_stage_is_preserved_when_an_earlier_payment_is_missing(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-25 12:00:00 UTC'));
        $this->order(670, '2026-09-11 13:21:54', '订阅首次购买', 'credit_card', '', 'RecordedStage');
        $this->order(671, '2026-11-11 08:12:08', '订阅复购2次', 'credit_card', '670', 'RecordedStage');
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['renewal_store'=>'RecordedStage','renewal_mode'=>'linked',
            'renewal_date_from'=>'2026-09-01','renewal_date_to'=>'2026-09-30']);

        $dashboard = $service->dashboard($filters, 'renewal');
        $stages = array_column($dashboard['stages'], null, 'number');
        self::assertSame([1, 0], [$stages[1]['previous_orders'], $stages[1]['rate_orders']]);
        self::assertEquals(0, $stages[1]['rate']);
        self::assertSame([1, 0, 0, 1], [
            $stages[2]['orders'], $stages[2]['previous_orders'], $stages[2]['rate_orders'], $stages[2]['missing_previous_orders'],
        ]);
        self::assertNull($stages[2]['rate']);
        $html = view('portals.payment.partials.renewal-analysis-section', [
            'module'=>'renewal','dashboard'=>$dashboard,'errors'=>new \Illuminate\Support\ViewErrorBag(),
        ])->render();
        self::assertStringContainsString('1 单缺上一阶段付款，待核对。', $html);

        $linkedRows = $service->exportData($filters)['rows']->all();
        self::assertSame([2], array_column($linkedRows, 'stage_number'));
        self::assertTrue($linkedRows[0]['missing_previous']);
        $normal = $service->dashboard([...$filters,'renewal_mode'=>'normal',
            'renewal_date_from'=>'2026-11-11','renewal_date_to'=>'2026-11-11'], 'renewal');
        self::assertSame([2], array_column($normal['stages'], 'number'));
        self::assertSame(1, $normal['stages'][0]['orders']);
    }

    public function test_unmarked_renewals_continue_after_the_highest_recorded_stage(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-25 12:00:00 UTC'));
        $this->order(675, '2026-09-11 12:00:00', '订阅首次购买', 'credit_card', '', 'MixedStage', ['bill_number'=>'BILL-675']);
        $this->order(676, '2026-10-11 12:00:00', '订阅复购', 'credit_card', '675', 'MixedStage');
        $this->order(677, '2026-11-11 12:00:00', '订阅复购2次', 'credit_card', 'TX-675', 'MixedStage');
        $this->order(678, '2026-11-12 12:00:00', '订阅复购2次', 'credit_card', 'TX-675', 'MixedStage');
        $this->order(679, '2026-12-11 12:00:00', '订阅复购', 'credit_card', 'BILL-675', 'MixedStage');
        $service = app(PaymentRenewalAnalysisService::class);
        $filters = $this->filters(['renewal_store'=>'MixedStage','renewal_mode'=>'linked',
            'renewal_date_from'=>'2026-09-01','renewal_date_to'=>'2026-09-30']);
        $rows = $service->exportData($filters)['rows']->all();
        self::assertSame([1, 2, 2, 3], array_column($rows, 'stage_number'));
        $stages = array_column($service->dashboard($filters, 'renewal')['stages'], null, 'number');
        self::assertSame([2, 1], [$stages[2]['orders'], $stages[2]['rate_orders']]);
        self::assertSame([1, 1], [$stages[3]['previous_orders'], $stages[3]['rate_orders']]);
    }

    public function test_card_refunds_include_every_positive_record_once_regardless_of_reason(): void
    {
        $this->order(600,'2026-11-01 12:00:00','无订阅','credit_card','','CardAmount');
        $this->order(601,'2026-11-01 12:00:00','订阅首次购买','credit_card','','CardAmount');
        $this->order(602,'2026-11-01 12:00:00','无订阅','credit_card','','CardAmount');
        $this->order(603,'2026-11-01 12:00:00','无订阅','credit_card','','CardAmount');
        $this->order(610,'2026-10-02 12:00:00','订阅首次购买','credit_card','','CardAmount');
        $this->order(611,'2026-11-01 12:00:00','订阅复购','credit_card','610','CardAmount');
        $reasons=['Ethoca','CDRN','RDR','取消复购订单','取消加购','取消订单','质量问题','地址无法发货','描述不符','商品无法发货','取消加购,取消订单','争议（欺诈）','争议（其他）','未定义原因',''];
        foreach ($reasons as $reason) DB::table('logistics_credit_card_refunds')->insert([
            'logistics_order_id'=>600,'refund_amount_usd'=>1,'refund_reason'=>$reason,'occurred_at'=>'2026-12-01 12:00:00',
        ]);
        foreach ([null,0,-10] as $amount) DB::table('logistics_credit_card_refunds')->insert([
            'logistics_order_id'=>601,'refund_amount_usd'=>$amount,'refund_reason'=>'质量问题',
        ]);
        DB::table('logistics_credit_card_refunds')->insert([
            ['logistics_order_id'=>602,'refund_amount_usd'=>0.0001,'refund_reason'=>null],
            ['logistics_order_id'=>611,'refund_amount_usd'=>3,'refund_reason'=>'争议（欺诈）'],
        ]);
        $filters=$this->filters(['initial_store'=>'CardAmount','renewal_store'=>'CardAmount']);
        $service=app(PaymentRenewalAnalysisService::class);
        $data=$service->dashboard($filters);
        $total=$data['initial_refunds']['total'];
        self::assertSame(4,$total['orders']);
        self::assertSame(2,$total['refund_order_count']);
        self::assertSame(count($reasons)+1,$total['refund_count']);
        self::assertEqualsWithDelta(count($reasons)+0.0001,$total['refund_amount'],0.0000001);
        self::assertEquals(50,$total['refund_count_rate']);
        self::assertEquals(0,$total['dispute_amount']);
        $detail=$service->initialOrderDetails($filters,$this->detailFilters(['detail_kind'=>'refunds']));
        self::assertSame([602,600],array_column($detail['rows'],'erp_order_id'));
        self::assertCount(count($reasons),$detail['rows'][1]['refund_details']);
        self::assertEquals($total['refund_amount'],$detail['summary']['refund_amount']);
        $stage=$data['stages'][0];
        self::assertSame(1,$stage['refund_order_count']);
        self::assertSame(1,$stage['refund_count']);
        self::assertEquals(3,$stage['refund_amount']);
        self::assertEquals(0,$stage['dispute_amount']);
        self::assertEquals(0,$stage['dispute_count']);
        self::assertSame($total,$service->exportData($filters)['initial_refunds']['total']);
    }

    public function test_multiple_payment_identifiers_are_displayed_searched_and_exported_without_changing_totals(): void
    {
        $filters=$this->filters();
        $service=app(PaymentRenewalAnalysisService::class);
        $before=$service->dashboard($filters);
        DB::table('logistics_orders')->where('id',5)->update(['tongtu_order_number'=>'00009876543210987654321','bill_number'=>'00001234567890123456789','transaction_id'=>'ERP-YX-5','collection_account'=>'收款账户A','collection_account_email'=>'collect@example.com']);
        foreach ([
            ['primary','00001234567890123456789','NOT-A-TRANSACTION'],
            ['upsell','ADDON-BILL-5','NOT-A-TRANSACTION'],
            ['upsell','ADDON-BILL-5',null],
            ['upsell','<script>alert(1)</script>',null],
            ['upsell','   ',null],
        ] as [$type,$bill,$gateway]) DB::table('logistics_order_payment_references')->insert([
            'logistics_order_id'=>5,'reference_type'=>$type,'reference_number'=>$bill,'gateway_order_id'=>$gateway,
        ]);
        DB::table('logistics_order_payment_references')->insert(['logistics_order_id'=>6,'reference_type'=>'upsell','reference_number'=>'OTHER-ORDER-BILL']);
        DB::table('logistics_order_payment_references')->insert(['logistics_order_id'=>3,'reference_type'=>'upsell','reference_number'=>'RENEWAL-ADDON-BILL']);
        foreach ([
            ['TX-5','T0006','S',5], ['EXTRA-TRANSACTION-5','T0006','S',5],
            ['EXTRA-TRANSACTION-5','T0006','V',5], ['FAILED-TRANSACTION','T0006','D',5],
            ['REFUND-TRANSACTION','T1107','S',5], ['UNLINKED-TRANSACTION','T0006','S',null],
        ] as [$id,$event,$status,$order]) DB::table('logistics_paypal_transactions')->insert([
            'logistics_order_id'=>$order,'payment_transaction_id'=>$id,'event_code'=>$event,'status'=>$status,
        ]);
        \Illuminate\Support\Facades\Cache::flush();
        $after=$service->dashboard($filters);
        self::assertSame($before['summary'],$after['summary']);
        self::assertSame($before['stages'],$after['stages']);
        self::assertSame($before['initial_refunds_by_type'],$after['initial_refunds_by_type']);
        $detail=$service->initialOrderDetails($filters,$this->detailFilters(['detail_group'=>'method_pp']));
        self::assertCount(1,$detail['rows']);
        $row=$detail['rows'][0];
        self::assertSame(['TX-5','EXTRA-TRANSACTION-5'],$row['transaction_ids']);
        self::assertSame(['00001234567890123456789'],$row['primary_bill_numbers']);
        self::assertSame(['ADDON-BILL-5','<script>alert(1)</script>'],$row['upsell_bill_numbers']);
        self::assertSame(['00001234567890123456789','ADDON-BILL-5','<script>alert(1)</script>'],$row['bill_numbers']);
        self::assertSame('ERP-YX-5',$row['transaction_id']);
        self::assertSame(['收款账户A','collect@example.com'],$row['collection_accounts']);
        self::assertSame('00001234567890123456789',$row['bill_number']);
        foreach (['00009876543210987654321','EXTRA-TRANSACTION-5','ADDON-BILL-5','ERP-YX-5','collect@example.com','收款账户A'] as $search) {
            $filtered=$service->initialOrderDetails($filters,$this->detailFilters(['detail_keyword'=>$search]));
            self::assertSame([5],array_column($filtered['rows'],'erp_order_id'));
        }
        foreach (['NOT-A-TRANSACTION','FAILED-TRANSACTION','REFUND-TRANSACTION','UNLINKED-TRANSACTION'] as $search) {
            self::assertSame(0,$service->initialOrderDetails($filters,$this->detailFilters(['detail_keyword'=>$search]))['pagination']['total']);
        }
        $html=view('portals.payment.renewal-order-details',compact('detail'))->render();
        self::assertStringContainsString('EXTRA-TRANSACTION-5',$html);
        self::assertStringContainsString('ADDON-BILL-5',$html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;',$html);
        self::assertStringNotContainsString('<script>alert(1)</script>',$html);
        foreach (['modal','main'] as $kind) {
            $export=app(PaymentRenewalAnalysisExportService::class);
            $response=$kind==='main' ? $export->download($filters) : $export->downloadOrderDetails($filters,$this->detailFilters(['detail_keyword'=>'ADDON-BILL-5']));
            ob_start();$response->sendContent();$bytes=ob_get_clean();
            $path=tempnam(sys_get_temp_dir(),'renewal-multiple-');
            try {
                file_put_contents($path,$bytes);$book=IOFactory::load($path);
                $sheet=$book->getSheet($kind==='main' ? 3 : 0);
                if ($kind === 'main') {
                    $renewalBills = array_column($sheet->rangeToArray('E2:J'.$sheet->getHighestRow()), 5, 0);
                    self::assertSame('RENEWAL-ADDON-BILL', $renewalBills[3] ?? null);
                }
                $target=null;
                for($r=2;$r<=$sheet->getHighestRow();$r++) {
                    if((string) $this->exportedValue($sheet,($kind==='main'?'E':'A').$r)==='5') {$target=$r;break;}
                }
                self::assertNotNull($target);
                $txn=$kind==='main'?'K':'G';$bill=$kind==='main'?'I':'E';
                $upsell=$kind==='main'?'J':'F';$account=$kind==='main'?'L':'H';
                $tongtu=$kind==='main'?'F':'C';
                self::assertSame('00009876543210987654321',$this->exportedValue($sheet,$tongtu.$target));
                self::assertContains($sheet->getCell($tongtu.$target)->getDataType(),['s','inlineStr']);
                self::assertSame("TX-5\nEXTRA-TRANSACTION-5", $this->exportedValue($sheet,$txn.$target));
                self::assertSame('00001234567890123456789', $this->exportedValue($sheet,$bill.$target));
                self::assertSame("ADDON-BILL-5\n<script>alert(1)</script>", $this->exportedValue($sheet,$upsell.$target));
                self::assertSame("收款账户A\ncollect@example.com", $this->exportedValue($sheet,$account.$target));
                self::assertContains($sheet->getCell($bill.$target)->getDataType(),['s','inlineStr']);
                self::assertTrue($sheet->getStyle($bill.$target)->getAlignment()->getWrapText());
                if($kind==='modal') self::assertSame(2,$sheet->getHighestRow());
                $book->disconnectWorksheets();
            } finally {unlink($path);}
        }
    }

    public function test_explicit_bill_types_and_order_collection_account_are_not_inferred_from_other_sources(): void
    {
        DB::table('logistics_orders')->where('id',6)->update(['bill_number'=>'UPSELL-ONLY','transaction_id'=>'ERP-CARD-6',
            'collection_account'=>'merchant@example.com','collection_account_email'=>'merchant@example.com']);
        DB::table('logistics_order_payment_references')->insert([
            ['logistics_order_id'=>6,'reference_type'=>'upsell','reference_number'=>'UPSELL-ONLY'],
            ['logistics_order_id'=>6,'reference_type'=>'primary','reference_number'=>'MAIN-BILL'],
            ['logistics_order_id'=>6,'reference_type'=>'upsell','reference_number'=>'MAIN-BILL'],
        ]);
        $detail=app(PaymentRenewalAnalysisService::class)->initialOrderDetails($this->filters(),$this->detailFilters(['detail_keyword'=>'ERP-CARD-6']));
        self::assertCount(1,$detail['rows']);
        $row=$detail['rows'][0];
        self::assertSame('ERP-CARD-6',$row['transaction_id']);
        self::assertSame([],$row['transaction_ids']);
        self::assertSame(['MAIN-BILL'],$row['primary_bill_numbers']);
        self::assertSame(['UPSELL-ONLY'],$row['upsell_bill_numbers']);
        self::assertSame(['merchant@example.com'],$row['collection_accounts']);
        $html=view('portals.payment.renewal-order-details',compact('detail'))->render();
        foreach(['订单交易号','主账单号','加购账单号','PayPal付款流水','订单收款账号','merchant@example.com'] as $label) self::assertStringContainsString($label,$html);
        self::assertStringNotContainsString('payment.renewal_details.',$html);
    }

    public function test_collection_account_falls_back_to_plural_shopify_alias_without_rewriting_orders(): void
    {
        $payload=static fn($alias)=>json_encode(['customAttributes'=>[['key'=>'yx_payments_alias','value'=>$alias]],'largeContent'=>str_repeat('x',1024*1024)]);
        foreach([
            3000=>['collection_account'=>'Original account','shopify_payload'=>$payload('Must not override')],
            3001=>['collection_account'=>null,'collection_account_email'=>'merchant@example.com','shopify_payload'=>$payload('  1-尚雲科技有限公司pp  ')],
            3002=>['collection_account'=>'   ','shopify_payload'=>$payload('Whitespace fallback')],
            3003=>['shopify_payload'=>'not-json'],
            3004=>['shopify_payload'=>json_encode(['customAttributes'=>[['key'=>'yx_payment_alias','value'=>'Singular should not match']]])],
            3005=>['shopify_payload'=>json_encode(['customAttributes'=>['not-an-object']])],
        ]as$id=>$extra)$this->order($id,'2026-11-01 12:00:00','无订阅','credit_card','','AliasTest',$extra);
        $filters=$this->filters(['initial_store'=>'AliasTest','renewal_store'=>'AliasTest']);
        $service=app(PaymentRenewalAnalysisService::class);
        $queries=[];
        DB::listen(function($event)use(&$queries):void{$queries[]=$event->sql;});
        $before=$service->dashboard($filters);
        self::assertSame(6,$before['initial_refunds']['total']['orders']);
        self::assertFalse(collect($queries)->contains(fn($sql)=>str_contains($sql,'shopify_payload')),'Dashboard must never read raw Shopify attributes');
        $detail=$service->initialOrderDetails($filters,$this->detailFilters());
        $byId=array_column($detail['rows'],null,'erp_order_id');
        self::assertSame('Original account',$byId[3000]['collection_account']);
        self::assertSame('1-尚雲科技有限公司pp',$byId[3001]['collection_account']);
        self::assertSame(['1-尚雲科技有限公司pp','merchant@example.com'],$byId[3001]['collection_accounts']);
        self::assertSame('Whitespace fallback',$byId[3002]['collection_account']);
        foreach([3003,3004,3005]as$id)self::assertSame('',$byId[$id]['collection_account']);
        self::assertNull(DB::table('logistics_orders')->where('id',3001)->value('collection_account'));
        self::assertStringContainsString('1-尚雲科技有限公司pp',view('portals.payment.renewal-order-details',compact('detail'))->render());
        $matching=$service->initialOrderDetails($filters,$this->detailFilters(['detail_keyword'=>'尚雲科技']));
        self::assertSame([3001],array_column($matching['rows'],'erp_order_id'));
        self::assertSame(0,$service->initialOrderDetails($filters,$this->detailFilters(['detail_keyword'=>'Must not override']))['pagination']['total']);
        self::assertSame($before['initial_refunds'],$service->dashboard($filters)['initial_refunds']);
        foreach(['main','modal']as$kind){
            $export=app(PaymentRenewalAnalysisExportService::class);
            $response=$kind==='main'?$export->download($filters):$export->downloadOrderDetails($filters,$this->detailFilters(['detail_keyword'=>'尚雲科技']));
            ob_start();$response->sendContent();$bytes=ob_get_clean();
            $path=tempnam(sys_get_temp_dir(),'renewal-alias-export-');
            try{
                file_put_contents($path,$bytes);$book=IOFactory::load($path);
                $sheet=$book->getSheet($kind==='main'?3:0);$found=false;
                for($r=2;$r<=$sheet->getHighestRow();$r++){
                    if($this->exportedValue($sheet,($kind==='main'?'E':'A').$r)==='3001'){
                        self::assertSame("1-尚雲科技有限公司pp\nmerchant@example.com",$this->exportedValue($sheet,($kind==='main'?'L':'H').$r));$found=true;break;
                    }
                }
                self::assertTrue($found);
                $book->disconnectWorksheets();
            }finally{unlink($path);}
        }
    }

    public function test_large_exports_write_all_rows_under_a_bounded_memory_limit(): void
    {
        $service=app(PaymentRenewalAnalysisService::class);
        $fixture=tempnam(sys_get_temp_dir(),'renewal-stream-fixture-');
        $script=tempnam(sys_get_temp_dir(),'renewal-stream-check-');
        $payload=['main'=>$service->exportData($this->filters()),
            'detail'=>$service->initialOrderDetails($this->filters(),$this->detailFilters(),false)];
        file_put_contents($fixture,json_encode($payload,JSON_THROW_ON_ERROR));
        $program=<<<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app=new Illuminate\Foundation\Application(getcwd());
$app->instance('log', new Psr\Log\NullLogger());
Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$loader=new Illuminate\Translation\FileLoader(new Illuminate\Filesystem\Filesystem,getcwd().'/lang');
$app->instance('translator',new Illuminate\Translation\Translator($loader,'zh-CN'));
$factory=Mockery::mock(Illuminate\Contracts\Routing\ResponseFactory::class);
$factory->shouldReceive('streamDownload')->andReturnUsing(
    fn($callback,$filename,$headers)=>new Symfony\Component\HttpFoundation\StreamedResponse($callback,200,$headers)
);
$app->instance(Illuminate\Contracts\Routing\ResponseFactory::class,$factory);
$data=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$kind=$argv[2];
$count=20000;
if($kind==='main'){
    $data['main']['initial_rows']=array_fill(0,$count,$data['main']['initial_rows'][0]);
    $data['main']['rows']=array_fill(0,10000,$data['main']['rows'][0]);
}else{
    $data['detail']['rows']=array_fill(0,$count,$data['detail']['rows'][0]);
}
$analysis=new class($data) extends App\Portals\Payment\PaymentRenewalAnalysisService{
    public function __construct(private array $fixture){}
    public function exportData(array $filters):array{return $this->fixture['main'];}
    public function initialOrderExport(array $filters,array $detail):array{
        $data=$this->fixture['detail'];
        return [...$data,'totals'=>static fn()=>['scope'=>$data['scope'],'summary'=>$data['summary']]];
    }
};
$export=new App\Portals\Payment\PaymentRenewalAnalysisExportService($analysis);
$before=memory_get_usage(true);
$response=$kind==='main'?$export->download([]):$export->downloadOrderDetails([],[]);
$output=tempnam(sys_get_temp_dir(),'renewal-stream-result-');
$handle=fopen($output,'wb');
try{
    ob_start(static function($bytes)use($handle){fwrite($handle,$bytes);return '';},65536);
    try{$response->sendContent();}finally{ob_end_flush();fclose($handle);}
    $peak=memory_get_peak_usage(true);
    $reader=new XMLReader;
    $sheet=$kind==='main'?4:1;
    if(!$reader->open('zip://'.$output.'#xl/worksheets/sheet'.$sheet.'.xml'))throw new RuntimeException('Invalid workbook');
    $rows=0;
    while($reader->read())if($reader->nodeType===XMLReader::ELEMENT&&$reader->localName==='row')$rows++;
    $reader->close();
    echo json_encode(['rows'=>$rows,'expected'=>$kind==='main'?30001:20001,'peak'=>$peak,'growth'=>$peak-$before],JSON_THROW_ON_ERROR);
}finally{unlink($output);}
PHP;
        file_put_contents($script,$program);
        try {
            foreach (['main','detail'] as $kind) {
                $process=new \Symfony\Component\Process\Process([PHP_BINARY,'-d','memory_limit=96M',$script,$fixture,$kind],base_path());
                $process->setTimeout(60);
                $process->mustRun();
                $result=json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);
                self::assertSame($result['expected'],$result['rows']);
                self::assertLessThan(96*1024*1024,$result['peak']);
                // Direct ZIP output reads worksheet XML in fixed 16 MiB blocks.
                self::assertLessThan(32*1024*1024,$result['growth']);
            }
        } finally {
            unlink($fixture);
            unlink($script);
        }
    }

    public function test_refund_detail_export_reads_the_first_order_population_once_and_keeps_both_totals(): void
    {
        $filters = $this->filters(['initial_date_from' => '2026-10-01', 'initial_date_to' => '2026-11-30']);
        $detail = $this->detailFilters(['detail_kind' => 'refunds', 'detail_keyword' => 'TX-5']);
        $service = app(PaymentRenewalAnalysisService::class);
        $expected = $service->initialOrderDetails($filters, $detail);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'from "logistics_orders"')
                && str_contains($query->sql, 'order by "paid_at" desc')) {
                $queries[] = $query->sql;
            }
        });

        $export = $service->initialOrderExport($filters, $detail);
        self::assertSame([], $queries);
        $rows = $export['rows']->all();
        self::assertCount(1, $queries);
        self::assertSame([5], array_column($rows, 'erp_order_id'));
        self::assertSame([10.0], array_column($rows, 'raw_refund_amount'));
        self::assertSame(['scope' => $expected['scope'], 'summary' => $expected['summary']], $export['totals']());
    }

    public function test_cold_main_export_discovers_each_renewal_root_index_once(): void
    {
        $service = app(PaymentRenewalAnalysisService::class);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $sql = $query->sql;
            if (str_starts_with($sql, 'select "id", "subscription_origin_order_id", "subscription_type" from "logistics_orders"')
                || (str_starts_with($sql, 'select "id", "paid_at", "transaction_id", "shopify_order_id"') && str_contains($sql, 'order by "paid_at" asc'))) {
                $queries[] = $sql;
            }
        });

        foreach (['normal', 'linked'] as $mode) {
            $queries = [];
            $filters = $this->filters(['renewal_date_from' => '2026-10-01', 'renewal_date_to' => '2026-11-30', 'renewal_mode' => $mode]);
            $export = $service->exportData($filters);
            self::assertCount(1, $queries);
            self::assertSame([3, 4, 11], array_column($export['rows']->all(), 'erp_order_id'));
            self::assertCount(1, $queries);
        }
    }

    /** Streaming XLSX stores literal text as inline strings; the reader may return RichText. */
    private function exportedValue($sheet, string $coordinate): ?string
    {
        $value=$sheet->getCell($coordinate)->getValue();
        if ($value===null) return null;
        $text=(string)$value;
        return $text==='' ? null : $text;
    }

    public function test_dashboard_cache_contains_only_totals_and_detail_hydration_is_limited_to_the_page(): void
    {
        for($i=0;$i<35;$i++) {
            $this->order(800+$i,'2026-11-01 13:00:00','无订阅','credit_card','','PageMemory');
            DB::table('logistics_paypal_refunds')->insert(['logistics_order_id'=>800+$i,
                'refund_amount_usd'=>1,'manual_reason'=>str_repeat('退款说明',500)]);
        }
        $queries=[];
        DB::listen(function($event)use(&$queries):void{
            if(str_contains($event->sql,'manual_reason'))$queries[]=$event;
        });
        $service=app(PaymentRenewalAnalysisService::class);
        $filters=$this->filters(['initial_store'=>'PageMemory','renewal_store'=>'PageMemory']);
        $dashboard=$service->dashboard($filters);
        self::assertArrayNotHasKey('initial_rows',$dashboard);
        self::assertArrayNotHasKey('rows',$dashboard);
        self::assertSame(35,$dashboard['initial_refunds']['total']['orders']);
        self::assertSame([],$queries,'Summary queries must not select verbose refund explanations');
        $detail=$service->initialOrderDetails($filters,$this->detailFilters(['detail_per_page'=>20,'detail_page'=>2]));
        self::assertCount(15,$detail['rows']);
        self::assertSame(35,$detail['summary']['refund_order_count']);
        self::assertNotEmpty($queries);
        foreach($queries as$query)self::assertLessThanOrEqual(15,count($query->bindings),'Only the visible page may hydrate refund explanations');
        $store=\Illuminate\Support\Facades\Cache::store()->getStore();
        $storage=(new \ReflectionProperty($store,'storage'))->getValue($store);
        $serialized=serialize($storage);
        self::assertStringNotContainsString('manual_reason',$serialized);
        self::assertStringNotContainsString('refund_details',$serialized);
        self::assertStringNotContainsString('transaction_ids',$serialized);
        self::assertLessThan(200000,strlen($serialized));
        self::assertInstanceOf(\Illuminate\Support\LazyCollection::class,$service->exportData($filters)['initial_rows']);
        self::assertInstanceOf(\Illuminate\Support\LazyCollection::class,$service->initialOrderDetails($filters,$this->detailFilters(),false)['rows']);
    }

    public function test_large_statistics_and_pages_complete_under_128mb_with_compact_serialized_cache(): void
    {
        $database=tempnam(sys_get_temp_dir(),'renewal-statistics-db-');
        $script=tempnam(sys_get_temp_dir(),'renewal-statistics-process-');
        $pdo=DB::connection()->getPdo();
        $pdo->exec('VACUUM INTO '.$pdo->quote($database));
        $program=<<<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app=new Illuminate\Foundation\Application(getcwd());
$app->instance('config',new Illuminate\Config\Repository([
    'database'=>['default'=>'sqlite'],'admin'=>['database'=>['connection'=>null]],
    'cache'=>['default'=>'array','stores'=>['array'=>['driver'=>'array','serialize'=>true]]],
]));
$capsule=new Illuminate\Database\Capsule\Manager($app);
$capsule->addConnection(['driver'=>'sqlite','database'=>$argv[1]]);
$capsule->setAsGlobal();$capsule->bootEloquent();
$app->instance('db',$capsule->getDatabaseManager());
$app->instance('cache',new Illuminate\Cache\CacheManager($app));
Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$loader=new Illuminate\Translation\FileLoader(new Illuminate\Filesystem\Filesystem,getcwd().'/lang');
$app->instance('translator',new Illuminate\Translation\Translator($loader,'zh-CN'));
$db=$capsule->getConnection();
$db->statement('CREATE INDEX memory_paid ON logistics_orders(paid_at,id)');
$db->statement('CREATE INDEX memory_origins ON logistics_orders(subscription_origin_order_id,paid_at,id)');
$db->statement('CREATE INDEX memory_card_refunds ON logistics_credit_card_refunds(logistics_order_id)');
$reason=str_repeat('refund-note-',180);
$db->beginTransaction();
for($batch=0;$batch<50;$batch++){
    $orders=$refunds=[];
    for($j=0;$j<400;$j++){
        $i=$batch*400+$j;$id=100000+$i;
        $orders[]=['id'=>$id,'paid_at'=>'2026-09-15 12:00:00','subscription_type'=>$i%2?'无订阅':'订阅首次购买',
            'store_name'=>'StatisticsMemory','payment_method'=>'cc','paid_amount_usd'=>20,'transaction_id'=>'ERP-'.$id];
        $refunds[]=['logistics_order_id'=>$id,'refund_amount_usd'=>1,'refund_reason'=>$reason];
    }
    $db->table('logistics_orders')->insert($orders);$db->table('logistics_credit_card_refunds')->insert($refunds);
}
$db->table('logistics_orders')->insert(['id'=>900000,'paid_at'=>'2026-01-01 12:00:00',
    'subscription_type'=>'订阅首次购买','store_name'=>'StatisticsMemory','payment_method'=>'cc','paid_amount_usd'=>20]);
for($batch=0;$batch<4;$batch++){
    $history=[];
    for($j=0;$j<300;$j++)$history[]=['id'=>910000+$batch*300+$j,'paid_at'=>'2026-02-01 12:00:00',
        'subscription_origin_order_id'=>'900000','subscription_type'=>'订阅复购','store_name'=>'StatisticsMemory','payment_method'=>'cc','paid_amount_usd'=>20];
    $db->table('logistics_orders')->insert($history);
}
$db->table('logistics_orders')->insert(['id'=>920000,'paid_at'=>'2026-11-01 12:00:00',
    'subscription_origin_order_id'=>'900000','subscription_type'=>'订阅复购','store_name'=>'StatisticsMemory','payment_method'=>'cc','paid_amount_usd'=>20]);
$db->commit();
unset($orders,$refunds,$history,$reason);
if(function_exists('memory_reset_peak_usage'))memory_reset_peak_usage();
$before=memory_get_usage(true);
$f=['initial_date_from'=>'2026-09-01','initial_date_to'=>'2026-11-18','initial_timezone'=>'+00:00','initial_store'=>'StatisticsMemory',
    'renewal_date_from'=>'2026-09-01','renewal_date_to'=>'2026-11-18','renewal_timezone'=>'+00:00','renewal_store'=>'StatisticsMemory','stage'=>'','stage_page'=>1];
$detail=['detail_group'=>'total','detail_purchase'=>'all','detail_kind'=>'orders',
    'detail_keyword'=>'','detail_store'=>'','detail_method'=>'','detail_type'=>'','detail_refund'=>'','detail_from'=>'','detail_to'=>'','detail_per_page'=>20,'detail_page'=>2];
$service=new App\Portals\Payment\PaymentRenewalAnalysisService;
$data=$service->dashboard($f);
$page=$service->initialOrderDetails($f,$detail);
$export=$service->exportData($f);
$first=$export['initial_rows']->take(1)->all();
$renewals=$export['rows']->take(1)->all();
$store=Illuminate\Support\Facades\Cache::store()->getStore();
$storage=(new ReflectionProperty($store,'storage'))->getValue($store);
echo json_encode(['orders'=>$data['initial_refunds']['total']['orders'],'refund_orders'=>$data['initial_refunds']['total']['refund_order_count'],
    'page'=>count($page['rows']),'page_total'=>$page['pagination']['total'],'renewal_number'=>reset($renewals)['stage_number'],
    'export_first'=>count($first),'cache_bytes'=>strlen(serialize($storage)),
    'peak'=>memory_get_peak_usage(true),'growth'=>memory_get_peak_usage(true)-$before],JSON_THROW_ON_ERROR);
PHP;
        file_put_contents($script,$program);
        try{
            $process=new \Symfony\Component\Process\Process([PHP_BINARY,'-d','memory_limit=128M',$script,$database],base_path());
            $process->setTimeout(60);
            $process->mustRun();
            $result=json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);
            self::assertSame(20000,$result['orders']);
            self::assertSame(20000,$result['refund_orders']);
            self::assertSame(20,$result['page']);
            self::assertSame(20000,$result['page_total']);
            self::assertSame(1201,$result['renewal_number']);
            self::assertSame(1,$result['export_first']);
            self::assertLessThan(1024*1024,$result['cache_bytes']);
            self::assertLessThan(128*1024*1024,$result['peak']);
            self::assertLessThan(64*1024*1024,$result['growth']);
        }finally{
            unlink($script);unlink($database);
        }
    }

    public function test_delivery_distribution_reuses_each_existing_first_purchase_population(): void
    {
        $statuses=['已签收','运输中','物流异常',null,''];
        foreach($statuses as$i=>$status){
            $this->order(4000+$i,'2026-11-01 12:00:00',$i%2?'无订阅':'订阅首次购买','credit_card','','Signing',[
                'logistics_status'=>$status,'paid_amount_usd'=>20,
            ]);
        }
        $this->order(4005,'2026-11-01 12:00:00','无订阅','paypal','','Signing',['logistics_status'=>'已签收','paid_amount_usd'=>40]);
        DB::table('logistics_credit_card_refunds')->insert([
            ['logistics_order_id'=>4000,'refund_amount_usd'=>2,'refund_reason'=>'Ethoca'],
            ['logistics_order_id'=>4000,'refund_amount_usd'=>3,'refund_reason'=>'争议（其他）'],
            ['logistics_order_id'=>4003,'refund_amount_usd'=>4,'refund_reason'=>'未知原因'],
        ]);
        DB::table('logistics_paypal_refunds')->insert(['logistics_order_id'=>4005,'refund_amount_usd'=>10]);
        $filters=$this->filters(['initial_store'=>'Signing','renewal_store'=>'Signing']);
        $service=app(PaymentRenewalAnalysisService::class);
        $data=$service->dashboard($filters);
        foreach($data['initial_refunds_by_type']as$group=>$types){
            foreach($types as$type=>$total){
                $states=$data['initial_delivery_by_type'][$group][$type];
                foreach(['orders','revenue','refund_order_count','refund_count','refund_amount']as$metric)
                    self::assertEquals($total[$metric],$states['delivered'][$metric]+$states['undelivered'][$metric]);
            }
        }
        $source=str_replace("@extends('portal.layout')",'',file_get_contents(resource_path('views/portals/payment/renewal-analysis.blade.php')));
        $html=\Illuminate\Support\Facades\Blade::render($source.'@yield("content")',['dashboard'=>$data,'errors'=>new \Illuminate\Support\ViewErrorBag()]);
        self::assertStringContainsString('签收分布',$html);
        self::assertStringContainsString('已签收笔数退款率',$html);
        self::assertStringContainsString('2 ÷ 6 × 100%',$html);
        self::assertStringContainsString('15 ÷ 60 × 100%',$html);
        self::assertStringNotContainsString('payment.renewal_two_sections.',$html);
        $all=$data['initial_delivery_by_type']['total']['all'];
        self::assertSame(2,$all['delivered']['orders']);
        self::assertSame(4,$all['undelivered']['orders']);
        self::assertEquals(33.33,$all['delivered']['order_share']);
        self::assertEquals(66.67,$all['undelivered']['order_share']);
        self::assertSame(2,$all['delivered']['refund_order_count']);
        self::assertEquals(15,$all['delivered']['refund_amount']);
        self::assertEquals(100,$all['delivered']['refund_count_rate']);
        self::assertEquals(25,$all['delivered']['refund_amount_rate']);
        $cc=$data['initial_delivery_by_type']['method_cc']['subscription']['delivered'];
        self::assertSame(1,$cc['orders']);
        self::assertSame(1,$cc['refund_order_count']);
        self::assertSame(2,$cc['refund_count']);
        self::assertEquals(5,$cc['refund_amount']);
        $signed=$service->initialOrderDetails($filters,$this->detailFilters(['detail_delivery'=>'delivered']));
        self::assertSame([4005,4000],array_column($signed['rows'],'erp_order_id'));
        self::assertSame(2,$signed['summary']['orders']);
        self::assertEquals(60,$signed['summary']['revenue']);
        $unsigned=$service->initialOrderDetails($filters,$this->detailFilters(['detail_delivery'=>'undelivered']));
        self::assertSame([4004,4003,4002,4001],array_column($unsigned['rows'],'erp_order_id'));
        self::assertSame(4,$unsigned['summary']['orders']);
        self::assertSame(1,$unsigned['summary']['refund_order_count']);
        $none=$service->initialOrderDetails($filters,$this->detailFilters(['detail_delivery'=>'delivered','detail_group'=>'method_gp']));
        self::assertSame(0,$none['summary']['orders']);
        self::assertEquals(0,$data['initial_delivery_by_type']['method_gp']['all']['delivered']['refund_count_rate']);
        self::assertEquals(0,$data['initial_delivery_by_type']['method_gp']['all']['delivered']['refund_amount_rate']);
        foreach(['main','detail']as$kind){
            $export=app(PaymentRenewalAnalysisExportService::class);
            $response=$kind==='main'?$export->download($filters):$export->downloadOrderDetails($filters,$this->detailFilters(['detail_delivery'=>'delivered']));
            ob_start();$response->sendContent();$bytes=ob_get_clean();
            $path=tempnam(sys_get_temp_dir(),'renewal-signing-');
            try{
                file_put_contents($path,$bytes);$book=IOFactory::load($path);
                if($kind==='main'){
                    $sheet=$book->getSheet(1);
                    self::assertSame('已签收订单数',$this->exportedValue($sheet,'I5'));
                    self::assertSame('2',$this->exportedValue($sheet,'I6'));
                    self::assertSame('33.33%',$this->exportedValue($sheet,'J6'));
                    self::assertSame('4',$this->exportedValue($sheet,'K6'));
                    self::assertSame('100%',$this->exportedValue($sheet,'P6'));
                    self::assertSame('25%',$this->exportedValue($sheet,'Q6'));
                    self::assertSame('签收状态',$this->exportedValue($book->getSheet(3),'X1'));
                }else{
                    $sheet=$book->getSheet(0);
                    self::assertSame(3,$sheet->getHighestRow());
                    self::assertSame('签收状态',$this->exportedValue($sheet,'Q1'));
                    self::assertSame('已签收',$this->exportedValue($sheet,'Q2'));
                }
                $book->disconnectWorksheets();
            }finally{unlink($path);}
        }
    }

    private function detailFilters(array $overrides = []): array
    {
        return array_replace([
            'detail_group'=>'total', 'detail_purchase'=>'all', 'detail_kind'=>'orders',
            'detail_keyword'=>'', 'detail_store'=>'', 'detail_method'=>'', 'detail_type'=>'', 'detail_refund'=>'', 'detail_delivery'=>'',
            'detail_from'=>'', 'detail_to'=>'', 'detail_per_page'=>20, 'detail_page'=>1,
        ], $overrides);
    }

    public function test_detail_populations_reconcile_with_every_summary_row_and_deduplicate_refunded_orders(): void
    {
        DB::table('logistics_paypal_refunds')->insert(['logistics_order_id'=>5,'refund_amount_usd'=>7,'manual_reason'=>'部分退款']);
        $service = app(PaymentRenewalAnalysisService::class);
        $dashboard = $service->dashboard($this->filters());
        foreach (['total','method_pp','method_cc','method_gp','method_paypal:ap','method_apple_pay:ap'] as $group) {
            foreach (['all','subscription','non_subscription'] as $type) {
                $expected = $dashboard['initial_refunds_by_type'][$group][$type];
                $base = ['detail_group'=>$group,'detail_purchase'=>$type];
                $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters($base));
                foreach (['orders','revenue','refund_order_count','refund_amount'] as $metric) self::assertEquals($expected[$metric], $detail['scope'][$metric]);
                self::assertSame($expected['orders'], $detail['pagination']['total']);
                $refunds = $service->initialOrderDetails($this->filters(), $this->detailFilters([...$base,'detail_kind'=>'refunds']));
                self::assertSame($expected['refund_order_count'], $refunds['pagination']['total']);
                self::assertEquals($expected['refund_amount'], $refunds['summary']['refund_amount']);
            }
        }
        $refunds = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_kind'=>'refunds','detail_group'=>'method_pp']));
        self::assertCount(1, $refunds['rows']);
        self::assertSame(5, $refunds['rows'][0]['erp_order_id']);
        self::assertSame(2, $refunds['rows'][0]['refund_count']);
        self::assertEquals(17, $refunds['summary']['refund_amount']);
    }

    public function test_detail_search_and_filters_only_narrow_the_selected_population(): void
    {
        $service = app(PaymentRenewalAnalysisService::class);
        $base = ['detail_group'=>'method_pp','detail_purchase'=>'subscription'];
        foreach ([
            ['detail_method'=>'cc'], ['detail_type'=>'non_subscription'], ['detail_store'=>'Other'],
            ['detail_refund'=>'no'], ['detail_from'=>'2026-11-02'],
            ['detail_to'=>'2026-10-31'], ['detail_keyword'=>'TX-6'],
        ] as $filter) {
            $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters([...$base,...$filter]));
            self::assertSame(0, $detail['pagination']['total']);
            self::assertSame(1, $detail['scope']['orders']);
        }
        foreach (['5','TX-5','Test'] as $keyword) {
            $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters([...$base,'detail_keyword'=>$keyword]));
            self::assertSame([5], array_column($detail['rows'],'erp_order_id'));
        }
        $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_kind'=>'refunds','detail_refund'=>'no']));
        self::assertSame(0, $detail['pagination']['total']);
        $this->order(21,'2026-11-01 18:30:00','无订阅','credit_card');
        \Illuminate\Support\Facades\Cache::flush();
        $china = $service->initialOrderDetails($this->filters(), $this->detailFilters());
        $west = $service->initialOrderDetails($this->filters(['initial_timezone'=>'-05:00']), $this->detailFilters());
        self::assertSame(3, $china['scope']['orders']);
        self::assertSame(4, $west['scope']['orders']);
        self::assertSame($china['scope'], $service->initialOrderDetails($this->filters(['stage'=>'renewal_9','renewal_store'=>'Other']), $this->detailFilters())['scope']);
    }

    public function test_detail_pagination_renders_escaped_rows_refund_records_and_filter_state(): void
    {
        for ($i=0;$i<45;$i++) $this->order(200+$i,'2026-11-01 13:00:00','无订阅','credit_card');
        DB::table('logistics_orders')->where('id',244)->update(['shopify_order_number'=>'<script>alert(1)</script>']);
        $service = app(PaymentRenewalAnalysisService::class);
        $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_per_page'=>20,'detail_page'=>2]));
        self::assertSame(48, $detail['pagination']['total']);
        self::assertCount(20, $detail['rows']);
        self::assertEquals(960, $detail['summary']['revenue']);
        self::assertSame(21, $detail['pagination']['from']);
        $last = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_page'=>100]));
        self::assertSame(3, $last['pagination']['current_page']);
        self::assertCount(8, $last['rows']);
        $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_keyword'=>'<script>']));
        $html = view('portals.payment.renewal-order-details', compact('detail'))->render();
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('data-renewal-detail-filter', $html);
        self::assertStringContainsString('data-renewal-detail-fragment', $html);
        self::assertStringNotContainsString('payment.renewal_details.', $html);
        $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_kind'=>'refunds']));
        $html = view('portals.payment.renewal-order-details', compact('detail'))->render();
        self::assertStringContainsString('查看退款记录', $html);
        self::assertStringContainsString('测试退款', $html);
        $detail = $service->initialOrderDetails($this->filters(), $this->detailFilters(['detail_keyword'=>'not-found']));
        self::assertStringContainsString('当前筛选条件下没有订单', view('portals.payment.renewal-order-details', compact('detail'))->render());
    }

    public function test_detail_request_validation_rejects_invalid_scope_and_unbounded_pages(): void
    {
        $method = new \ReflectionMethod(PaymentPortalController::class,'renewalOrderDetailFilters');
        $controller = (new \ReflectionClass(PaymentPortalController::class))->newInstanceWithoutConstructor();
        foreach ([
            ['detail_group'=>'paypal'], ['detail_kind'=>'invalid'], ['detail_purchase'=>'invalid'],
            ['detail_per_page'=>10000], ['detail_delivery'=>'invalid'], ['detail_page'=>0], ['detail_keyword'=>str_repeat('a',101)],
            ['detail_from'=>'2026-11-02','detail_to'=>'2026-11-01'],
        ] as $invalid) {
            try {
                $method->invoke($controller, Request::create('/','GET',$this->detailFilters($invalid)));
                self::fail('Invalid detail filters accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
        }
        $valid = $method->invoke($controller, Request::create('/','GET',$this->detailFilters(['detail_per_page'=>50])));
        self::assertSame(50,$valid['detail_per_page']);
    }

    public function test_refunds_include_non_subscription_first_orders_and_all_channel_totals_reconcile(): void
    {
        $data = app(PaymentRenewalAnalysisService::class)->dashboard($this->filters());
        $groups = $data['initial_refunds_by_type'];
        self::assertSame(3, $groups['total']['all']['orders']);
        self::assertSame(1, $groups['total']['subscription']['orders']);
        self::assertSame(2, $groups['total']['non_subscription']['orders']);
        self::assertEquals(15, $groups['total']['all']['refund_amount']);
        foreach (['orders', 'revenue', 'refund_order_count', 'refund_amount'] as $metric) {
            self::assertEquals($groups['total']['all'][$metric], $groups['paypal']['all'][$metric] + $groups['credit_card']['all'][$metric]);
            self::assertEquals($groups['total']['all'][$metric], $groups['total']['subscription'][$metric] + $groups['total']['non_subscription'][$metric]);
        }
        self::assertEquals(66.67, $groups['total']['all']['refund_count_rate']);
    }

    public function test_stage_channel_denominators_use_each_period_actual_channel_and_no_base_is_null(): void
    {
        $data = app(PaymentRenewalAnalysisService::class)->dashboard($this->filters());
        $stage = $data['stages'][0];
        self::assertSame(2, $stage['previous_orders']);
        self::assertSame(2, $stage['orders']);
        self::assertSame(1, $stage['by_channel']['paypal']['previous_orders']);
        self::assertSame(0, $stage['by_channel']['paypal']['orders']);
        self::assertEquals(200, $stage['by_channel']['credit_card']['rate']);
        $data = app(PaymentRenewalAnalysisService::class)->dashboard($this->filters(['renewal_date_from' => '2026-11-02', 'renewal_date_to' => '2026-11-02']));
        self::assertSame(1, $data['stages'][0]['by_channel']['paypal']['orders']);
        self::assertNull($data['stages'][0]['by_channel']['paypal']['rate']);
    }

    public function test_modules_have_independent_period_timezone_store_and_stage_filters(): void
    {
        $service = app(PaymentRenewalAnalysisService::class);
        $original = $service->dashboard($this->filters());
        $changed = $service->dashboard($this->filters(['initial_store' => 'Other', 'initial_timezone' => '-05:00', 'initial_date_from' => '2026-10-31', 'initial_date_to' => '2026-11-02']));
        self::assertSame($original['stages'], $changed['stages']);
        self::assertSame(1, $changed['initial_refunds']['total']['orders']);
        $changed = $service->dashboard($this->filters(['renewal_store' => 'Other', 'renewal_date_to' => '2026-11-03', 'renewal_timezone' => '-05:00', 'stage' => 'renewal_9']));
        self::assertSame($original['initial_refunds_by_type'], $changed['initial_refunds_by_type']);
        self::assertSame([], $changed['stages']);
    }

    public function test_default_dates_cover_seven_days_in_each_timezone_and_explicit_dates_are_preserved(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-18 02:00:00','UTC'));
        try {
            $method = new \ReflectionMethod(PaymentPortalController::class,'renewalAnalysisFilters');
            $controller = (new \ReflectionClass(PaymentPortalController::class))->newInstanceWithoutConstructor();
            $filters = $method->invoke($controller, Request::create('/','GET',[
                'initial_timezone'=>'+08:00','renewal_timezone'=>'-05:00',
            ]));
            self::assertSame('2026-11-12',$filters['initial_date_from']);
            self::assertSame('2026-11-18',$filters['initial_date_to']);
            self::assertSame('2026-11-11',$filters['renewal_date_from']);
            self::assertSame('2026-11-17',$filters['renewal_date_to']);
            $moduleMethod = new \ReflectionMethod(PaymentRenewalAnalysisService::class,'moduleFilters');
            foreach (['initial'=>'+08:00','renewal'=>'-05:00'] as $module=>$timezone) {
                $moduleFilters = $moduleMethod->invoke(app(PaymentRenewalAnalysisService::class),[$module.'_timezone'=>$timezone],$module);
                self::assertSame($filters[$module.'_date_from'],$moduleFilters['date_from']);
                self::assertSame($filters[$module.'_date_to'],$moduleFilters['date_to']);
            }
            $explicit = $method->invoke($controller, Request::create('/','GET',$this->filters(['stage_page'=>2])));
            self::assertSame('2026-11-01',$explicit['initial_date_from']);
            self::assertSame('2026-11-01',$explicit['renewal_date_to']);
            self::assertSame(2,$explicit['stage_page']);
            // Reset links omit only their own module dates; the other module remains intact.
            $resetInitial = $method->invoke($controller, Request::create('/','GET',[
                'renewal_date_from'=>'2026-09-01','renewal_date_to'=>'2026-09-30',
            ]));
            self::assertSame('2026-11-12',$resetInitial['initial_date_from']);
            self::assertSame('2026-09-01',$resetInitial['renewal_date_from']);
            self::assertSame('2026-09-30',$resetInitial['renewal_date_to']);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function test_controller_ignores_legacy_channel_and_stores_and_rejects_reversed_module_dates(): void
    {
        $method = new \ReflectionMethod(PaymentPortalController::class, 'renewalAnalysisFilters');
        $controller = (new \ReflectionClass(PaymentPortalController::class))->newInstanceWithoutConstructor();
        $filters = $method->invoke($controller, Request::create('/', 'GET', $this->filters(['store' => 'Other'])));
        self::assertArrayNotHasKey('channel', $filters);
        self::assertArrayNotHasKey('store', $filters);
        self::assertArrayNotHasKey('initial_store', $filters);
        self::assertArrayNotHasKey('renewal_store', $filters);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $method->invoke($controller, Request::create('/', 'GET', $this->filters(['initial_date_to' => '2026-10-01'])));
    }

    public function test_renewal_pagination_retains_first_purchase_totals(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->order(30 + $i, sprintf('2026-11-%02d 12:00:00', $i + 3), '订阅复购', 'paypal', '1');
        }
        $filters = $this->filters(['renewal_date_to' => '2026-11-30']);
        $pageOne = app(PaymentRenewalAnalysisService::class)->dashboard($filters);
        $pageTwo = app(PaymentRenewalAnalysisService::class)->dashboard(array_merge($filters, ['stage_page' => 2]));
        self::assertCount(10, $pageOne['stages']);
        self::assertSame(2, $pageTwo['stage_pagination']['current_page']);
        self::assertGreaterThan(10, $pageTwo['stages'][0]['number']);
        self::assertSame($pageOne['initial_refunds_by_type'], $pageTwo['initial_refunds_by_type']);
    }

    public function test_timezone_changes_only_own_module_at_day_boundary(): void
    {
        $this->order(20, '2026-11-01 18:30:00', '无订阅', 'credit_card');
        $service = app(PaymentRenewalAnalysisService::class);
        $china = $service->dashboard($this->filters());
        $western = $service->dashboard($this->filters(['initial_timezone' => '-05:00']));
        self::assertSame(3, $china['initial_refunds']['total']['orders']);
        self::assertSame(4, $western['initial_refunds']['total']['orders']);
        self::assertSame($china['stages'], $western['stages']);
    }

    public function test_page_renders_two_independent_forms_and_refund_types_without_channel_or_store_filters(): void
    {
        $dashboard = app(PaymentRenewalAnalysisService::class)->dashboard(array_diff_key($this->filters(), [
            'initial_store' => true, 'renewal_store' => true,
        ]));
        $source = str_replace("@extends('portal.layout')", '', file_get_contents(resource_path('views/portals/payment/renewal-analysis.blade.php')));
        $html = \Illuminate\Support\Facades\Blade::render($source.'@yield("content") @stack("scripts")', ['dashboard' => $dashboard, 'errors' => new \Illuminate\Support\ViewErrorBag()]);
        self::assertSame(2,substr_count($html,'data-renewal-export-url='));
        self::assertStringContainsString('data-renewal-export-feedback',$html);
        self::assertStringContainsString('正在导出…',$html);
        self::assertStringContainsString('data-renewal-module="initial"', $html);
        self::assertStringContainsString('data-renewal-module="renewal"', $html);
        self::assertStringNotContainsString('name="channel"', $html);
        self::assertStringContainsString('非订阅首购', $html);
        self::assertStringContainsString('data-payment-method="paypal:ap"', $html);
        self::assertStringContainsString('data-payment-method="cc"', $html);
        self::assertStringContainsString('payment-stage-start', $html);
        self::assertStringContainsString('payment-method-rate-grid', $html);
        self::assertStringContainsString('支付方式', $html);
        self::assertSame(36, substr_count($html,'data-renewal-detail-open'));
        self::assertStringContainsString('data-renewal-detail-content', $html);
        self::assertStringContainsString('分母订单明细', $html);
        self::assertStringContainsString('退款订单明细', $html);
        self::assertStringNotContainsString('data-payment-method="unknown"', $html);
        preg_match_all('/class="payment-method-rate" data-payment-method="([^"]+)"/', $html, $methods);
        self::assertSame(['all','pp','paypal:ap','gp','apple_pay:ap','cc'], $methods[1]);
        foreach (['PayPal（PP）','PayPal（AP）','PayPal（GP）','苹果支付（AP）','信用卡（CC）','AP（全部支付类型）'] as $name) self::assertStringContainsString($name, $html);
        self::assertStringNotContainsString('<th>渠道</th>', $html);
        self::assertStringNotContainsString('>PayPal</', $html);
        self::assertStringNotContainsString('>信用卡</', $html);
        self::assertStringNotContainsString('payment.renewal_two_sections.', $html);
        self::assertStringContainsString('2 ÷ 2 × 100%', $html);
        self::assertStringNotContainsString('name="initial_store"', $html);
        self::assertStringNotContainsString('name="renewal_store"', $html);
    }

    public function test_initial_order_values_reuse_first_totals_and_aggregate_all_renewal_stages_once(): void
    {
        $this->order(620, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'Values', ['paid_amount_usd' => 24]);
        $this->order(621, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'Values', ['paid_amount_usd' => 36]);
        $this->order(622, '2026-11-01 12:00:00', '订阅首次购买', 'paypal', '', 'Values', ['paid_amount_usd' => 60]);
        $this->order(623, '2026-11-01 12:00:00', '订阅复购1次', 'paypal', '620', 'Values', ['paid_amount_usd' => 20]);
        $this->order(624, '2026-11-01 12:00:00', '订阅复购4次', 'credit_card', '', 'Values', ['paid_amount_usd' => 50]);
        $this->order(625, '2026-11-01 12:00:00', '订阅复购2次', 'credit_card', '620', 'Values', ['operator_name' => '刷单']);
        $this->order(626, '2026-11-02 12:00:00', '订阅复购5次', 'credit_card', '620', 'Values');
        $filters = $this->filters(['initial_store' => 'Values', 'renewal_date_from' => '2026-11-02', 'renewal_date_to' => '2026-11-02']);
        $service = app(PaymentRenewalAnalysisService::class);

        DB::enableQueryLog();
        $dashboard = $service->dashboard($filters, 'initial');
        $queries = DB::getQueryLog();
        $aggregates = array_filter($queries, static fn ($query) => str_contains($query['query'], 'SUM(paid_amount_usd)'));
        self::assertCount(1, $aggregates);
        DB::flushQueryLog();
        self::assertSame($dashboard['initial_order_values'], $service->dashboard($filters, 'initial')['initial_order_values']);
        self::assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        self::assertEquals([
            'non_subscription' => ['orders' => 2, 'revenue' => 60, 'average' => 30],
            'subscription' => ['orders' => 1, 'revenue' => 60, 'average' => 60],
            'renewal' => ['orders' => 2, 'revenue' => 70, 'average' => 35],
        ], $dashboard['initial_order_values']);
        $empty = $service->dashboard([...$filters, 'initial_store' => 'Empty'], 'initial');
        self::assertSame([null, null, null], array_column($empty['initial_order_values'], 'average'));
    }

    public function test_first_request_and_fragments_only_query_the_requested_section(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $portal = new \App\Models\Portal(['code' => 'ppay', 'name' => 'Payment']);
        $portal->setRelation('menus', collect());
        $user = \Mockery::mock(\App\Models\AdminUser::class)->makePartial();
        $user->name = 'Payment tester';
        $user->shouldReceive('isAdministrator')->andReturn(true);
        $this->mock(\App\Portal\Http\Controllers\PortalEntryController::class)
            ->shouldReceive('portalContext')->andReturn(['portal' => $portal, 'user' => $user]);
        $this->mock(\App\Services\AdminWatermarkService::class)->shouldReceive('scriptForAdministrator')->andReturnNull();
        $this->mock(\App\Services\SystemSettingService::class)->shouldReceive('footer')
            ->andReturn(['copyright_text' => '', 'contact_information' => '']);
        $url = static fn (array $params = []) => route('payment.renewal-analysis.index', array_merge([
            'initial_date_from' => '2026-11-01', 'initial_date_to' => '2026-11-01',
            'renewal_date_from' => '2026-11-01', 'renewal_date_to' => '2026-11-01',
        ], $params));

        DB::enableQueryLog();
        $this->get($url(['initial_store' => 'Test', 'renewal_store' => 'Test']))->assertOk()
            ->assertSee('payment-renewal-initial-placeholder', false)
            ->assertSee('payment-renewal-skeleton', false)
            ->assertDontSee('data-renewal-section="initial"', false)
            ->assertDontSee('data-renewal-section="renewal"', false);
        $queries = array_column(DB::getQueryLog(), 'query');
        self::assertStringNotContainsString('logistics_orders', implode("\n", $queries));
        DB::flushQueryLog();

        $this->get($url(['section' => 'renewal', 'renewal_store' => 'Other']))->assertOk()
            ->assertSee('data-renewal-section="renewal"', false)
            ->assertDontSee('data-renewal-section="initial"', false)
            ->assertSee('2 ÷ 2 × 100%');
        $queries = json_encode(DB::getQueryLog(), JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('logistics_order_payment_references', $queries);
        self::assertStringNotContainsString('无订阅', $queries);
        DB::disableQueryLog();

        $this->get($url(['section' => 'initial', 'initial_store' => 'Test']))->assertOk()
            ->assertViewHas('dashboard', fn (array $data) => $data['initial_refunds']['total']['orders'] === 4)
            ->assertSee('data-renewal-section="initial"', false)
            ->assertDontSee('data-renewal-placeholder', false)
            ->assertDontSee('data-renewal-section="renewal"', false);
        $this->get($url(['load_initial' => 1]))->assertOk()
            ->assertSee('data-renewal-section="initial"', false)
            ->assertDontSee('data-renewal-section="renewal"', false);
        $this->get($url(['load_renewal' => 1]))->assertOk()
            ->assertSee('data-renewal-section="initial"', false)
            ->assertSee('data-renewal-section="renewal"', false);
        $choices = ['initial_methods'=>['pp','ap'],'initial_merchants'=>['2','1'],
            'renewal_methods'=>['cc'],'load_renewal'=>1];
        $this->get($url($choices))->assertOk()
            ->assertSee('name="initial_methods[]" multiple', false)
            ->assertSee('name="renewal_merchants[]" multiple', false)
            ->assertSee('M-B · b@example.com（已停用）')
            ->assertViewHas('dashboard', fn ($data) => $data['filters']['initial_merchants'] === ['1','2']
                && $data['initial_refunds']['total']['orders'] === 1 && $data['stages'][0]['orders'] === 2);
        $this->get($url([...$choices,'section'=>'initial']))->assertOk()
            ->assertDontSee('data-payment-method="cc"', false)
            ->assertSee('data-payment-method="pp"', false);
        $this->getJson($url(['initial_methods'=>['bad']]))->assertUnprocessable();
        $this->getJson($url(['renewal_merchants'=>['999']]))->assertUnprocessable();
        $this->getJson($url(['initial_methods'=>['cc'],'initial_merchants'=>['1']]))->assertUnprocessable();
        $this->getJson($url(['renewal_methods'=>['apple_pay:ap','cc'],'renewal_merchants'=>['1']]))
            ->assertUnprocessable()->assertJsonValidationErrors('renewal_merchants');
        $this->get($url(['section'=>'initial','initial_methods'=>PaymentRenewalAnalysisService::METHODS]))->assertOk();
        $this->get($url(['section'=>'initial','initial_methods'=>['ap'],'initial_merchants'=>['1']]))->assertOk()
            ->assertSee('data-payment-method="paypal:ap"', false)->assertDontSee('data-payment-method="apple_pay:ap"', false);
    }

    public function test_bill_and_email_are_searchable_and_export_covers_all_filtered_rows_as_literal_text(): void
    {
        $longBill = '00009549574570768548249622';
        for ($i=0;$i<45;$i++) $this->order(200+$i,'2026-11-01 13:00:00','无订阅','credit_card','', 'Test', [
            'bill_number'=>$i === 44 ? $longBill : ($i === 43 ? '=1+1' : 'BILL-'.$i),
            'buyer_email'=>'buyer'.$i.'@example.com',
        ]);
        $service = app(PaymentRenewalAnalysisService::class);
        foreach ([$longBill,'BUYER44@EXAMPLE.COM'] as $keyword) {
            $detail = $service->initialOrderDetails($this->filters(),$this->detailFilters(['detail_keyword'=>$keyword]));
            self::assertSame([244],array_column($detail['rows'],'erp_order_id'));
            self::assertSame($longBill,$detail['rows'][0]['bill_number']);
            self::assertSame('buyer44@example.com',$detail['rows'][0]['buyer_email']);
            $html = view('portals.payment.renewal-order-details',compact('detail'))->render();
            self::assertStringContainsString('主账单号',$html);
            self::assertStringContainsString('客户邮箱',$html);
            self::assertStringContainsString('data-renewal-detail-export',$html);
            self::assertStringContainsString('buyer44@example.com',$html);
        }
        $filter = $this->detailFilters(['detail_group'=>'method_cc','detail_purchase'=>'non_subscription','detail_page'=>2]);
        self::assertCount(20,$service->initialOrderDetails($this->filters(),$filter)['rows']);
        foreach ([$filter, [...$filter,'detail_keyword'=>'buyer44@'], [...$filter,'detail_keyword'=>'nothing-matches']] as $index=>$exportFilters) {
            $expected = $service->initialOrderDetails($this->filters(),$exportFilters,false);
            $response = app(PaymentRenewalAnalysisExportService::class)->downloadOrderDetails($this->filters(),$exportFilters);
            ob_start(); $response->sendContent(); $bytes=ob_get_clean();
            $path = tempnam(sys_get_temp_dir(),'renewal-details-export-');
            try {
                file_put_contents($path,$bytes);
                $book = IOFactory::load($path);
                self::assertSame(2,$book->getSheetCount());
                $sheet=$book->getSheet(0);
                self::assertSame(count($expected['rows'])+1,$sheet->getHighestRow());
                self::assertSame('主账单号', $this->exportedValue($sheet,'E1'));
                self::assertSame('客户邮箱', $this->exportedValue($sheet,'I1'));
                if ($index === 0) {
                    self::assertSame(48,$sheet->getHighestRow());
                    self::assertSame($longBill, $this->exportedValue($sheet,'E2'));
                    self::assertContains($sheet->getCell('E2')->getDataType(),['s','inlineStr']);
                    self::assertSame('=1+1', $this->exportedValue($sheet,'E3'));
                    self::assertContains($sheet->getCell('E3')->getDataType(),['s','inlineStr']);
                    self::assertSame('buyer44@example.com', $this->exportedValue($sheet,'I2'));
                    self::assertSame('UTC+08:00',$this->exportedValue($book->getSheet(1),'B3'));
                }
                $book->disconnectWorksheets();
            } finally { unlink($path); }
        }
    }

    public function test_main_export_includes_multiline_event_times_in_each_module_timezone(): void
    {
        DB::table('logistics_paypal_refunds')->where('logistics_order_id',5)->update(['refunded_at'=>'2026-11-02 03:00:00']);
        DB::table('logistics_paypal_refunds')->insert(['logistics_order_id'=>5,'refund_amount_usd'=>2,'refunded_at'=>'2026-11-03 23:00:00']);
        DB::table('logistics_paypal_disputes')->insert([
            ['logistics_order_id'=>3,'dispute_amount_usd'=>6,'dispute_created_at'=>'2026-11-04 04:00:00'],
            ['logistics_order_id'=>3,'dispute_amount_usd'=>6,'dispute_created_at'=>'2026-11-05 20:00:00'],
        ]);
        DB::table('logistics_orders')->where('id',5)->update(['bill_number'=>'00009549574570768548249622','buyer_email'=>'buyer@example.com']);
        DB::table('logistics_orders')->where('id',3)->update(['bill_number'=>'=1+1','buyer_email'=>null]);
        $response = app(PaymentRenewalAnalysisExportService::class)->download($this->filters(['initial_timezone'=>'-05:00']));
        ob_start(); $response->sendContent(); $bytes=ob_get_clean();
        $path=tempnam(sys_get_temp_dir(),'renewal-event-times-');
        try {
            file_put_contents($path,$bytes);
            $book=IOFactory::load($path);
            $sheet=$book->getSheet(3);
            self::assertSame('退款时间', $this->exportedValue($sheet,'R1'));
            self::assertSame('争议时间', $this->exportedValue($sheet,'U1'));
            self::assertSame('时间所属时区', $this->exportedValue($sheet,'W1'));
            self::assertSame('主账单号', $this->exportedValue($sheet,'I1'));
            self::assertSame('客户邮箱', $this->exportedValue($sheet,'M1'));
            $matched=[];
            for ($r=2;$r<=$sheet->getHighestRow();$r++) {
                $id=(string) $this->exportedValue($sheet,'E'.$r);
                if ($id==='5') {
                    self::assertSame('00009549574570768548249622', $this->exportedValue($sheet,'I'.$r));
                    self::assertContains($sheet->getCell('I'.$r)->getDataType(),['s','inlineStr']);
                    self::assertSame('buyer@example.com', $this->exportedValue($sheet,'M'.$r));
                    self::assertSame("2026-11-01 22:00:00\n2026-11-03 18:00:00", $this->exportedValue($sheet,'R'.$r));
                    self::assertNull( $this->exportedValue($sheet,'U'.$r));
                    self::assertSame('UTC-05:00', $this->exportedValue($sheet,'W'.$r));
                    self::assertTrue($sheet->getStyle('R'.$r)->getAlignment()->getWrapText());
                    $matched[]=$id;
                } elseif ($id==='3') {
                    self::assertSame('=1+1', $this->exportedValue($sheet,'I'.$r));
                    self::assertContains($sheet->getCell('I'.$r)->getDataType(),['s','inlineStr']);
                    self::assertNull( $this->exportedValue($sheet,'M'.$r));
                    self::assertSame("2026-11-04 12:00:00\n2026-11-06 04:00:00", $this->exportedValue($sheet,'U'.$r));
                    self::assertNull( $this->exportedValue($sheet,'R'.$r));
                    self::assertSame('UTC+08:00', $this->exportedValue($sheet,'W'.$r));
                    $matched[]=$id;
                } elseif ($id==='6') {
                    // A refund with no event timestamp remains blank; never invent a payment-time substitute.
                    self::assertNull( $this->exportedValue($sheet,'R'.$r));
                    $matched[]=$id;
                }
            }
            sort($matched);
            self::assertSame(['3','5','6'],$matched);
            $book->disconnectWorksheets();
        } finally { unlink($path); }
    }

    public function test_ap_workbook_and_detail_export_keep_typed_and_unidentified_payments_distinct(): void
    {
        foreach ([801=>'paypal', 802=>'apple_pay', 803=>null] as $id=>$type) {
            $this->order($id, '2026-11-01 12:00:00', '无订阅', 'credit_card', '', 'AP', [
                'payment_method'=>'AP', 'payment_type'=>$type,
            ]);
        }
        $filters = $this->filters(['initial_store'=>'AP','initial_methods'=>['ap','paypal:ap'],'renewal_store'=>'AP']);
        $detail = $this->detailFilters(['detail_group'=>'method_apple_pay:ap','detail_method'=>'ap']);
        $export = app(PaymentRenewalAnalysisExportService::class);
        foreach ([$export->download($filters), $export->downloadOrderDetails($filters, $detail)] as $index=>$response) {
            ob_start();
            $response->sendContent();
            $path = tempnam(sys_get_temp_dir(), 'ppay-ap-');
            try {
                file_put_contents($path, ob_get_clean());
                $book = IOFactory::load($path);
                if ($index === 0) {
                    $sheet = $book->getSheet(3);
                    self::assertSame(4, $sheet->getHighestRow());
                    $rows = [];
                    for ($r=2; $r<=4; $r++) {
                        $rows[$this->exportedValue($sheet, 'E'.$r)] = [
                            $this->exportedValue($sheet, 'C'.$r), $this->exportedValue($sheet, 'V'.$r),
                        ];
                    }
                    self::assertSame(['PayPal','PayPal（AP）'], $rows[801]);
                    self::assertSame(['苹果支付','苹果支付（AP）'], $rows[802]);
                    self::assertSame([__('payment.renewal_two_sections.unknown'),'AP（支付类型未识别）'], $rows[803]);
                } else {
                    $sheet = $book->getSheet(0);
                    self::assertSame(2, $sheet->getHighestRow());
                    self::assertSame('802', $this->exportedValue($sheet, 'A2'));
                    self::assertSame('苹果支付（AP）', $this->exportedValue($sheet, 'K2'));
                }
                $book->disconnectWorksheets();
            } finally { unlink($path); }
        }
    }

    public function test_workbook_uses_each_sections_merchant_and_method_scope_and_keeps_only_matching_detail_rows(): void
    {
        $this->order(902, '2026-11-01 14:00:00', '无订阅', 'paypal', '', 'Test', [
            'payment_method'=>'ap', 'paypal_account_id'=>2,
        ]);
        $filters = $this->filters(['initial_methods'=>['ap','pp'], 'initial_merchants'=>['2'],
            'renewal_methods'=>['pp'], 'renewal_merchants'=>['1'],
            'renewal_date_from'=>'2026-11-02','renewal_date_to'=>'2026-11-02']);
        $export = app(PaymentRenewalAnalysisExportService::class);
        foreach ([$export->download($filters), $export->downloadOrderDetails($filters, $this->detailFilters())] as $i=>$response) {
            ob_start();
            $response->sendContent();
            $path = tempnam(sys_get_temp_dir(), 'ppay-scope-');
            try {
                file_put_contents($path, ob_get_clean());
                $book = IOFactory::load($path);
                if ($i === 0) {
                    self::assertStringContainsString('M-B', $this->exportedValue($book->getSheet(0), 'B9'));
                    self::assertStringContainsString('M-B', $this->exportedValue($book->getSheet(1), 'B5'));
                    self::assertStringContainsString('M-A', $this->exportedValue($book->getSheet(2), 'B7'));
                    self::assertSame('PayPal（PP）', $this->exportedValue($book->getSheet(2), 'B10'));
                    self::assertSame(10, $book->getSheet(2)->getHighestRow());
                    self::assertSame(3, $book->getSheet(3)->getHighestRow());
                    self::assertSame('902', $this->exportedValue($book->getSheet(3), 'E2'));
                    self::assertSame('11', $this->exportedValue($book->getSheet(3), 'E3'));
                } else {
                    self::assertSame(2, $book->getSheet(0)->getHighestRow());
                    self::assertSame('902', $this->exportedValue($book->getSheet(0), 'A2'));
                    self::assertStringContainsString('M-B', $this->exportedValue($book->getSheet(1), 'B10'));
                }
                $book->disconnectWorksheets();
            } finally {
                unlink($path);
            }
        }
    }

    public function test_export_contains_nine_refund_rows_channel_stage_rows_and_both_timezones(): void
    {
        $response = app(PaymentRenewalAnalysisExportService::class)->download($this->filters(['initial_timezone' => '-05:00']));
        ob_start(); $response->sendContent(); $bytes = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'renewal-check-');
        try {
            file_put_contents($path, $bytes);
            $book = IOFactory::load($path);
            self::assertSame(4, $book->getSheetCount());
            self::assertSame('UTC-05:00', $this->exportedValue($book->getSheet(0),'B1'));
            self::assertSame(23, $book->getSheet(1)->getHighestRow());
            self::assertSame('支付方式', $this->exportedValue($book->getSheet(1),'A5'));
            self::assertSame('PayPal（PP）', $this->exportedValue($book->getSheet(1),'A9'));
            self::assertSame('UTC+08:00', $this->exportedValue($book->getSheet(2),'B1'));
            self::assertSame('总体', $this->exportedValue($book->getSheet(2),'B7'));
            self::assertSame('PayPal（PP）', $this->exportedValue($book->getSheet(2),'B8'));
            self::assertSame('PayPal（AP）', $this->exportedValue($book->getSheet(2),'B9'));
            self::assertSame('PayPal（GP）', $this->exportedValue($book->getSheet(2),'B10'));
            self::assertSame('苹果支付（AP）', $this->exportedValue($book->getSheet(2),'B11'));
            self::assertSame('信用卡（CC）', $this->exportedValue($book->getSheet(2),'B12'));
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
    }
}
