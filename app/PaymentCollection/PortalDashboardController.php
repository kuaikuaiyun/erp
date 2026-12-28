<?php

namespace App\PaymentCollection;

use App\Models\DingTalkCompany;
use App\Models\PortalMenu;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class PortalDashboardController
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly DashboardData $data,
    ) {
    }

    public function index(Request $request): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $portal = $context['portal'];
        abort_unless($portal->code === $request->route('operation_project'), 404);
        abort_unless($portal->menus->contains(
            fn (PortalMenu $menu): bool => $menu->code === 'payment_dashboard' && $menu->is_enabled
        ), 403, __('payment_collection.portal.forbidden'));

        $input = $request->validate([
            'detail' => 'nullable|integer|min:1',
            'detail_project' => ['nullable', 'string', 'regex:/^[a-z0-9_-]{8,64}$/D'],
            'detail_start' => ['nullable', 'date_format:Y-m-d'],
            'detail_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:detail_start'],
        ]);
        $companyId = $context['user']->company_id;
        $company = DingTalkCompany::query()->assignable()->whereKey($companyId);
        $projectKeys = DB::table('payment_collection_portal_bindings')
            ->whereIn('company_id', $company->toBase()->select('id'))
            ->where('portal_code', $portal->code)
            ->select('project_key');

        if (isset($input['detail'])) {
            return new JsonResponse($this->data->details($input['detail'], $projectKeys), headers: [
                'Cache-Control' => 'private, no-store',
            ]);
        }
        if (isset($input['detail_project'], $input['detail_start'], $input['detail_end'])) {
            return new JsonResponse($this->data->rangeDetails(
                $input['detail_project'], $input['detail_start'], $input['detail_end'], $projectKeys
            ), headers: ['Cache-Control' => 'private, no-store']);
        }

        $dashboard = $this->data->overview($projectKeys);
        $emptyMessage = $company->exists() ? 'no_projects' : 'no_company';

        return response()->view('portals.payment-collection.dashboard', [
            ...$context,
            ...$dashboard,
            'endpoint' => route($request->route()->getName()),
            'emptyMessage' => __('payment_collection.portal.'.$emptyMessage),
        ])->header('Cache-Control', 'private, no-store');
    }
}
