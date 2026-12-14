<form method="post" action="{{ route($libraryRoutePrefix.'.publish', $product) }}" class="operation-ai-publish-form" data-publish-platform-label="{{ $platformLabel }}">
    @csrf
    <div class="operation-ai-publish-scroll">
    @if($platform === 'shopline')
        <div class="alert alert-info" style="margin-bottom:12px">
            <i class="fa fa-clock-o"></i>
            <strong>Shopline 上架耗时提示：</strong>
            系统会通过 Shopline 商品接口把图片和视频导入当前目标店铺，素材较多时可能需要等待一段时间。提交后请勿关闭弹窗、刷新或离开页面。
            <br><small>店铺 Token 需授权 <code>write_products</code>。</small>
        </div>
    @endif
    <div class="operation-ai-store-list">
        <div class="operation-ai-store-heading">
            <h5><i class="fa fa-shopping-bag"></i> 当前可上架店铺 <span class="badge" data-publish-store-result-count>{{ $stores->count() }}</span></h5>
            @if($stores->count() > 6)
                <div class="operation-ai-store-search">
                    <input type="search" placeholder="搜索店铺名、域名、归属人" data-publish-store-search>
                    <button type="button" data-publish-store-search-button aria-label="搜索店铺"><i class="fa fa-search"></i><span>搜索</span></button>
                </div>
            @endif
        </div>
        @if($stores->isNotEmpty())
        <div class="operation-ai-store-selection-tools">
            <span>已选择 <strong data-publish-store-selected-count>1</strong> / 6 个店铺</span>
            <div>
                <button type="button" data-publish-store-select-visible>全选当前结果</button>
                <button type="button" data-publish-store-clear>清空选择</button>
            </div>
        </div>
        @endif
        <div class="operation-ai-store-options" data-publish-store-options>
        @forelse($stores as $store)
            <label class="operation-ai-store-card" data-publish-store-card data-search-text="{{ mb_strtolower(implode(' ', array_filter([$store->shop_name, $store->domain, $store->site_builder, $store->ownerUser?->name, $store->ownerUser?->username, $store->user_name]))) }}">
                <input type="checkbox" name="store_ids[]" value="{{ $store->id }}" @checked($loop->first) data-publish-store-checkbox>
                <span>
                    <strong>{{ $store->shop_name }} <em class="label label-{{ $platform === 'shopline' ? 'warning' : 'success' }}">{{ $platformLabel }}</em></strong>
                    <small>域名：{{ $store->domain ?: '未填写' }}</small>
                    <small>归属人：{{ $store->ownerUser?->name ?: $store->ownerUser?->username ?: '未设置' }}</small>
                    <small>使用人：{{ $store->user_name ?: '未设置' }}</small>
                    <small>建站系统：{{ $platformLabel }}</small>
                    <small>接口状态：@if($platform === 'xshoppy')
                        {{ filled($store->xshoppy_api_key) && filled($store->xshoppy_password) && filled($store->shop_login_url) ? __('aikaipin.xshoppy.ready') : __('aikaipin.xshoppy.missing') }}
                    @else
                        {{ $platform === 'shopline' ? (filled($store->shopline_app_token) ? '已配置' : '未配置 Shopline Token') : (filled($store->shopify_client_id) && filled($store->shopify_client_secret) ? '已配置' : '未配置 Shopify 凭证') }}
                    @endif</small>
                </span>
            </label>
        @empty
            <div class="alert alert-warning">当前账号没有可用于上架的 {{ $platformLabel }} 店铺。</div>
        @endforelse
        </div>
        <div class="operation-ai-store-empty" data-publish-store-empty hidden><i class="fa fa-search"></i> 没有匹配的店铺</div>
    </div>

    @if($productPages->isNotEmpty())
    <div class="operation-ai-product-page-picker">
        <label><i class="fa fa-file-text-o"></i> 选择产品页信息 <span class="text-red">*</span></label>
        <select class="form-control" name="product_page_id" data-product-page-select required>
            @foreach($productPages as $page)
                @php($pageData = $page->shopifyData())
                @php($pageFirstVariant = $pageData['variants'][0] ?? [])
                <option value="{{ $page->id }}"
                    data-title="{{ $pageData['title'] ?? $product->name }}"
                    data-status="{{ strtoupper((string) ($pageData['status'] ?? 'DRAFT')) === 'ACTIVE' ? 'ACTIVE' : 'DRAFT' }}"
                    data-sku="{{ $pageFirstVariant['sku'] ?? '' }}"
                    data-price="{{ $pageFirstVariant['price'] ?? 0 }}"
                    data-landing-page-url="{{ $page->landing_page_url }}">
                    {{ $page->name }}（{{ count($pageData['variants'] ?? []) }} 个规格 / {{ count($pageData['images'] ?? []) }} 张图片）{{ $page->is_default ? ' · 默认' : '' }}
                </option>
            @endforeach
        </select>
        <a class="operation-ai-product-page-link" href="{{ $productPages->first()?->landing_page_url ?: '#' }}" target="_blank" rel="noopener noreferrer"
            data-product-page-landing-link @if(!$productPages->first()?->landing_page_url) hidden @endif><i class="fa fa-external-link"></i> 查看该 CSV 对应落地页</a>
        <p class="help-block">该商品共有 {{ $productPages->count() }} 份产品页资料，上架时只同步当前选择的这一份。</p>
    </div>
    @endif

    <div class="row">
        <div class="col-sm-8 form-group">
            <label>{{ $platformLabel }} 商品标题 <span class="text-red">*</span></label>
            <input class="form-control" name="title" value="{{ $shopifyData['title'] ?? $product->name }}" maxlength="255" required>
        </div>
        <div class="col-sm-4 form-group">
            <label>商品状态 <span class="text-red">*</span></label>
            <select class="form-control" name="status" required>
                <option value="DRAFT" @selected(($shopifyData['status'] ?? 'DRAFT') !== 'ACTIVE')>草稿</option>
                <option value="ACTIVE" @selected(($shopifyData['status'] ?? '') === 'ACTIVE')>启用</option>
            </select>
        </div>
    </div>
    @if($productPages->isNotEmpty())
        @php($firstVariant = $shopifyData['variants'][0] ?? [])
        <input type="hidden" name="sku" value="{{ $firstVariant['sku'] ?? '' }}" data-product-page-sku>
        <input type="hidden" name="price" value="{{ $firstVariant['price'] ?? 0 }}" data-product-page-price>
        @foreach($productPages as $page)
            @php($pageData = $page->shopifyData())
            <div data-product-page-panel="{{ $page->id }}" @if(!$loop->first) hidden @endif>
                <div class="alert alert-success operation-ai-product-page-summary">
                    <i class="fa fa-check-circle"></i>
                    将同步 <strong>{{ count($pageData['variants'] ?? []) }} 个规格</strong>、
                    <strong>{{ count($pageData['images'] ?? []) }} 张商品图</strong>、{{ $platform === 'xshoppy' ? __('aikaipin.xshoppy.fields') : '英文图文详情、品牌、商品类型、售价和库存' }}。
                </div>
                <div class="table-responsive operation-ai-variant-preview">
                    <table class="table table-bordered table-condensed">
                        <thead><tr><th>款式</th><th>SKU</th><th>售价（USD）</th><th>库存</th></tr></thead>
                        <tbody>
                        @foreach($pageData['variants'] ?? [] as $variant)
                            <tr>
                                <td>{{ collect($variant['options'] ?? [])->pluck('value')->filter()->implode(' / ') ?: '默认款式' }}</td>
                                <td><code>{{ $variant['sku'] }}</code></td>
                                <td>${{ number_format((float) $variant['price'], 2) }}</td>
                                <td>{{ (int) ($variant['inventory_quantity'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @elseif(!empty($shopifyData['variants']))
        @php($firstVariant = $shopifyData['variants'][0])
        <input type="hidden" name="sku" value="{{ $firstVariant['sku'] }}">
        <input type="hidden" name="price" value="{{ $firstVariant['price'] }}">
        <div class="alert alert-success"><i class="fa fa-check-circle"></i> 已补充完整商品数据：将同步 <strong>{{ count($shopifyData['variants']) }} 个规格</strong>、<strong>{{ count($shopifyData['images'] ?? []) }} 张商品图</strong>、{{ $platform === 'xshoppy' ? __('aikaipin.xshoppy.fields') : '英文图文详情、品牌、商品类型、售价和库存' }}到 {{ $platformLabel }}。</div>
    @else
    <div class="row">
        <div class="col-sm-8 form-group">
            <label>上架 SKU <span class="text-red">*</span></label>
            <select class="form-control" name="sku" required>
                @forelse($skus as $sku)<option value="{{ $sku }}">{{ $sku }}</option>@empty<option value="">该产品未填写 SKU</option>@endforelse
            </select>
        </div>
        <div class="col-sm-4 form-group">
            <label>售价（USD）<span class="text-red">*</span></label>
            <input class="form-control" type="number" name="price" value="0.00" min="0" max="99999999" step="0.01" required>
        </div>
    </div>
    <p class="help-block">当前产品没有导入完整商品数据，将按基础单规格方式上架到 {{ $platformLabel }}。</p>
    @endif
    </div>
    <div class="operation-ai-publish-progress" data-publish-progress hidden>
        <div class="operation-ai-publish-progress-heading">
            <strong data-publish-progress-title>准备开始上架</strong>
            <span data-publish-progress-count>0 / 0</span>
        </div>
        <div class="progress">
            <div class="progress-bar progress-bar-striped active" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="width:0%" data-publish-progress-bar>0%</div>
        </div>
        <p data-publish-progress-message>正在准备店铺信息...</p>
        @if($platform === 'shopline')
            <p class="text-warning" style="margin-top:5px"><i class="fa fa-exclamation-triangle"></i> 正在复制店铺独立图片和视频，请耐心等待，不要关闭或刷新页面。</p>
        @endif
    </div>
    <div class="operation-ai-publish-actions">
        <span><i class="fa fa-info-circle"></i> 一次最多选择 6 家店铺，系统将逐个上架并汇总处理结果</span>
        <div>
        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
        <button type="submit" class="btn btn-success" @disabled($stores->isEmpty() || $skus === [])>
            <i class="fa fa-cloud-upload"></i> 确认上架
        </button>
        </div>
    </div>
</form>
