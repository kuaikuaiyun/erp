<?php

namespace App\Portals\ProductRequests;

use App\Models\ProductRequest;
use App\Models\ProductRequestAttachment;
use App\Models\ProductRequestLinkSku;
use Illuminate\Support\Facades\Storage;

final class ProductImageFallback
{
    public static function forLink(ProductRequestLinkSku $link): ?string
    {
        // 同一采购链接可能包含不同商品，缺少 PCL 时不能按链接猜测归属。
        if (filled($link->supplier_url_hash) && filled($link->pcl_product_no)) {
            $requests = ProductRequest::query()
                ->where('supplier_url_hash', $link->supplier_url_hash)
                ->where('pcl_product_no', $link->pcl_product_no)
                ->select('id');
            $paths = ProductRequestAttachment::query()
                ->whereIn('product_request_id', $requests)
                ->where('disk', 'local')
                ->whereIn('stage', [ProductRequestAttachment::STAGE_OPERATION, ProductRequestAttachment::STAGE_PROCUREMENT])
                ->orderByRaw('CASE WHEN stage = ? THEN 0 ELSE 1 END', [ProductRequestAttachment::STAGE_OPERATION])
                ->orderByDesc('product_request_id')->orderBy('sort')->orderBy('id')
                ->pluck('path');
            foreach ($paths as $path) {
                if (self::usable($path)) {
                    return $path;
                }
            }
        }

        foreach ((array) $link->images as $path) {
            if (is_string($path) && self::usable($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function forRequest(ProductRequest $request): ?string
    {
        $paths = $request->attachments()->where('disk', 'local')
            ->where('stage', ProductRequestAttachment::STAGE_PROCUREMENT)->pluck('path');

        return $paths->first(fn ($path) => self::usable($path));
    }

    public static function usable(?string $path): bool
    {
        if (blank($path)) {
            return false;
        }
        $file = Storage::disk('local')->path($path);

        return is_file($file) && is_readable($file) && @getimagesize($file) !== false;
    }
}
