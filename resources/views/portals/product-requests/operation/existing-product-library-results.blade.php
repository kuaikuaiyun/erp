    <div class="flt-card flt-records product-request-table-box" data-library-results>
        <div class="flt-toolbar"><div class="flt-selection"><strong>{{ $libraryTitle ?? '已有产品库' }}</strong><span class="flt-toolbar-divider"></span><span>共 {{ $links->total() }} 条记录</span></div><div class="flt-toolbar-actions"><span class="flt-btn" style="cursor:default"><i class="fa fa-lock"></i> 只读模式</span></div></div>
        <div class="flt-table-region"><div class="flt-table-scroll product-request-table-scroll"><table class="product-request-table product-request-link-sku-table"><thead><tr><th class="product-request-sticky-left product-request-image-cell">商品</th><th>商品名称</th><th>PCL 编号</th><th class="product-request-sku-cell">SKU</th><th>是否可跑</th><th>不可跑原因</th><th>1688 链接</th><th>创建时间</th><th class="product-request-sticky-right">操作</th></tr></thead><tbody>
        @forelse($links as $link)
            @php
                $imageUrl = null;
                if ($link->product_image) {
                    $imageUrl = route('product-requests.link-skus.product-image', $link);
                } elseif ($link->images) {
                    $imageUrl = route('product-requests.link-skus.image', [$link, 0]);
                }
                $version = $link->updated_at?->getTimestamp();
            @endphp
            <tr>
                <td class="product-request-sticky-left product-request-image-cell">
                    @if($imageUrl)
                        <img class="product-request-thumbnail" src="{{ $imageUrl }}?w=120&amp;v={{ $version }}"
                             width="46" height="46" loading="lazy" decoding="async" alt="商品图片"
                             data-product-request-image-preview data-product-request-image-url="{{ $imageUrl }}?v={{ $version }}"
                             data-product-request-image-alt="商品图片">
                    @else
                        暂无图片
                    @endif
                </td>
                <td class="product-request-name-cell" title="{{ $link->product_name }}">{{ filled($link->product_name) ? $link->product_name : '未填写' }}</td>
                <td>{{ filled($link->pcl_product_no) ? $link->pcl_product_no : '未填写' }}</td>
                <td class="product-request-sku-cell">@include('portals.product-requests.partials.sku-tags', ['skus' => $link->skus, 'empty' => '暂无 SKU'])</td><td>@if($link->is_runnable ?? true)<span class="label label-success">可跑</span>@else<span class="label label-danger">不可跑</span>@endif</td><td>@if(!($link->is_runnable ?? true))<span class="text-danger">{{ $link->not_runnable_reason_label }}</span>@else—@endif</td><td class="product-request-link-wrap">@if($link->supplier_url)<a href="{{ $link->supplier_url }}" target="_blank" rel="noopener" title="{{ $link->supplier_url }}">{{ $link->supplier_url }}</a>@else 未填写 @endif</td><td>{{ optional($link->created_at)->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td class="product-request-sticky-right product-request-actions"><button type="button" class="btn btn-info btn-xs product-request-action-button" data-product-request-modal-url="{{ route('product-requests.operation.existing-product-library.detail', $link) }}"><i class="fa fa-eye"></i> 查看详情</button></td></tr>
        @empty
            <tr><td colspan="9" class="product-request-empty">暂无数据</td></tr>
        @endforelse
        </tbody></table></div></div>
        @include('portals.product-requests.operation.existing-product-library-pagination', ['paginator' => $links])
    </div>
