<?php

namespace App\Portals\AliExpress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\LogisticsOrder;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\AliExpress\PurchaseService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PurchaseController extends Controller
{
    public function __construct(private PortalEntryController $entries, private PurchaseService $purchase) {}

    public function preview(Request $request, int $item): Response
    {
        if ($response = $this->authorizePurchase($request)) {
            return $response;
        }

        return response()->json($this->purchase->preview($item))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, int $item): Response
    {
        if ($response = $this->authorizePurchase($request)) {
            return $response;
        }

        $input = $request->validate($this->addressRules() + ['confirmation' => 'required|string|max:2000']);

        return response()->json(['orders' => $this->purchase->purchase($item, $input['confirmation'], $input['address'])]);
    }

    public function previewSource(Request $request, int $order, int $line): Response
    {
        if ($response = $this->authorizePurchase($request)) {
            return $response;
        }

        return response()->json($this->purchase->previewSource(LogisticsOrder::query()->findOrFail($order), $line))
            ->header('Cache-Control', 'no-store');
    }

    public function storeSource(Request $request, int $order, int $line): Response
    {
        if ($response = $this->authorizePurchase($request)) {
            return $response;
        }

        $input = $request->validate($this->addressRules() + ['confirmation' => 'required|string|max:2000']);
        return response()->json(['orders' => $this->purchase->purchaseSource(
            LogisticsOrder::query()->findOrFail($order), $line, $input['confirmation'], $input['address'],
        )]);
    }

    private function addressRules(): array
    {
        return [
            'address' => 'present|array:contact_person,mobile_no,country,province,city,address,address2,zip',
            'address.contact_person' => 'nullable|string|max:120',
            'address.mobile_no' => 'nullable|string|max:40',
            'address.country' => 'nullable|string|max:12',
            'address.province' => 'nullable|string|max:120',
            'address.city' => 'nullable|string|max:120',
            'address.address' => 'nullable|string|max:250',
            'address.address2' => 'nullable|string|max:250',
            'address.zip' => 'nullable|string|max:32',
        ];
    }

    private function authorizePurchase(Request $request): ?Response
    {
        $context = $this->entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        abort_unless($context['portal']->code === 'caigou', 404);
        abort_unless($context['portal']->menus->contains(fn ($menu) => $menu->code === 'aliexpress_procurement' && $menu->is_enabled), 403);
        app()->setLocale('zh-CN');

        return null;
    }
}
