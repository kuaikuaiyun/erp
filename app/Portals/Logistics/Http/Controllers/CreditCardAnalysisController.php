<?php

namespace App\Portals\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantDomainStore;
use App\Models\LogisticsCreditCardRefund;
use App\Models\LogisticsCreditCardRefundOperation;
use App\Models\LogisticsOrder;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Logistics\CreditCardAnalysisService;
use App\Portals\Logistics\CreditCardAnalysisExportService;
use App\Portals\Logistics\LogisticsCreditCardRefundReason;
use App\Portals\Logistics\LogisticsPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class CreditCardAnalysisController extends Controller
{
    protected const PAYMENT_TYPE = LogisticsCreditCardRefund::CREDIT_CARD;
    protected const ROUTE_PREFIX = 'logistics.credit-card-analysis';
    protected const TITLE_KEY = 'credit_card_analysis';

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly LogisticsPortalService $logistics,
        private readonly CreditCardAnalysisService $analysis,
        private readonly CreditCardAnalysisExportService $exports,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $filters = $this->analysis->filters($request);
        $showGatewayOrderId = static::PAYMENT_TYPE === LogisticsCreditCardRefund::APPLE_PAY;
        $records = $this->analysis->query($filters, static::PAYMENT_TYPE)->with(CreditCardAnalysisService::RELATIONS)
            ->with('order', function ($order) use ($showGatewayOrderId): void {
                $order->select(explode(',', CreditCardAnalysisService::ORDER_COLUMNS))
                    ->addSelect('manual_delivery_marked_at')->withExists('manualDeliveryCancellations as manual_delivery_was_cancelled');
                if ($showGatewayOrderId) {
                    $order->addSelect('bill_number', 'payment_gateway_order_id')
                        ->with('paymentReferences:id,logistics_order_id,reference_number,reference_type,gateway_order_id');
                }
            })
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($filters['per_page'])->withQueryString();
        $context['portal']->loadMissing('menus');
        $refunds = LogisticsCreditCardRefund::query()->forAnalysisPaymentType(static::PAYMENT_TYPE);
        $orderIds = (clone $refunds)->select('logistics_order_id');
        $allowed = LogisticsCreditCardRefundReason::allowed();
        if (static::PAYMENT_TYPE === LogisticsCreditCardRefund::CREDIT_CARD) {
            $allowed = array_diff($allowed, [LogisticsCreditCardRefundReason::APPLE_PAY_FRAUD_NOTIFICATION]);
        }
        $reasons = array_values(array_unique([...$allowed, ...(clone $refunds)
            ->whereNotNull('refund_reason')->where('refund_reason','!=','')->distinct()->pluck('refund_reason')->all()]));
        return view('portals.logistics.credit-card-analysis.index', [
            ...$context, 'records'=>$records, 'filters'=>$filters, 'analysis'=>$this->analysis,
            'routePrefix' => static::ROUTE_PREFIX,
            'pageLanguage' => static::TITLE_KEY,
            'pageTitle' => __(static::TITLE_KEY.'.title'),
            'pageSubtitle' => __(static::TITLE_KEY.'.subtitle'),
            'showGatewayOrderId' => $showGatewayOrderId,
            'stores'=>AssistantDomainStore::query()->whereIn('id',LogisticsOrder::query()
                ->whereIn('id', $orderIds)->select('assistant_domain_store_id'))
                ->orderBy('shop_name')->get(['id','shop_name','store_prefix']),
            'reasons'=>$reasons, 'categories'=>__('credit_card_analysis.categories'),
            'subscriptionTypes'=>LogisticsOrder::query()->whereIn('id', $orderIds)
                ->whereNotNull('subscription_type')->where('subscription_type','!=','')->distinct()->orderBy('subscription_type')->pluck('subscription_type'),
        ]);
    }

    public function handle(Request $request, LogisticsCreditCardRefund $refund): Response|RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $data = $request->validate([
            'subscription_cancelled'=>['nullable','in:yes,no'], 'add_on_cancelled'=>['nullable','in:yes,no'],
            'handling_status'=>['nullable','in:unchanged,handled,unhandled'],
            'note'=>['nullable','string','max:1000'], 'return_to'=>['nullable','string','max:4000'],
        ], [], [
            'subscription_cancelled'=>__('credit_card_analysis.fields.subscription_cancelled'),
            'add_on_cancelled'=>__('credit_card_analysis.fields.add_on_cancelled'),
            'handling_status'=>__('credit_card_analysis.fields.handling_status'),
            'note'=>__('credit_card_analysis.fields.note'), 'return_to'=>__('credit_card_analysis.fields.return_to'),
        ]);
        DB::connection($refund->getConnectionName())->transaction(function () use ($refund,$data,$context): void {
            $record = LogisticsCreditCardRefund::query()->forAnalysisPaymentType(static::PAYMENT_TYPE)
                ->lockForUpdate()->findOrFail($refund->getKey());
            $changes = [];
            foreach (['subscription_cancelled','add_on_cancelled'] as $key) if (($data[$key] ?? '') !== '' && ($data[$key] ?? null) !== null) $changes[$key] = $data[$key] === 'yes';
            if (($data['handling_status'] ?? 'unchanged') === 'handled') {
                if ($record->first_handled_at === null) $changes += ['first_handled_at'=>now(),'first_handled_by'=>$context['user']->getKey(),'first_handled_by_name'=>$context['user']->name];
            } elseif (($data['handling_status'] ?? 'unchanged') === 'unhandled') {
                $changes += ['first_handled_at'=>null,'first_handled_by'=>null,'first_handled_by_name'=>null];
            }
            if ($changes !== []) $record->forceFill($changes)->save();
            LogisticsCreditCardRefundOperation::query()->create([
                'logistics_credit_card_refund_id'=>$record->getKey(), 'operator_id'=>$context['user']->getKey(), 'operator_name'=>$context['user']->name,
                'action'=>'manual_handle', 'payload'=>[
                    'subscription_cancelled'=>$data['subscription_cancelled'] ?? null, 'add_on_cancelled'=>$data['add_on_cancelled'] ?? null,
                    'handling_status'=>$data['handling_status'] ?? 'unchanged',
                    'note'=>trim((string) ($data['note'] ?? '')) ?: null,
                ],
            ]);
        });
        $default = route(static::ROUTE_PREFIX.'.index');
        $returnTo = trim((string) ($data['return_to'] ?? ''));
        $candidate = parse_url($returnTo);
        $expected = parse_url($default);
        $safe = is_array($candidate) && !isset($candidate['user']) && !isset($candidate['pass'])
            && ($candidate['scheme'] ?? null) === ($expected['scheme'] ?? null)
            && ($candidate['host'] ?? null) === ($expected['host'] ?? null)
            && ($candidate['port'] ?? null) === ($expected['port'] ?? null)
            && ($candidate['path'] ?? null) === ($expected['path'] ?? null);
        return redirect()->to($safe ? $returnTo : $default)->with('success', __(static::TITLE_KEY.'.saved'));
    }

    public function destroy(Request $request, LogisticsCreditCardRefund $refund): Response|RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        DB::connection($refund->getConnectionName())->transaction(function () use ($refund): void {
            $record = LogisticsCreditCardRefund::query()->forAnalysisPaymentType(static::PAYMENT_TYPE)
                ->lockForUpdate()->findOrFail($refund->getKey());
            $record->operations()->delete();
            $record->delete();
        });

        return redirect()->route(static::ROUTE_PREFIX.'.index')->with('success', __(static::TITLE_KEY.'.deleted'));
    }

    public function export(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $data = $request->validate([
            'scope'=>['required','in:selected,filtered'], 'selected_ids'=>['required_if:scope,selected','array','min:1','max:100'],
            'selected_ids.*'=>['integer','distinct','min:1'],
        ], ['selected_ids.required_if'=>__('credit_card_analysis.validation.select_required')], [
            'scope'=>__('credit_card_analysis.export_scope'), 'selected_ids'=>__('credit_card_analysis.fields.selected_ids'),
            'selected_ids.*'=>__('credit_card_analysis.fields.selected_ids'),
        ]);
        $query = $this->analysis->query($this->analysis->filters($request), static::PAYMENT_TYPE);
        if ($data['scope'] === 'selected') $query->whereKey($data['selected_ids']);
        if (!(clone $query)->exists()) throw ValidationException::withMessages(['scope'=>__(static::TITLE_KEY.'.validation.scope_empty')]);
        return $this->exports->download($query, static::PAYMENT_TYPE);
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->logistics->assertLogisticsPortal($context['portal']);
        return $context;
    }
}
