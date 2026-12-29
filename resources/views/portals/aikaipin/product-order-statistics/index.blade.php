@extends('portal.layout')

@section('page_title', '出单统计')

@php
    $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $rateDelta = $summary['conversion_rate'] !== null && $previousSummary['conversion_rate'] !== null
        ? $summary['conversion_rate'] - $previousSummary['conversion_rate'] : null;
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ $portalOrigin }}/css/frontend-list-template.css?v=20261125-1">
    <style>
        .ai-order-statistics{padding:16px;color:#27475c}.ai-order-statistics .stats-page-head{display:flex;align-items:center;justify-content:space-between;gap:18px;margin:0 0 14px;padding:2px 2px 0}.stats-title-wrap{display:flex;align-items:center;gap:12px}.stats-title-icon{display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:12px;background:linear-gradient(145deg,#e2f4fe,#f4fbff);color:#1884bf;font-size:20px;box-shadow:inset 0 0 0 1px #d4eaf6}.stats-title-wrap h2{margin:0;color:#183f58;font-size:22px;font-weight:700}.stats-title-wrap p{margin:4px 0 0;color:#8395a3;font-size:12px}.stats-range-chip{display:inline-flex;align-items:center;gap:7px;padding:8px 12px;border:1px solid #dce9f1;border-radius:18px;background:#fff;color:#557187;font-size:12px;white-space:nowrap}
        .ai-order-statistics .flt-filters{margin-bottom:14px;padding:16px 18px 14px}.ai-order-statistics .statistics-filter-grid{display:grid;grid-template-columns:minmax(260px,1.7fr) minmax(150px,.8fr) minmax(210px,1.15fr) minmax(145px,.72fr) minmax(145px,.72fr);gap:12px 14px;align-items:end}.statistics-filter-field,.statistics-filter-grid .operation-ai-template-picker-field{min-width:0}.statistics-filter-field .flt-field-label,.statistics-filter-grid .operation-ai-template-picker-field .flt-field-label{margin-bottom:6px;color:#46667a;font-size:12px}.ai-order-statistics .statistics-filter-grid input,.ai-order-statistics .statistics-filter-grid select{height:36px;min-height:36px}.statistics-filter-grid .operation-ai-template-picker{width:100%}.statistics-filter-grid .operation-ai-template-picker>summary{height:36px;min-height:36px;padding:8px 34px 8px 11px}.statistics-filter-grid .flt-picker-panel{z-index:108}.statistics-filter-grid .operation-ai-template-picker-search{min-height:34px!important;margin-bottom:5px;padding:7px 10px!important}.statistics-filter-grid .flt-picker-options{margin-top:0}.statistics-filter-grid .flt-picker-options label{font-weight:400}.ai-order-statistics .flt-filter-actions{margin-top:12px;padding-top:11px;border-top:1px dashed #e2ebf1}.ai-order-statistics .flt-filter-actions .flt-btn{min-width:84px}
        .statistics-summary{display:grid;grid-template-columns:repeat(7,minmax(140px,1fr));gap:12px;margin-bottom:14px}.statistics-card{position:relative;display:flex;align-items:center;min-height:84px;padding:14px 16px;overflow:hidden}.statistics-card:after{content:"";position:absolute;right:-20px;bottom:-28px;width:76px;height:76px;border-radius:50%;background:currentColor;opacity:.055}.statistics-card-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 38px;width:38px;height:38px;margin-right:12px;border-radius:10px;background:#edf7fc;color:#2188be;font-size:16px}.statistics-card-copy{min-width:0}.statistics-card-copy span{display:block;color:#7b8f9e;font-size:12px;white-space:nowrap}.statistics-card-copy strong{display:block;margin-top:4px;color:#173f59;font-size:21px;line-height:1.15;white-space:nowrap}.statistics-card-copy small{display:block;margin-top:3px;color:#8b9ba7;font-size:11px;white-space:nowrap}.statistics-card.is-shopify .statistics-card-icon{background:#e8f3ff;color:#3978c4}.statistics-card.is-shopline .statistics-card-icon{background:#fff3df;color:#e08a12}.statistics-card.is-converted .statistics-card-icon{background:#eaf8f2;color:#149263}.statistics-card.is-orders .statistics-card-icon{background:#eef3ff;color:#5174c8}.statistics-card.is-items .statistics-card-icon{background:#fff6e9;color:#dc891d}.statistics-card.is-revenue .statistics-card-icon{background:#fff0eb;color:#dc6c3d}.statistics-card.is-revenue strong{color:#d86628}.platform-count{display:inline-flex;align-items:center;padding:2px 7px;border-radius:10px;font-size:11px;font-weight:600}.platform-count.is-shopify{color:#326fae;background:#e9f3ff}.platform-count.is-shopline{color:#b66b0a;background:#fff2dc}.platform-count.is-conflict{color:#a34a00;background:#fff0dc}
        .statistics-records{overflow:hidden}.statistics-toolbar{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:13px 16px;border-bottom:1px solid #dfe9f0;background:linear-gradient(180deg,#fff,#fbfdfe)}.statistics-toolbar h3{display:flex;align-items:center;gap:8px;color:#264e67}.statistics-toolbar-meta{display:flex;align-items:center;gap:12px;color:#80929f;font-size:12px}.statistics-toolbar-meta strong{color:#3e657c}.statistics-match-tip{display:inline-flex;align-items:center;gap:5px;padding-left:12px;border-left:1px solid #dfe8ee}
        .statistics-table-wrap{overflow-x:auto}.statistics-table{width:100%;min-width:960px;margin:0;border-collapse:separate;border-spacing:0;table-layout:fixed}.statistics-table th{position:sticky;top:0;z-index:2;height:44px;padding:9px 8px;border-right:1px solid #d8e6ee;border-bottom:1px solid #d5e3eb;background:#eaf4fa;color:#345c75;font-size:12px;font-weight:600;text-align:center;white-space:nowrap}.statistics-table td{height:76px;padding:8px 10px;border-right:1px solid #e5edf2;border-bottom:1px solid #e5edf2;text-align:center;vertical-align:middle}.statistics-table th:last-child,.statistics-table td:last-child{border-right:0}.statistics-table tbody tr:nth-child(odd) td{background:#fff}.statistics-table tbody tr:nth-child(even) td{background:#f5fafe}.statistics-table tbody tr:hover td{background:#eaf6fc}.statistics-table .col-image{width:90px}.statistics-table .col-product{width:auto}.statistics-table .col-creator{width:120px}.statistics-table .col-number{width:125px}.statistics-table .col-money{width:150px}.statistics-table .col-action{width:110px}.statistics-detail-button{white-space:nowrap}
        .publisher-cell{display:flex;align-items:center;gap:9px;text-align:left}.publisher-avatar{display:inline-flex;align-items:center;justify-content:center;flex:0 0 30px;width:30px;height:30px;border-radius:50%;background:#ddf1fb;color:#187caf;font-weight:700}.publisher-name{display:block;max-width:88px;overflow:hidden;color:#244e67;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.statistics-product-image{display:inline-flex;align-items:center;justify-content:center;width:56px;height:56px;overflow:hidden;border:1px solid #d7e5ed;border-radius:8px;background:#f4f8fa;color:#a7bac6;text-decoration:none;box-shadow:0 1px 3px rgba(31,72,96,.08)}.statistics-product-image:hover,.statistics-product-image:focus{border-color:#69a9cf;box-shadow:0 3px 9px rgba(34,117,162,.18);outline:0}.statistics-product-image img{display:block;width:100%;height:100%;object-fit:cover}.statistics-product-image i{font-size:20px}.product-cell{text-align:left!important;overflow-wrap:anywhere}.product-name{display:block;color:#21485f;font-weight:600;line-height:1.45;white-space:normal;word-break:break-word}.product-meta{display:flex;align-items:flex-start;flex-wrap:wrap;gap:5px;margin-top:5px;color:#8093a1;font-size:11px;line-height:1.45}.product-code{display:inline-block;max-width:100%;padding:2px 6px;border:1px solid #d9e7ef;border-radius:9px;background:#f7fbfd;color:#5d7d90;overflow-wrap:anywhere;white-space:normal}.store-domain{display:block;max-width:145px;overflow:hidden;color:#287aa7;font-weight:600;text-overflow:ellipsis;white-space:nowrap}.store-name{display:block;max-width:145px;margin-top:3px;overflow:hidden;color:#8b9ca8;font-size:11px;text-overflow:ellipsis;white-space:nowrap}.sku-code{display:block;width:100%;padding:4px 6px;border-radius:4px;background:#f2f6f9;color:#526f81;font-family:Consolas,monospace;font-size:11px;line-height:1.45;overflow-wrap:anywhere;word-break:break-all;white-space:normal}.date-stack strong,.date-stack small{display:block;white-space:nowrap}.date-stack strong{color:#49687a;font-size:12px}.date-stack small{margin-top:3px;color:#93a2ad;font-size:11px}.order-badge{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:24px;padding:0 8px;border:0;border-radius:12px;background:#e8f7f0;color:#07844f;font-weight:700}.order-detail-trigger{cursor:pointer}.order-badge.is-zero{background:#f1f4f6;color:#9aa8b1;font-weight:500}.order-badge.is-refunded{background:#fff0e5;color:#c7651d}.manual-order-count{display:block;margin-top:5px;color:#b56b0a;font-size:11px;white-space:nowrap}.manual-order-count i{margin-right:3px}.quantity-value{color:#486778;font-weight:600}.money-value{color:#d66726;font-weight:700}.empty-cell{padding:46px 20px!important;color:#8b9ca8}.empty-cell i{display:block;margin-bottom:8px;color:#bad0dc;font-size:27px}
        .order-detail-modal .modal-dialog{width:min(1060px,calc(100% - 30px))}.order-detail-modal .modal-content{overflow:hidden;border:0;border-radius:10px;box-shadow:0 12px 38px rgba(22,60,82,.24)}.order-detail-modal .modal-header{padding:15px 18px;border-bottom:1px solid #dce8ef;background:#f5fafc}.order-detail-modal .modal-title{color:#244d66;font-weight:700}.order-detail-modal .modal-body{max-height:70vh;padding:0;overflow:auto}.order-detail-filter{display:flex;align-items:center;gap:10px;padding:12px 18px;border-bottom:1px solid #e3edf2;background:#f8fbfd}.order-detail-filter label{margin:0;color:#42657a;font-size:12px;font-weight:600;white-space:nowrap}.order-detail-filter select{width:min(360px,100%);height:34px;padding:6px 30px 6px 10px;border:1px solid #cbdde8;border-radius:5px;background:#fff;color:#34586e}.order-detail-summary{display:flex;gap:22px;padding:12px 18px;border-bottom:1px solid #e3edf2;background:#fff;color:#728895;font-size:12px}.order-detail-summary strong{margin-left:4px;color:#24536f;font-size:14px}.order-detail-table{width:100%;min-width:920px;margin:0;border-collapse:collapse}.order-detail-table th{position:sticky;top:0;z-index:2;padding:10px 9px;border-bottom:1px solid #d5e4ec;background:#eaf4fa;color:#355e76;font-size:12px;text-align:center;white-space:nowrap}.order-detail-table td{padding:10px 9px;border-right:1px solid #e6eef3;border-bottom:1px solid #e6eef3;color:#486779;font-size:12px;text-align:center;vertical-align:top}.order-detail-table tbody tr:nth-child(even) td{background:#f6fafc}.order-detail-product{text-align:left!important}.order-detail-product strong,.order-detail-product small{display:block}.order-detail-product small{margin-top:3px;color:#8599a6}.order-detail-sku{font-family:Consolas,monospace;word-break:break-all}.order-detail-loading,.order-detail-empty{padding:50px 20px;color:#8497a4;text-align:center}.order-detail-loading i{margin-right:6px}.order-detail-error{padding:18px;color:#c04b46;text-align:center}
        .publication-detail-section{padding:14px 18px;border-bottom:1px solid #e1ebf1;background:#fbfdfe}.publication-detail-section h5{margin:0 0 9px;color:#355e76;font-weight:700}.publication-detail-table{width:100%;border:1px solid #dce8ef;border-radius:6px;border-collapse:separate;border-spacing:0;overflow:hidden;background:#fff}.publication-detail-table th,.publication-detail-table td{padding:8px 9px;border-right:1px solid #e4edf2;border-bottom:1px solid #e4edf2;font-size:12px;text-align:center}.publication-detail-table th{background:#edf6fb;color:#42677c;font-weight:600}.publication-detail-table tr:last-child td{border-bottom:0}.publication-detail-table th:last-child,.publication-detail-table td:last-child{border-right:0}.publication-detail-table .is-money{color:#d66726;font-weight:700}.publication-detail-table .is-sku{font-family:Consolas,monospace;word-break:break-all}
        .statistics-pagination{border-top:1px solid #dfe9f0}.statistics-pagination .is-disabled{pointer-events:none;opacity:.42}.statistics-pagination .statistics-page-label{min-width:68px;text-align:center}
        .statistics-summary{grid-template-columns:repeat(4,minmax(180px,1fr))}.cycle-metrics{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px}.cycle-metric{padding:17px 20px;border-top:3px solid #2494c8}.cycle-metric.is-all{border-top-color:#667eaa}.cycle-metric h3{margin:0 0 12px;color:#315a72;font-size:15px}.cycle-metric-values{display:flex;gap:42px}.cycle-metric-values span{color:#8497a4;font-size:12px}.cycle-metric-values strong{display:block;margin-top:3px;color:#224e68;font-size:25px}.cycle-metric-values .money{color:#d66b2e}.cycle-note{margin-top:9px;color:#8395a2;font-size:11px}.statistics-card-copy .comparison{margin-top:5px;color:#7890a0}.statistics-card-copy .comparison.is-up{color:#158960}.statistics-card-copy .comparison.is-down{color:#b66d32}.statistics-toolbar-left{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.statistics-view-tabs,.statistics-sold-tabs{display:flex;gap:5px}.statistics-view-tabs .flt-btn,.statistics-sold-tabs .flt-btn{padding:5px 10px}.statistics-view-tabs .is-active,.statistics-sold-tabs .is-active{border-color:#2494c8;background:#e8f5fb;color:#187cae}.quick-ranges{display:inline-flex;gap:6px;margin-left:10px}.quick-ranges button{padding:5px 9px}.product-type{display:inline-flex;padding:3px 8px;border-radius:10px;background:#e7f7ef;color:#15865c;font-size:11px}.product-type.is-old{background:#edf1f5;color:#6f8492}.listing-link,.product-cell .link{border:0;padding:0;background:none;color:#1789bd;font-weight:700;text-align:left}.statistics-table{min-width:1240px}.statistics-table .col-date{width:125px}.statistics-table .col-type{width:90px}.statistics-table .col-listing{width:105px}.statistics-method-note{margin:-2px 0 14px;padding:10px 14px;border:1px solid #cfe6f3;border-radius:6px;background:#edf8fd;color:#4d748b;font-size:12px}
        @media(min-width:1281px){.ai-order-statistics .statistics-filter-grid{grid-template-columns:minmax(240px,1.5fr) minmax(150px,.8fr) minmax(150px,.8fr) minmax(200px,1.1fr) minmax(140px,.7fr) minmax(140px,.7fr)}}
        @media(max-width:1280px){.ai-order-statistics .statistics-filter-grid{grid-template-columns:repeat(3,minmax(180px,1fr))}.statistics-summary{grid-template-columns:repeat(2,1fr)}}@media(max-width:820px){.ai-order-statistics{padding:10px}.ai-order-statistics .stats-page-head{align-items:flex-start;flex-direction:column}.ai-order-statistics .statistics-filter-grid,.statistics-summary,.cycle-metrics{grid-template-columns:1fr}.cycle-metric-values{gap:22px}.statistics-toolbar{align-items:flex-start;flex-direction:column}.statistics-toolbar-meta{align-items:flex-start;flex-direction:column;gap:5px}.statistics-match-tip{padding-left:0;border-left:0}}
    .manual-assignment-card{margin-bottom:16px;padding:16px;border:1px solid #cde6f2;background:#f8fcfe}.manual-assignment-head h3{margin:0;color:#245a78;font-size:16px}.manual-assignment-head h3 i{margin-right:6px;color:#2997c8}.manual-assignment-head p{margin:6px 0 14px;color:#718697;font-size:12px}.manual-assignment-form{display:grid;grid-template-columns:minmax(160px,1fr) minmax(180px,1fr) minmax(180px,1fr) minmax(180px,1fr) auto;gap:10px;align-items:end}.manual-assignment-form label{display:flex;flex-direction:column;gap:5px;color:#527187;font-size:12px}.manual-store-picker{display:grid!important;grid-template-columns:minmax(130px,1fr) minmax(130px,1fr);grid-template-rows:auto auto;column-gap:6px;row-gap:5px}.manual-store-picker>span{display:block;grid-column:1 / -1}.manual-store-picker>span small{margin-left:5px;color:#8aa0ad;font-weight:400}.manual-store-picker .manual-store-search-wrap{grid-column:1;grid-row:2}.manual-store-picker select{grid-column:2;grid-row:2}.manual-store-search-wrap{position:relative}.manual-store-search-wrap i{position:absolute;left:10px;top:50%;z-index:1;transform:translateY(-50%);color:#8ba4b2;font-size:12px}.manual-store-picker .manual-store-search-wrap input{height:32px!important;padding-left:28px!important;border-radius:6px!important;border-color:#b9d7e6;box-shadow:0 1px 2px rgba(28,86,114,.05)}.manual-store-picker select{height:34px!important;border-radius:6px!important;background:#fff}.manual-store-picker .manual-store-search-wrap input:focus,.manual-store-picker select:focus{border-color:#2494c8;box-shadow:0 0 0 3px rgba(36,148,200,.12);outline:0}.manual-assignment-form input,.manual-assignment-form select{height:34px;padding:0 10px;border:1px solid #c9dce6;border-radius:5px;background:#fff;color:#345c75}.manual-assignment-form .flt-btn{height:34px;white-space:nowrap}.manual-order-search-btn{align-self:end;height:34px;white-space:nowrap}.manual-order-search-results[hidden]{display:none}.manual-order-search-results{position:fixed;z-index:1050;inset:0;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(21,49,66,.48)}.manual-order-search-dialog{width:min(980px,100%);max-height:min(760px,90vh);display:flex;flex-direction:column;background:#fff;border-radius:10px;box-shadow:0 14px 40px rgba(21,49,66,.28);overflow:hidden}.manual-order-search-head{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1px solid #e3edf2;color:#2d5b74}.manual-order-search-head strong i{margin-right:6px;color:#258fbd}.manual-order-search-close{border:0;background:transparent;color:#849aa6;font-size:26px;line-height:1;cursor:pointer}.manual-order-search-body{padding:14px 20px;overflow:auto}.manual-order-search-summary{margin-bottom:8px;color:#527187;font-size:12px}.manual-order-search-results table{width:100%;font-size:12px}.manual-order-search-results th{background:#edf7fb;color:#527187}.manual-order-search-results th,.manual-order-search-results td{padding:7px;border-bottom:1px solid #e5eef2;text-align:left}.manual-order-search-results td:nth-child(6),.manual-order-search-results td:nth-child(7){text-align:right}.manual-order-search-foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 20px;border-top:1px solid #e3edf2;background:#f8fbfc}.manual-order-search-foot .flt-btn{height:32px}.manual-assignment-log{margin-top:16px;border-top:1px solid #e2edf2;padding-top:12px}.manual-assignment-log h4{margin:0 0 8px;color:#345c75;font-size:13px}.manual-assignment-log table{width:100%;font-size:12px}.manual-assignment-log th{background:#edf7fb;color:#527187;font-weight:600}.manual-assignment-log th,.manual-assignment-log td{padding:8px;border-bottom:1px solid #e5eef2;text-align:left}.manual-assignment-log small{display:block;color:#8499a5;margin-top:3px}.manual-sync-form{display:inline-block;margin:0}.manual-sync-form button{padding:4px 8px;font-size:12px}.platform-count.is-manual{background:#fff2d9;color:#b56b0a}.manual-order-note{padding:8px 10px;border-radius:5px;background:#fff7e8;color:#a46b1b;font-size:12px}.platform-count.is-manual i{margin-right:3px}@media(max-width:1100px){.manual-assignment-form{grid-template-columns:repeat(2,minmax(180px,1fr))}.manual-assignment-form>button{justify-self:start}}@media(max-width:620px){.manual-assignment-form{grid-template-columns:1fr}.manual-store-picker{grid-template-columns:1fr}.manual-store-picker .manual-store-search-wrap{grid-column:1;grid-row:2}.manual-store-picker select{grid-column:1;grid-row:3}}
</style>
@endpush

@section('content')
<section class="content flt ai-order-statistics">
    <header class="stats-page-head">
        <div class="stats-title-wrap">
            <span class="stats-title-icon"><i class="fa fa-line-chart"></i></span>
            <div><h2>出单统计 · 新品周期分析</h2><p>按首次成功上架日期识别新品。未关联上架记录的订单商品按唯一 SKU 补充匹配，不增加上架次数。产品从未成功上架时按建档日期判断新品。</p></div>
        </div>
        <span class="stats-range-chip"><i class="fa fa-calendar"></i> {{ $filters['date_from'] }} 至 {{ $filters['date_to'] }}</span>
    </header>

    <form class="flt-card flt-filters" method="get" action="{{ route('aikaipin.product-order-statistics.index') }}">
        <div class="statistics-filter-grid">
            <div class="statistics-filter-field"><label class="flt-field-label" for="stats-keyword">关键词</label><input id="stats-keyword" type="search" name="keyword" value="{{ $filters['keyword'] }}" placeholder="产品编号、名称、SKU、域名或平台商品 ID"></div>
            @if($canViewAllStatistics)
                @include('portals.operation.ai-product-library.partials.filter-single-picker', ['label' => '产品创建人', 'name' => 'created_by', 'selected' => $filters['created_by'], 'options' => ['' => '全部创建人'] + $productCreatorOptions->all(), 'searchable' => true])
            @endif
            @include('portals.operation.ai-product-library.partials.filter-single-picker', ['label' => '上架用户', 'name' => 'published_by', 'selected' => $filters['published_by'], 'options' => ['' => '全部用户'] + $publisherOptions->all(), 'searchable' => true])
            @include('portals.operation.ai-product-library.partials.filter-single-picker', ['label' => '上架店铺', 'name' => 'store_id', 'selected' => $filters['store_id'], 'options' => [0 => '全部店铺'] + $storeOptions->all(), 'searchable' => true])
            @include('portals.operation.ai-product-library.partials.filter-single-picker', ['label' => '上架平台', 'name' => 'platform', 'selected' => $filters['platform'], 'options' => ['' => '全部平台'] + trans('aikaipin.upload.source_options')])
            <div class="statistics-filter-field"><label class="flt-field-label" for="stats-from">统计开始日期</label><input id="stats-from" type="date" name="date_from" value="{{ $filters['date_from'] }}"></div>
            <div class="statistics-filter-field"><label class="flt-field-label" for="stats-to">统计结束日期</label><input id="stats-to" type="date" name="date_to" value="{{ $filters['date_to'] }}"></div>
        </div>
        <div class="flt-filter-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-search"></i> 查询</button><a class="flt-btn" href="{{ route('aikaipin.product-order-statistics.index') }}"><i class="fa fa-refresh"></i> 重置</a><span class="quick-ranges"><button class="flt-btn" type="button" data-stat-days="7">近 7 天</button><button class="flt-btn" type="button" data-stat-days="15">近 15 天</button><button class="flt-btn" type="button" data-stat-days="30">近 30 天</button></span></div>
    </form>

    @if($canViewAllStatistics)
        <div class="flt-card manual-assignment-card">
            <div class="manual-assignment-head"><div><h3><i class="fa fa-random"></i> 手动归属订单</h3><p>按 SKU 和店铺检索订单，并归属到指定的产品创建人。保存后会自动包含后续同步进来的已付款订单，统计中会显示“手动归属”标识。</p></div></div>
            <form method="post" action="{{ route('aikaipin.product-order-statistics.manual-assignments.store') }}" class="manual-assignment-form" data-manual-assignment-form>
                @csrf<input type="hidden" name="item_ids" data-manual-order-ids>
                <label>SKU<input name="sku" required maxlength="191" placeholder="请输入订单中的 SKU"></label>
                <label class="manual-store-picker" data-manual-store-picker><span>店铺 <small>支持名称或域名搜索</small></span><div class="manual-store-search-wrap"><i class="fa fa-search"></i><input type="search" data-manual-store-search placeholder="输入关键词筛选店铺"></div><select name="store_id" data-manual-store-select><option value="0">全部店铺</option>@foreach($storeOptions as $storeId => $storeLabel)<option value="{{ $storeId }}">{{ $storeLabel }}</option>@endforeach</select></label><button class="flt-btn manual-order-search-btn" type="button" data-manual-order-search data-search-url="{{ route('aikaipin.product-order-statistics.manual-assignments.search') }}"><i class="fa fa-search"></i> 搜索订单</button>
                <label>指定产品创建人<select name="creator_id" required><option value="">请选择创建人</option>@foreach($manualAssignmentCreators as $creatorId => $creatorName)<option value="{{ $creatorId }}">{{ $creatorName }}</option>@endforeach</select></label>
                <label class="manual-assignment-note">备注（选填）<input name="note" maxlength="1000" placeholder="例如：上架使用了非产品库 SKU"></label>
                <button class="flt-btn flt-primary" type="submit"><i class="fa fa-plus"></i> 添加并统计</button>
            </form>
            <div class="manual-order-search-results" data-manual-order-results hidden><div class="manual-order-search-dialog"><div class="manual-order-search-head"><strong><i class="fa fa-list"></i> 搜索到的订单</strong><button type="button" class="manual-order-search-close" data-manual-order-close aria-label="关闭">&times;</button></div><div class="manual-order-search-body"><div class="manual-order-search-summary" data-manual-order-summary></div><div class="table-responsive"><table><thead><tr><th><label><input type="checkbox" data-manual-order-select-all> 全选</label></th><th>订单号</th><th>时间</th><th>店铺</th><th>SKU</th><th>数量</th><th>营业额</th></tr></thead><tbody data-manual-order-rows></tbody></table></div></div><div class="manual-order-search-foot"><button type="button" class="flt-btn" data-manual-order-close>关闭</button><button type="button" class="flt-btn flt-primary" data-manual-order-use>使用已选订单</button></div></div></div>
            @if($manualAssignments->isNotEmpty())
                <div class="manual-assignment-log"><h4>最近操作记录</h4><div class="table-responsive"><table><thead><tr><th>SKU / 店铺</th><th>归属创建人</th><th>匹配订单</th><th>匹配商品行</th><th>最近同步</th><th>操作</th></tr></thead><tbody>@foreach($manualAssignments as $assignment)<tr><td><strong>{{ $assignment->sku }}</strong><small>{{ $assignment->store_name ?: '全部店铺' }}</small></td><td>{{ $assignment->creator_name }}</td><td>{{ number_format($assignment->matched_order_count) }}</td><td>{{ number_format($assignment->matched_item_count) }}</td><td>{{ $assignment->assigned_by_name ?: '—' }}<small>{{ optional($assignment->updated_at)->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</small></td><td><form class="manual-sync-form" method="post" action="{{ route('aikaipin.product-order-statistics.manual-assignments.sync', $assignment) }}" onsubmit="return confirm('按原 SKU 和店铺重新同步订单吗？')">@csrf @method('patch')<button class="flt-btn" type="submit"><i class="fa fa-refresh"></i> 同步订单</button></form></td></tr>@endforeach</tbody></table></div></div>
            @endif
        </div>
    @endif

    <div class="statistics-summary">
        <div class="flt-card statistics-card"><span class="statistics-card-icon"><i class="fa fa-cube"></i></span><div class="statistics-card-copy"><span>本期上新产品数</span><strong>{{ number_format($summary['new_product_count']) }}</strong><small class="comparison">上期 {{ number_format($previousSummary['new_product_count']) }} 个</small></div></div>
        <div class="flt-card statistics-card is-converted"><span class="statistics-card-icon"><i class="fa fa-check-circle"></i></span><div class="statistics-card-copy"><span>新品已出单 / 出单率</span><strong>{{ number_format($summary['converted_new_product_count']) }} / {{ $summary['conversion_rate'] === null ? '—' : number_format($summary['conversion_rate'], 1).'%' }}</strong><small class="comparison {{ $rateDelta !== null && $rateDelta >= 0 ? 'is-up' : 'is-down' }}">较上期 {{ $rateDelta === null ? '—' : (($rateDelta >= 0 ? '+' : '').number_format($rateDelta, 1).' 个百分点') }}</small></div></div>
        <div class="flt-card statistics-card is-shopify"><span class="statistics-card-icon"><i class="fa fa-cloud-upload"></i></span><div class="statistics-card-copy"><span>新品上架记录数</span><strong>{{ number_format($summary['new_publication_count']) }}</strong><small class="comparison">产品 × 平台 × 店铺去重</small></div></div>
        <div class="flt-card statistics-card is-orders"><span class="statistics-card-icon"><i class="fa fa-balance-scale"></i></span><div class="statistics-card-copy"><span>平均每品上架数</span><strong>{{ $summary['average_publications'] === null ? '—' : number_format($summary['average_publications'], 1) }}</strong><small class="comparison">上期 {{ $previousSummary['average_publications'] === null ? '—' : number_format($previousSummary['average_publications'], 1) }}</small></div></div>
    </div>

    <div class="cycle-metrics">
        <div class="flt-card cycle-metric"><h3>本期新品产出</h3><div class="cycle-metric-values"><span>期间订单数<strong>{{ number_format($summary['new_order_count']) }} 单</strong></span><span>商品营业额<strong class="money">${{ number_format($summary['new_revenue'], 2) }}</strong></span></div><div class="cycle-note">仅统计本期新品匹配的订单商品行</div></div>
        <div class="flt-card cycle-metric is-all"><h3>全部产品产出（新品＋老品）</h3><div class="cycle-metric-values"><span>期间总订单数<strong>{{ number_format($summary['all_order_count']) }} 单</strong></span><span>总商品营业额<strong class="money">${{ number_format($summary['all_revenue'], 2) }}</strong></span></div><div class="cycle-note">本区域已包含新品产出，两组数据不能相加</div></div>
    </div>
    <div class="statistics-method-note"><i class="fa fa-info-circle"></i> 订单按当前筛选范围和业务时区统计。同一订单包含多个产品时，各产品分别计单，总订单数去重。退货率按支付中台口径计算，即真实退款去重订单数 ÷ 产品订单数 × 100%。Shopline 上架产品的有效订单也纳入统计。上一期：{{ $previousSummary['date_from'] }} 至 {{ $previousSummary['date_to'] }}。出单率变化仅用于周期观察，不代表选品质量的因果结论。</div>

    <div class="flt-card flt-records statistics-records">
        <div class="statistics-toolbar">
            <div class="statistics-toolbar-left"><h3><i class="fa fa-th-list"></i> 产品明细</h3><div class="statistics-view-tabs"><a class="flt-btn {{ $filters['product_scope'] === 'new' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['product_scope' => 'new', 'page' => 1]) }}">本期新品</a><a class="flt-btn {{ $filters['product_scope'] === 'all' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['product_scope' => 'all', 'page' => 1]) }}">全部产品</a></div><div class="statistics-sold-tabs"><a class="flt-btn {{ $filters['sold_status'] === '' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['sold_status' => null, 'page' => 1]) }}">全部</a><a class="flt-btn {{ $filters['sold_status'] === 'sold' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['sold_status' => 'sold', 'page' => 1]) }}">已出单</a><a class="flt-btn {{ $filters['sold_status'] === 'unsold' ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['sold_status' => 'unsold', 'page' => 1]) }}">未出单</a></div></div>
            <div class="statistics-toolbar-meta"><span>共 <strong>{{ number_format($products->total()) }}</strong> 个产品</span><span class="statistics-match-tip"><i class="fa fa-info-circle"></i> 同一产品的上架店铺与订单已合并统计</span></div>
        </div>
        <div class="statistics-table-wrap">
            <table class="statistics-table">
                <thead><tr><th class="col-image">产品图片</th><th class="col-product">产品名称 / 编号</th><th class="col-creator">产品创建人</th><th class="col-date">首次成功上架</th><th class="col-type">类型</th><th class="col-listing">期间上架记录</th><th class="col-number">期间订单数</th><th class="col-number">退货率</th><th class="col-money">商品营业额($)</th><th class="col-action">操作</th></tr></thead>
                <tbody>
                @forelse($products as $publication)
                    @php
                        $stats = $publication->order_statistics;
                        $productImages = $publication->product?->imageFiles() ?? [];
                        $productImageUrl = $productImages !== [] ? route('aikaipin.product-library.images.show', [
                            'product' => $publication->product,
                            'imageIndex' => 0,
                            'v' => $publication->product?->updated_at?->getTimestamp() ?? time(),
                        ]) : null;
                        $productThumbnailUrl = $productImageUrl ? $productImageUrl.'&thumb=1' : null;
                    @endphp
                    <tr>
                        <td>@if($productThumbnailUrl)<a class="statistics-product-image" href="{{ $productImageUrl }}" target="_blank" rel="noopener noreferrer" title="查看产品图片"><img src="{{ $productThumbnailUrl }}" alt="{{ $publication->product?->name ?: '产品图片' }}" loading="lazy" decoding="async" width="56" height="56"></a>@else<span class="statistics-product-image" title="暂无产品图片"><i class="fa fa-picture-o" aria-hidden="true"></i></span>@endif</td>
                        <td class="product-cell"><button class="link product-name order-detail-trigger" type="button" data-order-detail-url="{{ route('aikaipin.product-order-statistics.products.details', ['product' => $publication->aikaipin_product_id] + $filters) }}" data-order-detail-title="{{ $publication->product?->name ?: $publication->sku ?: '产品详情' }}">{{ $publication->product?->name ?: '产品已删除' }}</button><span class="product-meta"><span class="product-code">{{ $publication->product?->product_code ?: '—' }}</span>@if($publication->manual_assignment ?? false)<span class="platform-count is-manual"><i class="fa fa-random"></i> 手动归属</span>@elseif($publication->sku_conflict || $publication->product?->sku_conflict)<span class="platform-count is-conflict">匹配冲突，未作兜底统计</span>@elseif($publication->reference_match ?? false)<span class="platform-count">参考页匹配</span>@elseif($publication->sku_match ?? false)<span class="platform-count">SKU 匹配</span>@else @foreach(trans('aikaipin.upload.source_options') as $code => $label)<span class="platform-count is-{{ $code }}">{{ $label }} {{ number_format($publication->platform_publication_counts[$code] ?? 0) }}</span>@endforeach @endif</span></td>
                        <td>{{ $publication->product?->created_by_name ?: '—' }}</td>
                        <td>{{ $publication->first_published_at?->setTimezone(config('app.timezone'))->format('Y-m-d') ?: '—' }}</td>
                        <td><span class="product-type {{ $publication->is_new_product ? '' : 'is-old' }}">{{ $publication->is_new_product ? '本期新品' : '老品' }}</span></td>
                        <td><button class="listing-link order-detail-trigger" type="button" data-order-detail-url="{{ route('aikaipin.product-order-statistics.products.details', ['product' => $publication->aikaipin_product_id] + $filters) }}" data-order-detail-title="{{ $publication->product?->name ?: '产品详情' }}">{{ number_format($publication->publication_count) }} 条</button></td>
                        <td><span class="order-badge {{ $stats['order_count'] > 0 ? '' : 'is-zero' }}">{{ number_format($stats['order_count']) }}</span>@if(($stats['manual_order_count'] ?? 0) > 0)<small class="manual-order-count"><i class="fa fa-random"></i> 手动归属 {{ number_format($stats['manual_order_count']) }} 单</small>@endif</td>
                        <td><span class="order-badge {{ ($stats['refund_rate'] ?? 0) > 0 ? 'is-refunded' : 'is-zero' }}">{{ number_format((float) ($stats['refund_rate'] ?? 0), 2) }}%</span><small class="manual-order-count">{{ number_format((int) ($stats['refunded_order_count'] ?? 0)) }} 退款订单</small></td>
                        <td><span class="money-value">${{ number_format($stats['revenue'], 2) }}</span></td>
                        <td><button class="flt-btn flt-primary statistics-detail-button order-detail-trigger" type="button" data-order-detail-url="{{ route('aikaipin.product-order-statistics.products.details', ['product' => $publication->aikaipin_product_id, 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'keyword' => $filters['keyword'], 'platform' => $filters['platform'], 'created_by' => $filters['created_by'], 'published_by' => $filters['published_by'], 'store_id' => $filters['store_id']]) }}" data-order-detail-title="{{ $publication->product?->name ?: $publication->sku ?: '产品详情' }}"><i class="fa fa-eye" aria-hidden="true"></i> 查看详情</button></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty-cell"><i class="fa fa-inbox"></i>当前统计周期暂无符合条件的产品</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @php($lastPage = max(1, $products->lastPage()))
        <nav class="flt-pagination statistics-pagination" aria-label="出单统计分页">
            <form method="get" action="{{ request()->url() }}">
                @foreach(request()->query() as $key => $value)
                    @if(!in_array($key, ['page', 'per_page'], true) && !is_array($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <label>每页显示
                    <select name="per_page" aria-label="每页显示条数" onchange="this.form.submit()">
                        @foreach([20, 50, 100] as $size)<option value="{{ $size }}" @selected((int)$filters['per_page'] === $size)>{{ $size }}</option>@endforeach
                    </select> 条
                </label>
            </form>
            <a class="flt-btn {{ $products->onFirstPage() ? 'is-disabled' : '' }}" href="{{ $products->previousPageUrl() ?: '#' }}" @if($products->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>上一页</a>
            <strong class="statistics-page-label">第 {{ $products->currentPage() }} / {{ $lastPage }} 页</strong>
            <a class="flt-btn {{ $products->hasMorePages() ? '' : 'is-disabled' }}" href="{{ $products->nextPageUrl() ?: '#' }}" @unless($products->hasMorePages()) aria-disabled="true" tabindex="-1" @endunless>下一页</a>
            <form method="get" action="{{ request()->url() }}" novalidate>
                @foreach(request()->query() as $key => $value)
                    @if($key !== 'page' && !is_array($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <label>跳至 <input type="number" name="page" min="1" max="{{ $lastPage }}" step="1" required placeholder="页码" aria-label="跳转页码"> 页</label>
                <button class="flt-btn flt-primary" type="submit">跳转</button>
            </form>
        </nav>
    </div>
</section>

<div id="product-order-detail-modal" class="modal fade order-detail-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-file-text-o"></i> <span data-order-detail-title>产品详情</span></h4>
            </div>
            <div class="modal-body" data-order-detail-body><div class="order-detail-loading"><i class="fa fa-spinner fa-spin"></i> 正在加载产品详情...</div></div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">关闭</button></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    document.querySelectorAll('[data-stat-days]').forEach(function (button) {
        button.addEventListener('click', function () {
            var days = Math.max(1, Number(button.getAttribute('data-stat-days')) || 7);
            var end = new Date();
            var start = new Date(end);
            start.setDate(start.getDate() - days + 1);
            function localDate(value) {
                var offset = value.getTimezoneOffset();
                return new Date(value.getTime() - offset * 60000).toISOString().slice(0, 10);
            }
            document.querySelector('#stats-from').value = localDate(start);
            document.querySelector('#stats-to').value = localDate(end);
        });
    });
    var filterPickers = Array.prototype.slice.call(document.querySelectorAll('[data-operation-ai-template-picker]'));
    filterPickers.forEach(function (picker) {
        var summary = picker.querySelector('[data-picker-summary]');
        var search = picker.querySelector('[data-picker-search]');
        var options = Array.prototype.slice.call(picker.querySelectorAll('[data-picker-option]'));
        var empty = picker.querySelector('[data-picker-empty]');

        picker.querySelectorAll('input[type="radio"]').forEach(function (input) {
            input.addEventListener('change', function () {
                summary.textContent = input.closest('label').querySelector('span').textContent.trim();
                picker.removeAttribute('open');
            });
        });
        if (search) {
            search.addEventListener('input', function () {
                var keyword = search.value.trim().toLowerCase();
                var visible = 0;
                options.forEach(function (option) {
                    var matched = !keyword || option.textContent.toLowerCase().indexOf(keyword) !== -1;
                    option.hidden = !matched;
                    if (matched) visible++;
                });
                empty.hidden = visible !== 0;
            });
            picker.addEventListener('toggle', function () {
                if (!picker.open) return;
                search.value = '';
                options.forEach(function (option) { option.hidden = false; });
                empty.hidden = true;
                window.setTimeout(function () { search.focus(); }, 0);
            });
        }
    });
    document.addEventListener('click', function (event) {
        filterPickers.forEach(function (picker) {
            if (picker.open && !picker.contains(event.target)) picker.removeAttribute('open');
        });
    });

    var modal = $('#product-order-detail-modal');
    var body = modal.find('[data-order-detail-body]');
    var title = modal.find('[data-order-detail-title]');

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character];
        });
    }

    function money(value) {
        return '$' + Number(value || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function dateTime(value) {
        if (!value) return '—';
        return escapeHtml(String(value).replace('T', ' ').replace(/\.000000Z$/, '').replace(/Z$/, ''));
    }

    function render(payload) {
        var orders = Array.isArray(payload.orders) ? payload.orders : [];
        var publications = Array.isArray(payload.publications) ? payload.publications : [];
        var storeLabels = {};
        publications.forEach(function (publication) {
            var storeId = String(publication.store_id || '');
            if (storeId) storeLabels[storeId] = publication.store || '未知店铺';
        });

        orders.forEach(function (order) {
            if (order.store_id && !storeLabels[order.store_id]) {
                storeLabels[order.store_id] = order.store_name || order.store_domain || '未知店铺';
            }
        });

        function renderStore(selectedStoreId) {
            selectedStoreId = String(selectedStoreId || '');
            var visiblePublications = publications.filter(function (publication) {
                return !selectedStoreId || String(publication.store_id || '') === selectedStoreId;
            });
            var visibleOrders = orders.filter(function (order) {
                return !selectedStoreId || String(order.store_id || '') === selectedStoreId;
            });
            var itemQuantity = visibleOrders.reduce(function (total, order) { return total + Number(order.item_quantity || 0); }, 0);
            var revenue = visibleOrders.reduce(function (total, order) { return total + Number(order.revenue || 0); }, 0);
            var visibleStoreCount = {};
            visiblePublications.forEach(function (publication) { visibleStoreCount[String(publication.store_id || '')] = true; });

            var storeOptions = Object.keys(storeLabels).sort(function (left, right) {
                return String(storeLabels[left]).localeCompare(String(storeLabels[right]), 'zh-CN');
            }).map(function (storeId) {
                return '<option value="' + escapeHtml(storeId) + '"' + (selectedStoreId === storeId ? ' selected' : '') + '>' + escapeHtml(storeLabels[storeId]) + '</option>';
            }).join('');
            var filterHtml = '<div class="order-detail-filter"><label for="product-order-store-filter"><i class="fa fa-filter"></i> 按店铺筛选订单</label>' +
                '<select id="product-order-store-filter" data-order-store-filter><option value="">全部店铺</option>' + storeOptions + '</select></div>';

            var summaryHtml = '<div class="order-detail-summary"><span>订单数 <strong>' + visibleOrders.length.toLocaleString() + '</strong></span>' +
                '<span>商品件数 <strong>' + itemQuantity.toLocaleString('en-US', {maximumFractionDigits: 4}) + '</strong></span>' +
                '<span>营业额 <strong>' + money(revenue) + '</strong></span></div>';

            var publicationRows = visiblePublications.map(function (publication) {
                var store = '<strong>' + escapeHtml(publication.store || '—') + '</strong>';
                if (publication.page && publication.page !== '—') store += '<br><small>' + escapeHtml(publication.page) + '</small>';

                return '<tr>' +
                    '<td><span class="platform-count is-' + escapeHtml(publication.platform || 'shopify') + '">' + escapeHtml(publication.platform_label || 'Shopify') + '</span></td>' +
                    '<td><strong>' + escapeHtml(publication.publisher || '—') + '</strong></td>' +
                    '<td>' + store + '</td>' +
                    '<td class="is-sku">' + escapeHtml(publication.sku || '—') + '</td>' +
                    '<td>' + escapeHtml(publication.published_at || '—') + '</td>' +
                    '<td>' + (publication.is_period_publication ? '<span class="product-type">是</span>' : '<span class="product-type is-old">否</span>') + '</td>' +
                    '<td><strong>' + Number(publication.order_count || 0).toLocaleString() + '</strong></td>' +
                    '<td>' + Number(publication.item_quantity || 0).toLocaleString('en-US', {maximumFractionDigits: 4}) + '</td>' +
                    '<td class="is-money">' + money(publication.revenue) + '</td>' +
                '</tr>';
            }).join('');
            var publicationSection = '<section class="publication-detail-section">' +
                '<h5>运营与上架店铺出单明细（' + visiblePublications.length.toLocaleString() + ' 条上架记录 / ' + Object.keys(visibleStoreCount).filter(Boolean).length.toLocaleString() + ' 家店铺）</h5>' +
                '<div class="table-responsive"><table class="publication-detail-table"><thead><tr><th>平台</th><th>运营人员</th><th>上架店铺</th><th>SKU</th><th>上架时间</th><th>本期上架</th><th>订单数</th><th>商品件数</th><th>营业额</th></tr></thead><tbody>' + publicationRows + '</tbody></table></div>' +
            '</section>';

            if (!visiblePublications.length) publicationSection = '';
            var skuOrders = visibleOrders.filter(function (order) {
                return order.items.some(function (item) { return item.publication_id === null && !item.manual_assignment_id; });
            });
            if (skuOrders.length) {
                publicationSection += '<p>有 ' + skuOrders.length + ' 单包含唯一 SKU 补充匹配的商品，已计入订单总数，同一订单只计一次。</p>';
            }
            var manualOrders = visibleOrders.filter(function (order) { return order.items.some(function (item) { return !!item.manual_assignment_id; }); });
            if (manualOrders.length) {
                publicationSection += '<p class="manual-order-note">有 ' + manualOrders.length + ' 单属于手动归属记录，已按操作记录计入统计。</p>';
            }

            var rows = visibleOrders.map(function (order) {
                var items = (order.items || []).map(function (item) {
                    var variant = item.variant_title ? '<small>' + escapeHtml(item.variant_title) + '</small>' : '';
                    return '<div class="order-detail-product"><strong>' + escapeHtml(item.product_title || '—') + '</strong>' + variant + '</div>';
                }).join('');
                var skus = (order.items || []).map(function (item) { return escapeHtml(item.sku || '—') + (item.manual_assignment_id ? ' <small>手动归属</small>' : (item.publication_id === null ? ' <small>SKU 匹配</small>' : '')); }).join('<br>');
                return '<tr>' +
                    '<td><strong>' + escapeHtml(order.order_number || '—') + '</strong><br><small>' + escapeHtml(order.shopify_order_id || '') + '</small></td>' +
                    '<td>' + dateTime(order.ordered_at) + '</td>' +
                    '<td>' + escapeHtml(order.store_domain || order.store_name || '—') + '</td>' +
                    '<td class="order-detail-product">' + items + '</td>' +
                    '<td class="order-detail-sku">' + skus + '</td>' +
                    '<td>' + Number(order.item_quantity || 0).toLocaleString('en-US', {maximumFractionDigits: 4}) + '</td>' +
                    '<td><strong>' + money(order.revenue) + '</strong></td>' +
                '</tr>';
            }).join('');
            var ordersHtml = visibleOrders.length
                ? '<table class="order-detail-table"><thead><tr><th>订单号</th><th>下单时间</th><th>店铺</th><th>商品信息</th><th>SKU</th><th>数量</th><th>营业额</th></tr></thead><tbody>' + rows + '</tbody></table>'
                : '<div class="order-detail-empty"><i class="fa fa-inbox"></i> 当前店铺在所选时间范围内暂无订单</div>';

            body.html(filterHtml + summaryHtml + publicationSection + ordersHtml);
            body.find('[data-order-store-filter]').on('change', function () { renderStore(this.value); });
        }

        renderStore('');
    }

    $(document).on('click', '[data-order-detail-url]', function () {
        var button = $(this);
        title.text(button.data('order-detail-title') + ' · 产品详情');
        body.html('<div class="order-detail-loading"><i class="fa fa-spinner fa-spin"></i> 正在加载产品详情...</div>');
        modal.modal('show');

        fetch(button.attr('data-order-detail-url'), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (response) {
                if (!response.ok) throw new Error('产品详情加载失败');
                return response.json();
            })
            .then(render)
            .catch(function (error) {
                body.html('<div class="order-detail-error"><i class="fa fa-exclamation-circle"></i> ' + escapeHtml(error.message || '产品详情加载失败') + '</div>');
            });
    });
})();
</script>
@endpush
@push('scripts')
<script>
(function () {
    document.querySelectorAll('[data-manual-store-picker]').forEach(function (picker) {
        var search = picker.querySelector('[data-manual-store-search]');
        var select = picker.querySelector('[data-manual-store-select]');
        if (!search || !select) return;
        var options = Array.prototype.slice.call(select.options).map(function (option) {
            return {value: option.value, text: option.text};
        });
        search.addEventListener('input', function () {
            var keyword = search.value.trim().toLowerCase();
            var current = select.value;
            select.innerHTML = '';
            options.filter(function (option) {
                return !keyword || option.text.toLowerCase().indexOf(keyword) !== -1;
            }).forEach(function (option) {
                var element = document.createElement('option');
                element.value = option.value;
                element.textContent = option.text;
                select.appendChild(element);
            });
            if (Array.prototype.some.call(select.options, function (option) { return option.value === current; })) {
                select.value = current;
            } else if (select.options.length) {
                select.selectedIndex = 0;
            }
        });
    });
})();
</script>
@endpush
@push('scripts')
<script>
(function () {
    var button = document.querySelector('[data-manual-order-search]');
    var results = document.querySelector('[data-manual-order-results]');
    var rows = document.querySelector('[data-manual-order-rows]');
    var summary = document.querySelector('[data-manual-order-summary]');
    var idsInput = document.querySelector('[data-manual-order-ids]');
    var form = document.querySelector('[data-manual-assignment-form]');
    var closeButtons = document.querySelectorAll('[data-manual-order-close]');
    var useButton = document.querySelector('[data-manual-order-use]');
    function closeResults() { results.hidden = true; }
    closeButtons.forEach(function (close) { close.addEventListener('click', closeResults); });
    if (useButton) useButton.addEventListener('click', closeResults);
    if (!button || !results || !rows || !idsInput || !form) return;
    function selectedIds() { return Array.prototype.slice.call(rows.querySelectorAll('input[data-manual-item]:checked')).map(function (input) { return Number(input.value); }).filter(Boolean); }
    function syncIds() { idsInput.value = JSON.stringify(selectedIds()); }
    button.addEventListener('click', function () {
        var sku = form.querySelector('[name="sku"]').value.trim();
        var store = form.querySelector('[name="store_id"]').value || '0';
        if (!sku) { form.querySelector('[name="sku"]').focus(); return; }
        button.disabled = true; button.innerHTML = '<i class="fa fa-spinner fa-spin"></i> 搜索中';
        fetch(button.getAttribute('data-search-url') + '?sku=' + encodeURIComponent(sku) + '&store_id=' + encodeURIComponent(store), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (response) { if (!response.ok) throw new Error('搜索失败，请稍后重试'); return response.json(); })
            .then(function (data) {
                rows.innerHTML = '';
                (data.items || []).forEach(function (item) {
                    var row = document.createElement('tr');
                    row.innerHTML = '<td><input type="checkbox" data-manual-item value="' + item.item_id + '"></td><td>' + String(item.order_number || '—') + '</td><td>' + String(item.ordered_at || '—').replace('T', ' ').slice(0, 16) + '</td><td>' + String(item.store || '—') + '</td><td>' + String(item.sku || '—') + '</td><td class="text-right">' + Number(item.quantity || 0).toLocaleString() + '</td><td class="text-right">$' + Number(item.revenue || 0).toFixed(2) + '</td>';
                    rows.appendChild(row);
                });
                summary.textContent = '找到 ' + Number(data.order_count || 0).toLocaleString() + ' 个订单、' + Number(data.count || 0).toLocaleString() + ' 个商品行，请勾选后添加。';
                results.hidden = false; syncIds();
            }).catch(function (error) { summary.textContent = error.message; rows.innerHTML = ''; results.hidden = false; }).finally(function () { button.disabled = false; button.innerHTML = '<i class="fa fa-search"></i> 搜索订单'; });
    });
    rows.addEventListener('change', syncIds);
    var selectAll = document.querySelector('[data-manual-order-select-all]');
    if (selectAll) selectAll.addEventListener('change', function () { rows.querySelectorAll('input[data-manual-item]').forEach(function (input) { input.checked = selectAll.checked; }); syncIds(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !results.hidden) closeResults(); });
    form.addEventListener('submit', function (event) { syncIds(); if (!selectedIds().length) { event.preventDefault(); if (summary) summary.textContent = '请先搜索并勾选要添加到统计的订单。'; results.hidden = false; } });
})();
</script>
@endpush

@include('portals.partials.report-responsive')

