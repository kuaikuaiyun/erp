@extends('portal.layout')

@php
    $useReportShortcuts = $portal->code === 'zhuli';
    $reportText = static fn (string $key): string => __('assistant.subscription_report.'.$key);
@endphp

@section('page_title', 'Shopify订阅报表')

@push('styles')
<style>
.assistant-report-filter,.assistant-report-box{border:0;border-radius:11px;box-shadow:0 4px 16px rgba(27,62,91,.09);overflow:hidden}.assistant-report-filter .box-body{padding:16px 18px}.report-toolbar{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap}.report-toolbar .form-group{margin:0}.report-toolbar label{display:block;color:#607789;font-size:12px;margin-bottom:6px}.report-toolbar .form-control{height:38px;border:1px solid #d6e2eb;border-radius:6px;min-width:150px}.report-range{height:38px;display:flex;align-items:center;padding:0 13px;border-radius:6px;background:#edf5fa;color:#517188}.report-kpis{display:grid;grid-template-columns:repeat(6,minmax(140px,1fr));gap:12px;margin-bottom:16px}.report-kpi{background:linear-gradient(135deg,#fff,#f5f9fc);border-left:4px solid #3288bd;border-radius:10px;padding:14px 17px;box-shadow:0 3px 13px rgba(30,65,95,.08)}.report-kpi span{display:block;color:#718597;font-size:12px}.report-kpi strong{display:block;color:#173d5f;font-size:22px;margin-top:5px}.assistant-report-box .box-header{padding:15px 18px}.assistant-report-box .box-title{color:#173d5f;font-weight:600}.report-note{color:#6f8496;font-size:12px;margin-top:7px}.report-table-wrap{overflow:auto;max-height:680px}.report-table{min-width:3040px;margin:0}.report-table th{position:sticky;top:0;z-index:2;background:#d7e8f4!important;color:#214d6c;text-align:center;vertical-align:middle!important;white-space:nowrap;padding:11px 8px!important}.report-table td{vertical-align:middle!important;padding:9px 8px!important;border-color:#e0e9ef!important}.report-table tbody tr:nth-child(4n+1)>td,.report-table tbody tr:nth-child(4n+2)>td{background:#f3f8fc}.report-table tbody tr:nth-child(4n+3)>td,.report-table tbody tr:nth-child(4n+4)>td{background:#fff7ed}.report-table tbody tr:hover>td{filter:brightness(.98)}.report-table .identity{font-weight:600;color:#315d7b}.report-table .number,.report-table .money{text-align:right}.report-table .roi{font-weight:700;text-align:center;color:#25688f}.report-table .profit-positive{color:#15805b;font-weight:700}.report-table .profit-negative{color:#d34d46;font-weight:700}.report-table .ad-cell{background:#e3f0f8!important;color:#245f85;font-weight:700;text-align:center}.report-table tfoot td{position:sticky;bottom:0;z-index:1;background:#dce9f2!important;font-weight:700}.empty-report{padding:55px!important;color:#8293a1;text-align:center}.department-badge{display:inline-block;padding:4px 8px;border-radius:12px;background:#e7f1f8;color:#28658d;white-space:nowrap}@media(max-width:1000px){.report-kpis{grid-template-columns:repeat(2,1fr)}}
.roi-tier{display:inline-block;min-width:52px;padding:4px 8px;border-radius:12px;text-align:center;font-weight:800}.roi-excellent{background:#d8eee2;color:#14532d}.roi-good{background:#fff0b8;color:#8a6500}.roi-warning{background:#ffe0ad;color:#b45309}.roi-poor{background:#ffd2bd;color:#c2410c}.roi-danger{background:#f8c9c9;color:#8b1a1a}.team-position{display:inline-block;margin-left:5px;padding:2px 6px;border-radius:9px;background:#dcecf6;color:#276589;font-size:11px}.team-position.manager{background:#d8eee2;color:#14532d}
.employment-resigned{display:inline-block;margin-left:5px;padding:2px 7px;border-radius:10px;background:#f8d7da;color:#9c2430;font-size:11px;font-weight:700}
.submission-badge{display:inline-block;padding:4px 9px;border-radius:12px;white-space:nowrap;font-size:12px}.submission-badge.approved{background:#dff4e9;color:#15774f}.submission-badge.pending{background:#fff0c7;color:#986800}.submission-badge.rejected{background:#fde4e1;color:#b43f36}.submission-badge.missing{background:#e9eef2;color:#687b8b}
.report-sort-button{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;margin-left:4px;border:1px solid #9fc3da;border-radius:5px;background:#fff;color:#4e7894;text-decoration:none!important;vertical-align:middle}.report-sort-button:hover,.report-sort-button.active{border-color:#2587bd;background:#2587bd;color:#fff}
.daily-summary-cell{text-align:right}.daily-summary-cell.daily-media-cell{text-align:left}.daily-media-list{display:flex;flex-direction:column;gap:6px;min-width:340px}.daily-media-item{display:grid;grid-template-columns:minmax(82px,1fr) 58px 112px 66px;align-items:center;gap:6px;padding:5px 7px;border:1px solid rgba(57,120,160,.16);border-radius:6px;background:rgba(255,255,255,.52);white-space:nowrap}.daily-media-name{color:#174f73;font-weight:700;overflow:hidden;text-overflow:ellipsis}.daily-media-metric{color:#536b7d;font-size:12px}.daily-media-metric b{color:#203f55;font-weight:600}.daily-media-spend b{color:#c46a20}
.report-table.details-collapsed .detail-metric-column,.report-table.details-collapsed .detail-shop-column,.report-table.details-collapsed .report-detail-row{display:none}.report-table.details-collapsed [data-report-column="ad-spend"]{display:table-cell!important}.report-table:not(.details-collapsed) .collapsed-summary,.report-table.details-collapsed .expanded-detail{display:none}.detail-column-toggle{float:right;border-radius:6px}.detail-column-toggle i{margin-right:5px}
.report-table.details-collapsed{min-width:1650px}.report-table th{padding:8px 6px!important}.report-table td{padding:6px!important}.daily-media-cell{width:360px;min-width:360px;max-width:390px}.daily-media-list{line-height:1.35;white-space:normal}
.report-table tbody tr.report-band-0>td{background:#fff!important}.report-table tbody tr.report-band-1>td{background:#f1f7fb!important}.report-table tbody tr.report-band-0:hover>td,.report-table tbody tr.report-band-1:hover>td{background:#e8f3f9!important}
.order-count-link{border:0;background:transparent;color:#1676a7;font-weight:700;text-decoration:underline;padding:2px 4px}.order-count-link:hover{color:#0d4e70}.media-order-count-link{padding:0 1px;font-size:12px;white-space:nowrap}.media-order-count-link .fa{margin-left:1px}.assistant-order-modal .modal-dialog{width:min(1180px,94vw)}.assistant-order-modal .modal-content{border:0;border-radius:12px;overflow:hidden}.assistant-order-modal .modal-header{background:linear-gradient(135deg,#173b5e,#2f79a8);color:#fff}.assistant-order-modal .modal-header .close{color:#fff;opacity:.85}.detail-summary{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:16px}.detail-summary>div{background:#f3f8fc;border-left:3px solid #3498db;border-radius:7px;padding:11px 13px}.detail-summary span{display:block;color:#708699;font-size:12px}.detail-summary strong{display:block;color:#173b5e;font-size:18px;margin-top:3px}.detail-order{border:1px solid #dce7ef;border-radius:9px;margin-bottom:14px;overflow:hidden}.detail-order-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;background:#edf5fa;padding:11px 14px;color:#315c7b}.detail-order-metrics{display:flex;gap:15px;flex-wrap:wrap}.detail-item-table{margin:0}.detail-item-table th{background:#f8fafc;color:#567086;white-space:nowrap}.detail-product{display:flex;align-items:center;gap:9px;min-width:220px}.detail-product img{width:42px;height:42px;object-fit:cover;border-radius:5px;border:1px solid #e0e7ed}.detail-formula{color:#788b9b;font-size:12px;margin-top:4px}.detail-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px;padding:12px 14px;background:#f4f8fb;border-radius:8px}.detail-pagination-buttons{display:flex;gap:5px}.detail-pagination-buttons .btn.active{background:#2d78a7;color:#fff;border-color:#2d78a7}@media(max-width:800px){.detail-summary{grid-template-columns:repeat(2,1fr)}}
.detail-media-breakdown{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}.detail-media-item{display:flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid #d7e6f0;border-radius:18px;background:#f6fbfe;color:#315f7d}.detail-media-item b{color:#174c70}.detail-order-media{display:inline-block;margin-left:6px;padding:3px 8px;border-radius:11px;background:#dceefa;color:#21658d;font-size:12px}
.detail-domain-panel{display:flex;align-items:flex-start;gap:10px;margin:0 0 14px;padding:11px 13px;border:1px solid #bcdcec;border-radius:8px;background:#f0f9fe}.detail-domain-title{flex:0 0 auto;color:#275f80;font-weight:700;line-height:26px}.detail-domain-list{display:flex;flex-wrap:wrap;gap:6px}.detail-domain-badge{display:inline-block;padding:4px 9px;border-radius:13px;background:#fff;border:1px solid #a9d2e8;color:#126b9b;font-weight:600}.detail-order-domain{display:inline-block;margin-left:6px;padding:3px 8px;border-radius:11px;background:#fff3cf;color:#8a6200;font-size:12px;font-weight:600}
.operator-domain-detail{min-width:180px;margin-top:7px;padding-top:6px;border-top:1px dashed #bad2e1;font-size:11px;font-weight:400;color:#55788e}.operator-domain-detail strong,.operator-domain-detail span{display:block;margin-top:3px;overflow-wrap:anywhere}.operator-domain-detail strong{color:#245f85}
.department-multi-dropdown{position:relative;min-width:300px}.department-multi-toggle{display:flex;width:100%;min-height:38px;align-items:center;gap:6px;padding:4px 30px 4px 6px;border:1px solid #d6e2eb;border-radius:6px;background:#fff;color:#3f5d73;text-align:left;position:relative}.department-multi-toggle .caret{position:absolute;right:11px;top:16px}.department-tags{display:flex;flex-wrap:wrap;gap:4px}.department-tag{display:inline-flex;align-items:center;gap:5px;padding:4px 7px;border:1px solid #b9dcf1;border-radius:5px;background:#eaf6fd;color:#2584bc;white-space:nowrap}.department-tag-remove{border:0;background:transparent;color:#72a9c9;padding:0;font-size:14px;line-height:1}.department-placeholder{padding:3px 5px;color:#7d91a0}.department-multi-menu{width:520px;padding:0;border:1px solid #8bc3e7;border-radius:7px;overflow:hidden;box-shadow:0 8px 22px rgba(25,58,85,.15)}.department-cascade{display:grid;grid-template-columns:220px minmax(0,1fr);height:min(360px,calc(100vh - 230px));min-height:230px}.department-groups,.department-children{min-height:0;overflow-x:hidden;overflow-y:auto;-webkit-overflow-scrolling:touch}.department-groups{border-right:1px solid #b9d9ed;background:#f8fbfd}.department-group,.department-multi-option{display:flex;align-items:center;gap:9px;margin:0;padding:10px 13px;color:#36576e;font-weight:400;cursor:pointer}.department-group{justify-content:space-between}.department-group:hover,.department-group.active,.department-multi-option:hover{background:#eaf6fd;color:#2584bc}.department-group-main{display:flex;align-items:center;gap:9px}.department-group input,.department-multi-option input{margin:0}.department-child-panel{display:none;min-height:100%}.department-child-panel.active{display:block}.department-multi-actions{display:grid;grid-template-columns:1fr 1fr;border-top:1px solid #d9e8f2}.department-multi-select-all,.department-multi-clear{display:block;width:100%;border:0;background:#fff;padding:9px 13px;color:#3383b2;text-align:left}.department-multi-select-all{border-right:1px solid #d9e8f2}.department-multi-select-all:hover,.department-multi-clear:hover{background:#f2f9fd}
.assistant-report-filter{position:relative;z-index:50;overflow:visible}.assistant-report-filter .box-body{overflow:visible}.department-multi-dropdown.open{z-index:1001}.department-multi-menu{z-index:1002;background:#fff}.report-kpis,.assistant-report-box{position:relative;z-index:1}
.dashboard-scope-box{border:0;border-radius:11px;box-shadow:0 4px 16px rgba(27,62,91,.09);overflow:hidden}.dashboard-scope-box .box-header{padding:14px 18px;background:linear-gradient(135deg,#f5fbff,#eef7fc)}.dashboard-scope-box .box-title{color:#1e587c;font-weight:600}.dashboard-scope-body{padding:16px 18px!important}.dashboard-scope-account{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;margin-bottom:14px}.dashboard-scope-account .form-group{margin:0}.dashboard-scope-account label{display:block;color:#607789;font-size:12px;margin-bottom:6px}.dashboard-scope-account select{min-width:260px;height:38px;border-radius:6px}.dashboard-scope-departments{display:flex;flex-wrap:wrap;gap:9px}.dashboard-scope-option{display:flex;align-items:center;gap:7px;margin:0;padding:9px 12px;border:1px solid #d5e4ee;border-radius:7px;background:#f8fbfd;color:#365c75;font-weight:400;cursor:pointer}.dashboard-scope-option:has(input:checked){border-color:#69b5e3;background:#eaf6fd;color:#1977ad}.dashboard-scope-option input{margin:0}.dashboard-scope-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;padding-top:13px;border-top:1px solid #edf1f4}.dashboard-scope-help{color:#788c9b;font-size:12px}
.report-enlarge-button{float:right;margin-left:8px;border-radius:6px}.report-enlarge-button i{margin-right:5px}.report-enlarge-modal{padding:0!important}.report-enlarge-modal .modal-dialog{width:calc(100vw - 16px);height:calc(100vh - 16px);margin:8px auto}.report-enlarge-modal .modal-content{height:100%;display:flex;flex-direction:column;border:0;border-radius:10px;overflow:hidden}.report-enlarge-modal .modal-header{flex:0 0 auto;padding:10px 16px;background:linear-gradient(135deg,#173b5e,#2f79a8);color:#fff}.report-enlarge-modal .modal-header .close{color:#fff;opacity:.9}.report-enlarge-modal .modal-body{position:relative;flex:1 1 auto;min-height:0;padding:6px;overflow:auto;background:#eef4f8}.report-screenshot-stage{position:relative;display:inline-block;min-width:100%;vertical-align:top;transform-origin:top left;background:#fff;box-shadow:0 2px 12px rgba(22,58,86,.15)}.report-enlarge-modal .report-table{min-width:3040px;font-size:12px}.report-enlarge-modal .report-table.details-collapsed{min-width:1450px}.report-enlarge-modal .report-table th,.report-enlarge-modal .report-table td{padding:4px 5px!important}.report-enlarge-modal .report-table th,.report-enlarge-modal .report-table tfoot td{position:static}.report-scale-note{margin-left:12px;font-size:12px;font-weight:400;opacity:.82}.report-screenshot-mode{float:right;margin-right:34px}.report-screenshot-mode .btn{border-color:rgba(255,255,255,.55);background:rgba(255,255,255,.12);color:#fff}.report-screenshot-mode .btn.active{background:#fff;color:#24638d;border-color:#fff}
.report-enlarge-modal .report-table.details-collapsed{width:calc(100vw - 40px);min-width:calc(100vw - 40px)}
.report-image-download{float:right;margin-left:8px;border-radius:6px}.report-image-download i{margin-right:5px}.report-image-download[disabled]{opacity:.65}.report-image-render-source{position:fixed!important;left:-100000px!important;top:0!important;z-index:-1!important;max-height:none!important;overflow:visible!important;background:#fff!important}.report-image-render-source .report-table{min-width:4200px!important;width:max-content!important;font-size:16px!important}.report-image-render-source .report-table th,.report-image-render-source .report-table td{position:static!important;padding:11px 9px!important;line-height:1.5!important}.report-image-render-source .daily-media-metric{font-size:15px!important}.report-image-render-source .order-count-link{color:inherit!important;text-decoration:none!important;font-size:16px!important;pointer-events:none}.report-image-render-source .order-count-link i{display:none}
.report-image-render-source [data-report-column="operator-summary"]{width:290px!important;min-width:290px!important;max-width:290px!important}
.report-image-render-source.report-image-list .report-table{min-width:2600px!important}
.report-image-render-source .report-table [data-report-column="date-range"]{min-width:250px!important}
.report-image-render-source .report-table [data-report-column="shop"]{min-width:180px!important}
.report-image-render-source .report-table [data-report-column="ad-spend"]{min-width:130px!important}
.report-image-render-source.report-image-list [data-report-column="submission-status"],.report-image-render-source.report-image-list tfoot td:last-child{display:none!important}
.report-image-render-source .daily-media-cell{width:700px!important;min-width:700px!important;max-width:700px!important}.report-image-render-source .daily-media-item{grid-template-columns:160px 105px 210px 105px!important;gap:12px!important;padding:8px 10px!important}.report-image-render-source .daily-media-name{overflow:visible!important;text-overflow:clip!important}
.department-multi-search{position:relative;padding:9px 10px;border-bottom:1px solid #d9e8f2;background:#fff}.department-multi-search i{position:absolute;top:20px;left:21px;color:#79a2bb}.department-multi-search input{width:100%;height:34px;padding:6px 9px 6px 29px;border:1px solid #bdd8e9;border-radius:5px;outline:0}.department-multi-search input:focus{border-color:#4da5d3;box-shadow:0 0 0 2px rgba(77,165,211,.12)}.department-search-hidden{display:none!important}.operator-search-select{min-width:180px}.operator-search-select+.select2-container{min-width:180px}.operator-search-select+.select2-container .select2-selection--single{height:38px;border-color:#d6e2eb;border-radius:6px}.operator-search-select+.select2-container .select2-selection__rendered{line-height:36px;color:#3f5d73}.operator-search-select+.select2-container .select2-selection__arrow{height:36px}
.dashboard-mode-switch{display:flex;gap:10px;margin:0 0 16px}.dashboard-mode-switch button{flex:1;min-height:66px;border:2px solid #b9d7e8;border-radius:10px;background:#f7fbfe;color:#37617a;font-size:18px;font-weight:700}.dashboard-mode-switch button small{display:block;margin-top:4px;font-size:12px;font-weight:400}.dashboard-mode-switch button.active{border-color:#1989c5;background:linear-gradient(135deg,#278fc4,#176da5);color:#fff}.personal-report-table{min-width:1150px}.personal-report-table th,.personal-report-table td{white-space:nowrap}.personal-name.continuous-loss-7{color:#d69b00;font-weight:800}.personal-name.continuous-loss-14{color:#d93025;font-weight:800}.personal-profit-positive{color:#15805b;font-weight:700}.personal-profit-negative{color:#d93025;font-weight:700}.continuous-loss-summary{border-top:0;border-right:0;border-bottom:0;border-left-color:#d93025;text-align:left;cursor:pointer}.continuous-loss-summary:hover{background:#fff6f5;box-shadow:0 5px 16px rgba(180,45,45,.14)}.continuous-loss-summary strong{color:#d93025}.continuous-loss-summary small{display:block;margin-top:5px;color:#a94442;line-height:1.5}.continuous-loss-summary .click-hint{color:#39799f}.continuous-loss-7-count{color:#d69b00!important}.continuous-loss-14-count{color:#d93025!important}.operator-summary-cell{min-width:170px;line-height:1.45}.operator-summary-cell .operator-summary-name{display:block;margin-top:5px;font-weight:700;color:#214f6d}.operator-summary-cell .operator-summary-days{display:block;margin-top:3px;color:#73899a;font-size:12px}.operator-summary-cell .employment-resigned,.operator-summary-cell .team-position{margin-top:4px;margin-left:0}.operator-summary-cell{min-width:190px!important;text-align:left!important}.operator-summary{display:block}.operator-summary-primary{display:flex;align-items:center;gap:6px;min-height:22px}.operator-summary-cell .operator-summary-name{display:inline-block;margin:0;font-size:14px;line-height:22px;color:#173f5c}.operator-summary-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:6px}.operator-summary-meta .department-badge{padding:3px 7px;font-size:11px;line-height:16px}.operator-summary-cell .operator-summary-days{display:inline-flex;align-items:center;gap:4px;margin:0;color:#71889a;font-size:11px;white-space:nowrap}.operator-summary-days i{color:#3d8eb9}.assistant-operation-report-template.subscription-performance-mode .report-kpis{grid-template-columns:repeat(6,minmax(130px,1fr))!important}.assistant-operation-report-template .assistant-report-box,.assistant-operation-report-template .report-table-wrap{width:100%!important;max-width:none!important}#assistant-report-table{width:100%!important}#assistant-report-table.details-collapsed{width:100%!important;min-width:100%!important}@media(max-width:640px){.dashboard-mode-switch{flex-direction:column}}
.personal-trend-panel{margin-top:18px;padding:16px 18px;border:1px solid #d7e6f0;border-radius:10px;background:linear-gradient(180deg,#fafdff,#f3f8fc)}.personal-trend-header{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.personal-trend-header h4{margin:0;color:#173d5f;font-size:16px;font-weight:700}.personal-trend-legend{display:flex;align-items:center;gap:14px;flex-wrap:wrap;color:#607789;font-size:12px}.personal-trend-legend span{display:inline-flex;align-items:center;gap:5px}.personal-trend-legend i{display:inline-block;width:18px;height:3px;border-radius:2px}.personal-trend-chart{width:100%;min-width:720px;height:300px}.personal-trend-chart svg{display:block;width:100%;height:100%;overflow:visible}.personal-trend-grid{stroke:#d9e5ed;stroke-width:1}.personal-trend-zero{stroke:#9db2c1;stroke-width:1.5;stroke-dasharray:5 4}.personal-trend-axis-label{fill:#758b9b;font-size:11px}.personal-trend-line{fill:none;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}.personal-trend-point{stroke:#fff;stroke-width:2}.personal-detail-table-wrap{overflow-x:auto}
.operator-summary-primary .employment-resigned,.operator-summary-primary .team-position{margin:0}.assistant-operation-report-template{width:100%;max-width:none}.assistant-operation-report-template .assistant-report-box{width:100%!important;max-width:none!important}.assistant-operation-report-template .report-table-wrap{display:block;position:relative;width:100%!important;max-width:none!important;max-height:none!important;padding:0!important;overflow-x:auto!important;overflow-y:visible!important}.assistant-operation-report-template .report-table>thead{position:relative;z-index:6;will-change:transform}.assistant-operation-report-template .report-table>thead>tr>th{box-shadow:inset 0 -1px 0 #bfd4e2}.assistant-operation-report-template .report-table{width:100%!important;max-width:none!important;margin:0!important}.assistant-operation-report-template .personal-report-table,#assistant-report-table.details-collapsed{width:100%!important;min-width:100%!important}.assistant-operation-report-template .report-table>thead>tr>th:last-child,.assistant-operation-report-template .report-table>tbody>tr>td:last-child,.assistant-operation-report-template .report-table>tfoot>tr>td:last-child{border-right:0!important}.assistant-operation-report-template .report-table-wrap.report-image-render-source{max-height:none!important;overflow:visible!important}@media(max-width:1400px){.assistant-operation-report-template.subscription-performance-mode .report-kpis{grid-template-columns:repeat(3,minmax(130px,1fr))!important}}@media(max-width:800px){.assistant-operation-report-template.subscription-performance-mode .report-kpis{grid-template-columns:repeat(2,minmax(130px,1fr))!important}}@media(max-width:520px){.assistant-operation-report-template.subscription-performance-mode .report-kpis{grid-template-columns:1fr!important}}
.assistant-operation-report-template{padding:12px 14px 24px!important}.assistant-operation-report-template .assistant-report-filter>.box-body{padding:15px 17px!important}.assistant-operation-report-template .report-template-filter{gap:12px 14px!important}.assistant-operation-report-template .report-template-filter label{margin-bottom:6px!important;font-size:12px!important;font-weight:600!important}.assistant-operation-report-template .report-template-filter .form-control{height:36px!important;border-radius:6px!important}.assistant-operation-report-template .report-filter-actions{margin-top:1px!important;padding-top:11px!important;border-top:1px dashed #dce8f0}.assistant-operation-report-template .report-filter-actions .btn{height:34px;padding:6px 13px;border-radius:5px}.assistant-operation-report-template .report-filter-actions .report-range{height:34px!important;font-size:12px}.assistant-operation-report-template .report-kpis{gap:10px!important;margin:12px 0 14px!important}.assistant-operation-report-template .report-kpi{min-height:76px!important;padding:11px 14px!important;border-radius:8px!important}.assistant-operation-report-template .report-kpi strong{margin-top:4px!important;font-size:20px!important}.assistant-operation-report-template .assistant-report-box>.box-header{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-height:0!important;padding:11px 14px!important;background:linear-gradient(180deg,#fbfdff,#f5f9fc)!important}.assistant-operation-report-template .assistant-report-box .box-title{margin:0 auto 0 0!important;font-size:15px!important;line-height:30px}.assistant-operation-report-template .assistant-report-box .detail-column-toggle,.assistant-operation-report-template .assistant-report-box .report-enlarge-button,.assistant-operation-report-template .assistant-report-box .report-image-download{float:none!important;margin:0!important;border-radius:5px!important}.assistant-operation-report-template .assistant-report-box .report-note{order:10;flex:0 0 100%;margin:0!important;padding:5px 8px!important;font-size:11px!important;line-height:18px}.assistant-operation-report-template .report-table{font-size:12px!important;font-variant-numeric:tabular-nums}.assistant-operation-report-template .report-table>thead>tr>th{height:42px;padding:8px 7px!important;font-size:12px!important;line-height:16px}.assistant-operation-report-template .report-table>tbody>tr>td{padding:9px 7px!important;line-height:1.45}.assistant-operation-report-template .report-table tbody tr{transition:background-color .15s ease}.assistant-operation-report-template .operator-summary-cell{min-width:180px!important;padding-left:12px!important}.assistant-operation-report-template .operator-summary-cell .operator-summary-name{font-size:13px!important}.assistant-operation-report-template .operator-summary-meta{gap:5px!important;margin-top:4px!important}.assistant-operation-report-template .department-badge{padding:2px 7px!important}.assistant-operation-report-template .daily-media-cell{width:330px!important;min-width:330px!important;max-width:360px!important}.assistant-operation-report-template .daily-media-list{min-width:0!important;gap:5px!important}.assistant-operation-report-template .daily-media-item{grid-template-columns:minmax(70px,1fr) 54px 104px 58px!important;gap:5px!important;padding:5px 7px!important}.assistant-operation-report-template .roi-tier{min-width:42px;padding:3px 7px}.assistant-operation-report-template .submission-badge{padding:3px 8px;font-size:11px}.assistant-operation-report-template .report-table-wrap{border-radius:0 0 9px 9px}.assistant-operation-report-template .report-table>tfoot>tr>td{padding:9px 7px!important}@media(max-width:1200px){.assistant-operation-report-template{padding:10px!important}.assistant-operation-report-template .assistant-report-box>.box-header{align-items:flex-start}.assistant-operation-report-template .assistant-report-box .box-title{flex:0 0 100%}.assistant-operation-report-template .report-template-filter{grid-template-columns:repeat(2,minmax(160px,1fr))!important}}@media(max-width:650px){.assistant-operation-report-template{padding:8px!important}.assistant-operation-report-template .report-template-filter{grid-template-columns:1fr!important}.assistant-operation-report-template .report-filter-actions{justify-content:flex-start!important}.assistant-operation-report-template .assistant-report-box .report-image-download span{display:none}}
.report-excel-download{float:none!important;margin:0!important;border-radius:5px!important}.report-excel-download.is-exporting{pointer-events:none;opacity:.65}.excel-export-progress-overlay{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(13,35,52,.52);backdrop-filter:blur(2px)}.excel-export-progress-overlay[hidden]{display:none}.excel-export-progress-card{width:min(440px,calc(100vw - 36px));padding:24px 26px;border-radius:13px;background:#fff;box-shadow:0 18px 55px rgba(9,32,49,.3)}.excel-export-progress-title{display:flex;align-items:center;gap:10px;margin:0 0 8px;color:#173d5f;font-size:18px;font-weight:700}.excel-export-progress-title i{color:#1f93ca}.excel-export-progress-status{min-height:20px;margin-bottom:14px;color:#667f91;font-size:13px}.excel-export-progress-track{height:12px;overflow:hidden;border-radius:8px;background:#e8f0f5}.excel-export-progress-bar{width:0;height:100%;border-radius:8px;background:linear-gradient(90deg,#2595ca,#36b779);transition:width .35s ease}.excel-export-progress-meta{display:flex;justify-content:space-between;margin-top:8px;color:#79909f;font-size:12px}.excel-export-progress-tip{margin-top:15px;padding-top:12px;border-top:1px solid #edf2f5;color:#8294a1;font-size:12px;line-height:1.55}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-advertising-review-list.css') }}?v=20261124-2">
@if ($useReportShortcuts)
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
@endif
<link rel="stylesheet" href="{{ asset('css/assistant-operation-report-template.css') }}?v=20261204-3">
<link rel="stylesheet" href="{{ asset('css/shopify-subscription-report.css') }}?v=20261217-1">
@endpush

@section('content')
<section class="content-header"><h1>Shopify订阅报表 <small>查看已绑定运营部门的完整报表数据</small></h1></section>
<section class="content assistant-review-template assistant-operation-report-template {{ $isPersonalMode ? 'subscription-personal-mode' : 'subscription-performance-mode' }}">
    @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if($isDashboard)<div class="dashboard-mode-switch" role="group"><button type="button" class="{{ $isPersonalMode ? 'active' : '' }}" data-dashboard-mode="personal"><i class="fa fa-user"></i>个人模式<small>按人员查看订阅项目核心业绩</small></button><button type="button" class="{{ !$isPersonalMode && !$isDepartmentMode ? 'active' : '' }}" data-dashboard-mode="performance"><i class="fa fa-bar-chart"></i>业绩模式<small>查看当前订阅项目业绩明细</small></button><button type="button" class="{{ $isDepartmentMode ? 'active' : '' }}" data-dashboard-mode="department"><i class="fa fa-sitemap"></i>部门汇总<small>按运营部门合并统计</small></button></div>@endif
    <div class="box assistant-report-filter assistant-review-filter-card"><div class="box-body">
        <form method="get" action="{{ $reportIndexUrl }}" class="report-toolbar report-template-filter {{ $useReportShortcuts ? 'flt assistant-subscription-filter' : '' }}" id="assistant-report-filter" @if ($useReportShortcuts) data-subscription-date-filter @endif>
            @if($sortBy)<input type="hidden" name="sort_by" value="{{ $sortBy }}"><input type="hidden" name="sort_direction" value="{{ $sortDirection }}">@endif
            @if ($useReportShortcuts)
                <input type="hidden" name="date_range" value="{{ $dateRange }}">
            @else
            <div class="form-group standard-mode-setting"><label>时间范围</label><select class="form-control" name="date_range"><option value="today" @selected($dateRange==='today')>今天</option><option value="yesterday" @selected($dateRange==='yesterday')>昨天</option><option value="last_7_days" @selected($dateRange==='last_7_days')>近 7 天</option><option value="last_15_days" @selected($dateRange==='last_15_days')>近 15 天</option><option value="last_30_days" @selected($dateRange==='last_30_days')>近 30 天</option><option value="this_month" @selected($dateRange==='this_month')>本月</option><option value="last_month" @selected($dateRange==='last_month')>上月</option><option value="custom" @selected($dateRange==='custom')>自定义时间</option></select></div>
            @endif
            @if($isDashboard)<div class="form-group personal-mode-setting"><label>时间范围</label><select class="form-control personal-range-select" name="personal_range" data-range-end="{{ \Carbon\Carbon::now($timezone)->subDays(2)->format('Y-m-d') }}"><option value="7" @selected($personalRangeMode==='7')>过去 7 天</option><option value="14" @selected($personalRangeMode==='14')>过去 14 天</option><option value="custom" @selected($personalRangeMode==='custom')>自定义时间</option></select></div>@endif
            @if ($useReportShortcuts)<div class="flt-time-range form-group">@endif
                <div class="form-group"><label for="assistant-report-date-from">{{ $reportText('date_from') }}</label><input id="assistant-report-date-from" class="form-control" type="date" name="date_from" value="{{ $dateFrom }}" onchange="this.form.querySelector('[name=date_range]').value='custom'"></div>
                <div class="form-group"><label for="assistant-report-date-to">{{ $reportText('date_to') }}</label><input id="assistant-report-date-to" class="form-control" type="date" name="date_to" value="{{ $dateTo }}" onchange="this.form.querySelector('[name=date_range]').value='custom'"></div>
            @if ($useReportShortcuts)</div>@endif
            <div class="form-group" id="assistant-report-timezone-field" @if($isTimezoneRoiMode) hidden @endif><label for="assistant-report-timezone">{{ $reportText('timezone') }}</label><select class="form-control" id="assistant-report-timezone" name="timezone" @disabled($isTimezoneRoiMode)>@foreach($timezoneOptions as $value=>$label)<option value="{{$value}}" @selected($timezone===$value)>{{$label}}</option>@endforeach</select></div>
            <div class="form-group"><label for="assistant-report-departments">{{ $reportText('departments') }}</label><select class="form-control" id="assistant-report-departments" name="operation_department_ids[]" multiple data-filter-multiselect data-select-all-text="{{ __('assistant.domain_stores.filters.select_all_values') }}" data-clear-text="{{ __('assistant.domain_stores.filters.clear_values') }}" data-placeholder="{{ $reportText('all_departments') }}" data-search-placeholder="{{ $reportText('search_departments') }}" data-no-results="{{ $reportText('no_departments') }}">@foreach($departments as $department)<option value="{{ $department->id }}" @selected(in_array((int)$department->id,$selectedDepartmentIds,true))>{{ $department->name }}</option>@endforeach</select></div>
            <div class="form-group"><label for="assistant-report-operator">{{ $reportText('operators') }}</label><select class="form-control" name="operator_user_id" id="assistant-report-operator" data-placeholder="{{ $reportText('all_operators') }}" data-search-placeholder="{{ $reportText('search_operators') }}" data-no-results="{{ $reportText('no_operators') }}"><option value="">{{ $reportText('all_operators') }}</option>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @if($isOperationPortal) data-departments="{{ $operator->departments->pluck('id')->intersect($departments->modelKeys())->implode(',') }}" @endif @selected($selectedOperatorId === (int)$operator->id)>{{ $operator->name ?: $operator->username }}{{ $operator->employment_status === 'resigned' ? ' ('.$reportText('resigned').')' : '' }}</option>@endforeach</select></div>
            @unless($isOperationPortal)<div class="form-group"><label>{{ $reportText('resigned_operators') }}</label><select class="form-control" name="exclude_resigned"><option value="0" @selected(!$excludeResigned)>{{ $reportText('include_resigned') }}</option><option value="1" @selected($excludeResigned)>{{ $reportText('exclude_resigned') }}</option></select></div>@endunless
            @if($isDashboard)<input type="hidden" name="display_mode" id="subscription-display-mode" value="{{ $selectedDataMode }}"><div class="form-group personal-mode-setting"><label>盈利系数</label><input class="form-control" type="number" name="profit_coefficient" min="0.0001" max="1000000" step="any" value="{{ $profitCoefficient }}"></div>@else<div class="form-group"><label for="assistant-report-data-mode">{{ $reportText('display_mode') }}</label><select class="form-control" id="assistant-report-data-mode" name="display_mode"><option value="performance" @selected($selectedDataMode==='performance')>{{ $reportText('performance_mode') }}</option>@unless($isOperationPortal)<option value="team" @selected($selectedDataMode==='team')>{{ $reportText('team_mode') }}</option>@endunless<option value="department" @selected($selectedDataMode==='department')>部门汇总</option><option value="timezone_roi" @selected($selectedDataMode==='timezone_roi')>账户时区ROI模式</option></select></div>@endif
            @if ($useReportShortcuts)
                <div class="report-filter-actions assistant-subscription-actions">
                    <div class="assistant-subscription-shortcuts" role="group" aria-label="{{ $reportText('quick_dates') }}">
                        <span>{{ $reportText('quick_dates') }}</span>
                        @foreach (__('assistant.subscription_report.ranges') as $key => $label)
                            <button type="button" class="flt-btn" data-report-date-range="{{ $key }}" aria-pressed="{{ $dateRange === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="assistant-subscription-submit">
                        <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ $reportText('query') }}</button>
                        <a class="flt-btn" href="{{ $reportIndexUrl }}"><i class="fa fa-refresh" aria-hidden="true"></i> {{ $reportText('reset') }}</a>
                    </div>
                </div>
            @else
                <div class="report-filter-actions"><span class="report-range">{{ $dateFrom === $dateTo ? $dateFrom : $dateFrom.' 至 '.$dateTo }}</span><button class="btn btn-primary"><i class="fa fa-search"></i> 查询报表</button><a class="btn btn-default" href="{{ $reportIndexUrl }}"><i class="fa fa-refresh"></i> 重置</a></div>
            @endif
        </form>
    </div></div>

    @if($isTimezoneRoiMode)<div class="report-note" style="margin-bottom:10px"><i class="fa fa-clock-o"></i> 时区 ROI 模式：每天按实际广告花费最高的账号时区统计业绩；该账号未填写时区时显示“缺少账号时区”，并暂不计算 ROI。</div>@endif

    @if ($useReportShortcuts)
        <section class="assistant-subscription-overview" aria-label="{{ $reportText('overview') }}">
            <div class="flt-stat-grid assistant-subscription-kpis">
                @foreach ([
                    ['first_total_orders', 'fa-list-alt', 'blue'],
                    ['first_total_revenue', 'fa-usd', 'cyan'],
                    ['first_average_order_value', 'fa-shopping-cart', 'blue'],
                    ['first_total_cost', 'fa-calculator', 'gray'],
                    ['actual_ad_spend', 'fa-bullhorn', 'orange'],
                    ['first_profit', 'fa-line-chart', $totals['first_profit'] >= 0 ? 'green' : 'orange'],
                ] as [$key, $icon, $tone])
                    <article class="flt-stat" data-stat-tone="{{ $tone }}">
                        <span class="flt-stat-icon"><i class="fa {{ $icon }}" aria-hidden="true"></i></span>
                        <div>
                            <h3>{{ $reportText($key) }}</h3>
                            <p>
                                @if ($key === 'first_total_orders')
                                    <strong>{{ (int) $totals[$key] }}</strong><span>{{ $reportText('order_unit') }}</span>
                                @else
                                    <strong @class(['profit-positive' => $key === 'first_profit' && $totals[$key] >= 0, 'profit-negative' => $key === 'first_profit' && $totals[$key] < 0])>{{ $totals[$key] === null ? '—' : '$'.number_format($totals[$key], 2) }}</strong>
                                @endif
                            </p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @else
    <div class="report-kpis">
        <div class="report-kpi"><span>首单合计</span><strong>{{ (int)$totals['first_total_orders'] }} 单</strong></div>
        <div class="report-kpi"><span>首单营业额</span><strong>${{ number_format($totals['first_total_revenue'],2) }}</strong></div>
        <div class="report-kpi"><span>首单客单价</span><strong>{{ $totals['first_average_order_value'] !== null ? '$'.number_format($totals['first_average_order_value'],2) : '—' }}</strong></div>
        <div class="report-kpi"><span>首单总成本</span><strong>${{ number_format($totals['first_total_cost'],2) }}</strong></div>
        <div class="report-kpi"><span>实际广告费</span><strong>${{ number_format($totals['actual_ad_spend'],2) }}</strong></div>
        <div class="report-kpi"><span>首单盈利</span><strong class="{{ $totals['first_profit'] >= 0 ? 'profit-positive' : 'profit-negative' }}">${{ number_format($totals['first_profit'],2) }}</strong></div>
@if($isPersonalMode)
            @php
                $continuousLossRows = $personalRows->where('continuous_loss', true);
            @endphp
            <button type="button" class="report-kpi continuous-loss-summary" data-toggle="modal" data-target="#subscriptionContinuousLossModal"><span>连续 7 天 / 14 天亏损人数</span><strong><span class="continuous-loss-7-count">{{ $personalRows->where('continuous_loss_7',true)->count() }}</span> / <span class="continuous-loss-14-count">{{ $personalRows->where('continuous_loss_14',true)->count() }}</span> 人</strong><small>{{ $continuousLossRows->isNotEmpty() ? $continuousLossRows->pluck('operator_name')->join('、') : '暂无连续亏损人员' }}</small><small class="click-hint"><i class="fa fa-eye"></i> 点击查看具体内容</small></button>
        @endif
    </div>

    @endif

    @if($isDepartmentMode)
        @include('portals.assistant.operation-reports.partials.department-summary')
    @elseif($isPersonalMode)
    <div class="report-note" style="margin-bottom:10px"><i class="fa fa-user"></i> 个人模式统计 {{ $dateFrom }} 至 {{ $dateTo }}。每日盈亏＝当天首单总营业额 ÷ {{ number_format($profitCoefficient,2) }} − 当天广告费；筛选区间内连续亏损达到 7 天或 14 天时姓名标红。</div>
    <div class="box assistant-report-box"><div class="box-header with-border"><h3 class="box-title">个人业绩汇总</h3></div><div class="box-body no-padding report-table-wrap"><table class="table table-bordered table-hover report-table personal-report-table"><thead><tr><th>人员信息</th><th>首单订阅单量</th><th>首单总量</th><th>首单订阅率</th><th>广告费($)</th><th>首单总营业额($)</th><th>首单总成本($)</th><th>媒体 / 单量 / 广告 / ROI</th><th>首单总 ROI</th><th>操作</th></tr></thead><tbody>
    @forelse($personalRows as $row)<tr><td class="identity operator-summary-cell"><div class="operator-summary"><div class="operator-summary-primary"><span class="operator-summary-name personal-name {{ $row['continuous_loss_14'] ? 'continuous-loss-14' : ($row['continuous_loss_7'] ? 'continuous-loss-7' : '') }}" @if($row['continuous_loss']) title="筛选区间内连续亏损达到 {{ $row['continuous_loss_14'] ? 14 : 7 }} 天" @endif>{{ $row['operator_name'] }}</span>@if($row['is_resigned'])<span class="employment-resigned">离职</span>@endif</div><div class="operator-summary-meta"><span class="department-badge">{{ $row['operation_department_name'] }}</span><span class="operator-summary-days"><i class="fa fa-calendar-check-o"></i> 入职 {{ $row['calculation_days'] === null ? '—' : $row['calculation_days'].' 天' }}</span></div></div>
        @if($isTimezoneRoiMode)
            @include('portals.assistant.partials.roi-statistics-timezone', [
                'operatorId' => $row['operator_user_id'], 'from' => $dateFrom,
                'to' => $dateTo, 'fallback' => $timezone,
            ])
        @endif
    </td><td class="number">{{ $row['first_subscription_orders'] }}</td><td class="number">{{ $row['first_total_orders'] }}</td><td class="text-center">{{ $row['first_subscription_rate'] !== null ? number_format($row['first_subscription_rate']*100,2).'%' : '—' }}</td><td class="money">{{ number_format($row['actual_ad_spend'],2) }}</td><td class="money">{{ number_format($row['first_total_revenue'],2) }}</td><td class="money">{{ number_format($row['first_total_cost'],2) }}</td><td class="daily-summary-cell daily-media-cell"><div class="daily-media-list">@foreach($row['media_names'] as $mediaIndex => $media)@php
        $mediaRoi = $row['media_rois'][$mediaIndex] ?? null;
    @endphp<div class="daily-media-item"><strong class="daily-media-name">{{ $media }}</strong><span class="daily-media-metric">单量 <b>{{ (int)($row['media_order_counts'][$mediaIndex]??0) }}</b></span><span class="daily-media-metric daily-media-spend">广告费 <b>${{ number_format((float)($row['media_ad_spends'][$mediaIndex]??0),2) }}</b></span><span class="daily-media-metric">ROI <b class="roi-tier {{ $row['media_roi_classes'][$mediaIndex]??'' }}">{{ $mediaRoi!==null?number_format($mediaRoi,2):'—' }}</b></span></div>@endforeach</div></td><td class="text-center"><span class="roi-tier {{ $row['first_roi_class'] }}">{{ $row['first_roi']!==null?number_format($row['first_roi'],2):'—' }}</span>@if($isTimezoneRoiMode&&!empty($row['roi_timezone_missing']))<small style="display:block;margin-top:5px;color:#c46b19">缺少账号时区</small>@endif</td><td class="text-center"><button type="button" class="btn btn-info btn-xs personal-detail-button" data-personal-index="{{ $loop->index }}"><i class="fa fa-eye"></i> 查看详情</button></td></tr>@empty<tr><td colspan="10" class="empty-report"><i class="fa fa-inbox fa-2x"></i><br><br>当前查询范围没有可统计的个人数据</td></tr>@endforelse
    </tbody></table></div></div>
    <div class="modal fade" id="subscriptionPersonalDetailModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title" id="subscriptionPersonalDetailTitle">个人每日数据</h4></div><div class="modal-body table-responsive" id="subscriptionPersonalDetailBody"></div></div></div></div>
    <div class="modal fade" id="subscriptionContinuousLossModal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><i class="fa fa-exclamation-triangle text-red"></i> 连续 7 天 / 14 天亏损人员</h4></div><div class="modal-body table-responsive"><table class="table table-bordered table-striped"><thead><tr><th>运营部门</th><th>人名</th><th>连续亏损</th><th>期间盈亏</th><th>操作</th></tr></thead><tbody>@foreach($personalRows as $personalIndex => $lossRow)@if($lossRow['continuous_loss'])<tr><td>{{ $lossRow['operation_department_name'] }}</td><td class="{{ $lossRow['continuous_loss_14'] ? 'continuous-loss-14-count' : 'continuous-loss-7-count' }}">{{ $lossRow['operator_name'] }}</td><td>{{ $lossRow['continuous_loss_14'] ? '14 天' : '7 天' }}</td><td class="text-right personal-profit-negative">${{ number_format($lossRow['profit'],2) }}</td><td class="text-center"><button type="button" class="btn btn-info btn-xs personal-detail-button" data-personal-index="{{ $personalIndex }}" data-dismiss-loss-modal="1"><i class="fa fa-eye"></i> 查看详情</button></td></tr>@endif @endforeach @if($continuousLossRows->isEmpty())<tr><td colspan="5" class="text-center text-muted">暂无连续亏损人员</td></tr>@endif</tbody></table></div></div></div></div>
    @else
    @if ($useReportShortcuts)
        <div class="report-note subscription-list-note">
            <span>{{ __('assistant.subscription_report.list.note') }}</span>
            <span class="subscription-list-roi"><strong>{{ __('assistant.subscription_report.list.roi') }}</strong>
                <span class="roi-tier roi-excellent">{{ __('assistant.subscription_report.list.roi_excellent') }}</span>
                <span class="roi-tier roi-good">1.3～1.6</span>
                <span class="roi-tier roi-warning">1.1～1.3</span>
                <span class="roi-tier roi-danger">＜1.1</span>
            </span>
        </div>
    @endif
    <div class="box assistant-report-box subscription-results">
        <div class="box-header with-border {{ $useReportShortcuts ? 'subscription-list-toolbar' : '' }}">
            @unless ($useReportShortcuts)<h3 class="box-title">营业额数据</h3>@endunless
            @if(!empty($exportSummaryUrl))
            <a class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-success btn-sm' }} report-excel-download" href="{{ $exportSummaryUrl }}" data-export-label="列表数据"><i class="fa fa-file-excel-o"></i><span>{{ $useReportShortcuts ? __('assistant.subscription_report.list.export_summary') : '导出列表数据' }}</span></a>
            <a class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-success btn-sm' }} report-excel-download" href="{{ $exportDetailUrl }}" data-export-label="列表明细"><i class="fa fa-file-excel-o"></i><span>{{ $useReportShortcuts ? __('assistant.subscription_report.list.export_detail') : '导出列表明细' }}</span></a>
            @endif
            <button type="button" class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-success btn-sm' }} report-image-download" data-report-image-download="detail" data-date-from="{{ $dateFrom }}" data-date-to="{{ $dateTo }}" data-timezone="{{ $timezone }}"><i class="fa fa-download"></i><span>{{ $useReportShortcuts ? __('assistant.subscription_report.list.image_detail') : '下载明细图片' }}</span></button>
            <button type="button" class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-info btn-sm' }} report-image-download" data-report-image-download="list" data-date-from="{{ $dateFrom }}" data-date-to="{{ $dateTo }}" data-timezone="{{ $timezone }}"><i class="fa fa-download"></i><span>{{ $useReportShortcuts ? __('assistant.subscription_report.list.image_list') : '下载列表图片' }}</span></button>
            <button type="button" class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-info btn-sm' }}" id="subscriptionDepartmentImageDownload"><i class="fa fa-sitemap"></i><span>下载部门汇总</span></button>
            <button type="button" class="{{ $useReportShortcuts ? 'flt-btn flt-primary' : 'btn btn-primary btn-sm' }} report-enlarge-button" data-toggle="modal" data-target="#assistantReportEnlargeModal"><i class="fa fa-expand"></i>{{ $useReportShortcuts ? __('assistant.subscription_report.list.enlarge') : '放大查看' }}</button>
            <button type="button" class="{{ $useReportShortcuts ? 'flt-btn' : 'btn btn-default btn-sm' }} detail-column-toggle" data-table="assistant-report-table"
                @if ($useReportShortcuts)
                    data-show-label="{{ __('assistant.subscription_report.list.show_details') }}"
                    data-hide-label="{{ __('assistant.subscription_report.list.hide_details') }}"
                @endif
            ><i class="fa fa-columns"></i><span>{{ $useReportShortcuts ? __('assistant.subscription_report.list.show_details') : '显示明细列' }}</span></button>
            @unless ($useReportShortcuts)<div class="report-note">订单业绩不受广告费是否提报影响，绑定运营部门的订单都会显示；广告费和 ROI 仅在审核通过后计入。　<b>ROI：</b><span class="roi-tier roi-excellent">＞1.6 优秀</span> <span class="roi-tier roi-good">1.3～1.6</span> <span class="roi-tier roi-warning">1.1～1.3</span> <span class="roi-tier roi-danger">＜1.1</span></div>@endunless
        </div>
        <div class="box-body no-padding report-table-wrap"><table class="table table-bordered table-hover report-table details-collapsed {{ $useReportShortcuts ? 'subscription-list-table' : '' }}" id="assistant-report-table">
            <thead>
                <tr>
                    <th data-report-column="date-range">统计范围</th>
                    <th data-report-column="operator-summary">人员信息</th>
                    <th class="detail-shop-column" data-report-column="shop">店铺域名</th>
                    <th data-report-column="ad-spend" data-list-width="money">广告费($)</th>
                    <th data-list-width="sort">首单订阅单量 <a class="report-sort-button {{ $sortBy === 'first_subscription_orders' ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['sort_by' => 'first_subscription_orders', 'sort_direction' => $sortBy === 'first_subscription_orders' && $sortDirection === 'desc' ? 'asc' : 'desc']) }}" title="按首单订阅单量排序"><i class="fa {{ $sortBy === 'first_subscription_orders' && $sortDirection === 'asc' ? 'fa-sort-amount-asc' : 'fa-sort-amount-desc' }}"></i></a></th>
                    <th class="detail-metric-column">首单订阅营业额($)</th>
                    <th class="detail-metric-column">首单普通单量</th>
                    <th class="detail-metric-column">首单普通营业额($)</th>
                    <th class="detail-metric-column">首单合计单量</th>
                    <th class="detail-metric-column" data-report-column="first-total-revenue">首单合计营业额($)</th>
                    <th class="detail-metric-column">首单总采购费($)</th>
                    <th class="detail-metric-column">首单总运费($)</th>
                    <th class="detail-metric-column">首单交易退货费($)</th>
                    <th class="detail-metric-column" data-list-width="money">首单总成本($)</th>
                    <th class="detail-metric-column">续费单量</th>
                    <th class="detail-metric-column">续费营业额($)</th>
                    <th data-list-width="sort">首单总量 <a class="report-sort-button {{ $sortBy === 'first_total_orders' ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['sort_by' => 'first_total_orders', 'sort_direction' => $sortBy === 'first_total_orders' && $sortDirection === 'desc' ? 'asc' : 'desc']) }}" title="按首单总量排序"><i class="fa {{ $sortBy === 'first_total_orders' && $sortDirection === 'asc' ? 'fa-sort-amount-asc' : 'fa-sort-amount-desc' }}"></i></a></th>
                    <th data-list-width="rate">首单订阅率</th>
                    <th data-list-width="wide-money">首单总营业额($)</th>
                    <th data-list-width="money">首单客单价($)</th>
                    <th data-list-width="money">首单总成本($)</th>
                    <th data-list-width="rate">首单总亏损率</th>
                    <th data-report-column="media-breakdown">媒体 / 单量 / 广告费 / ROI</th>
                    <th data-list-width="rate">首单总 ROI</th>
                    <th data-list-width="count">续费单总单量</th>
                    <th data-list-width="wide-money">续费单总营业额($)</th>
                    <th data-report-column="submission-status" data-list-width="status">广告费提报</th>
                </tr>
            </thead>
            <tbody>@forelse($rows as $row)<tr class="report-band-{{ $reportBands[$loop->index] ?? 0 }} {{ ($reportRowspans[$loop->index] ?? 0) === 0 ? 'report-detail-row' : '' }}" @if(! $row['report_actual_ad_spend'] && ! $row['daily_first_total_orders'] && ! $row['daily_first_total_revenue'] && ! $row['daily_first_total_cost'] && ! $row['daily_renewal_orders'] && ! $row['daily_renewal_revenue']) data-image-empty @endif data-roi-timezone="{{ $row['roi_timezone'] ?? '' }}">
                @if (($reportRowspans[$loop->index] ?? 0) > 0)
                    <td class="identity" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="date-range">
                    @if ($useReportShortcuts)
                        <span class="subscription-list-line">{{ $row['date_from'] }}</span>
                        @if ($row['date_from'] !== $row['date_to'])
                            <span class="subscription-list-line">~ {{ $row['date_to'] }}</span>
                        @endif
                    @else
                        {{ $row['date'] }}
                    @endif
                    @if($isTimezoneRoiMode)
                        @include('portals.assistant.partials.roi-statistics-timezone', [
                            'operatorId' => $row['operator_user_id'], 'from' => $row['date_from'],
                            'to' => $row['date_to'], 'fallback' => $timezone,
                        ])
                    @endif
                    </td>
                    <td class="identity operator-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="operator-summary">
                    @if ($useReportShortcuts)
                        @php
                            $teamPosition = $row['team_position'] ?? null;
                            $isResigned = $row['is_resigned'] ?? false;
                        @endphp
                        <div class="subscription-list-line"><span class="subscription-list-label">{{ __('assistant.subscription_report.list.name') }}</span> <strong>{{ $row['operator_name'] }}</strong>
                            @if ($displayMode === 'team' && $teamPosition)
                                <span class="team-position {{ $teamPosition === 'manager' ? 'manager' : '' }}">{{ __('assistant.subscription_report.list.positions.'.(in_array($teamPosition, ['manager', 'deputy'], true) ? $teamPosition : 'member')) }}</span>
                            @endif
                        </div>
                        <div class="subscription-list-line"><span class="subscription-list-label">{{ __('assistant.subscription_report.list.status') }}</span> <span class="staff-state {{ $isResigned ? 'is-resigned' : '' }}">{{ __('assistant.subscription_report.'.($isResigned ? 'resigned' : 'list.active')) }}</span>
                            @if ($row['calculation_days'] !== null)
                                <span class="subscription-list-days">{{ __('assistant.subscription_report.list.days', ['days' => $row['calculation_days']]) }}</span>
                            @endif
                        </div>
                        <div class="subscription-list-line"><span class="subscription-list-label">{{ __('assistant.subscription_report.list.department') }}</span> {{ $row['operation_department_name'] }}</div>
                    @else
                        <div class="operator-summary"><div class="operator-summary-primary"><span class="operator-summary-name">{{ $row['operator_name'] }}</span>@if($row['is_resigned']??false)<span class="employment-resigned">离职</span>@endif @if($displayMode==='team')<span class="team-position {{ $row['team_position']==='manager'?'manager':'' }}">{{ $row['team_position']==='manager'?'负责人':($row['team_position']==='deputy'?'副主管':'组员') }}</span>@endif</div><div class="operator-summary-meta"><span class="department-badge">{{ $row['operation_department_name'] }}</span><span class="operator-summary-days"><i class="fa fa-calendar-check-o"></i> 入职 {{ $row['calculation_days'] === null ? '—' : $row['calculation_days'].' 天' }}</span></div></div>
                    @endif
                    </td>
                @endif
                <td class="identity detail-shop-column" data-report-column="shop">{{ $row['shop_domain'] }}</td>
                @if(($reportRowspans[$loop->index] ?? 0) > 0)<td class="money identity" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="ad-spend">{{ number_format($row['report_actual_ad_spend'],2) }}</td>@endif
                <td class="number primary-subscription-metric"><span class="collapsed-summary">{{ (int)$row['daily_first_subscription_orders'] }}</span><span class="expanded-detail">@if((int)$row['first_subscription_orders']>0)<button class="order-count-link" type="button" data-date-from="{{ $row['date_from'] }}" data-date-to="{{ $row['date_to'] }}" data-operator="{{ $row['operator_user_id'] }}" data-type="first_subscription">{{ (int)$row['first_subscription_orders'] }} <i class="fa fa-angle-right"></i></button>@else 0 @endif</span></td><td class="money detail-metric-column">{{ number_format($row['first_subscription_revenue'],2) }}</td>
                <td class="number detail-metric-column">@if((int)$row['first_normal_orders']>0)<button class="order-count-link" type="button" data-date-from="{{ $row['date_from'] }}" data-date-to="{{ $row['date_to'] }}" data-operator="{{ $row['operator_user_id'] }}" data-type="first_normal">{{ (int)$row['first_normal_orders'] }} 单 <i class="fa fa-angle-right"></i></button>@else 0 @endif</td><td class="money detail-metric-column">{{ number_format($row['first_normal_revenue'],2) }}</td>
                <td class="number detail-metric-column">@if((int)$row['first_total_orders']>0)<button class="order-count-link" type="button" data-date-from="{{ $row['date_from'] }}" data-date-to="{{ $row['date_to'] }}" data-operator="{{ $row['operator_user_id'] }}" data-type="first_total">{{ (int)$row['first_total_orders'] }} 单 <i class="fa fa-angle-right"></i></button>@else 0 @endif</td><td class="money detail-metric-column" data-report-column="first-total-revenue">{{ number_format($row['first_total_revenue'],2) }}</td>
                <td class="money detail-metric-column">{{ number_format($row['first_purchase_cost'],2) }}</td><td class="money detail-metric-column">{{ number_format($row['first_shipping_cost'],2) }}</td><td class="money detail-metric-column">{{ number_format($row['first_return_fee'],2) }}</td>
                <td class="money detail-metric-column">{{ number_format($row['first_total_cost'],2) }}</td>
                <td class="number detail-metric-column">@if((int)$row['renewal_orders']>0)<button class="order-count-link" type="button" data-date-from="{{ $row['date_from'] }}" data-date-to="{{ $row['date_to'] }}" data-operator="{{ $row['operator_user_id'] }}" data-type="renewal">{{ (int)$row['renewal_orders'] }} 单 <i class="fa fa-angle-right"></i></button>@else 0 @endif</td><td class="money detail-metric-column">{{ number_format($row['renewal_revenue'],2) }}</td>
                @if(($reportRowspans[$loop->index] ?? 0) > 0)
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ (int)$row['daily_first_total_orders'] }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ $row['daily_first_total_orders'] > 0 ? number_format($row['daily_first_subscription_orders'] / $row['daily_first_total_orders'] * 100,2).'%' : '—' }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="first-total-summary">{{ number_format($row['daily_first_total_revenue'],2) }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ $row['daily_first_average_order_value'] !== null ? number_format($row['daily_first_average_order_value'],2) : '—' }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ number_format($row['daily_first_total_cost'],2) }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ $row['daily_first_loss_rate'] !== null ? number_format($row['daily_first_loss_rate']*100,2).'%' : '—' }}</td>
                <td class="daily-summary-cell daily-media-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="media-breakdown"><div class="daily-media-list">@foreach($row['daily_media_names'] as $mediaIndex => $media)@php
                    $mediaRoi = $row['daily_media_rois'][$mediaIndex] ?? null;
                    $mediaOrderCount = (int) ($row['daily_media_order_counts'][$mediaIndex] ?? 0);
                @endphp<div class="daily-media-item"><strong class="daily-media-name" title="{{ $media }}">{{ $media }}</strong><span class="daily-media-metric">单量 @if($mediaOrderCount>0)<button class="order-count-link media-order-count-link" type="button" data-date-from="{{ $row['date_from'] }}" data-date-to="{{ $row['date_to'] }}" data-operator="{{ $row['operator_user_id'] }}" data-type="first_total" data-media-source="{{ $media }}" title="查看 {{ $media }} 的具体订单">{{ $mediaOrderCount }} <i class="fa fa-angle-right"></i></button>@else<b>0</b>@endif</span><span class="daily-media-metric daily-media-spend">广告费 <b>${{ number_format((float)($row['daily_media_ad_spends'][$mediaIndex] ?? 0),2) }}</b></span><span class="daily-media-metric">ROI <b class="roi-tier {{ $row['daily_media_roi_classes'][$mediaIndex]??'' }}">{{ $mediaRoi !== null ? number_format($mediaRoi,2) : '—' }}</b></span></div>@endforeach</div></td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}"><span class="roi-tier {{ $row['daily_first_roi_class'] }}">{{ $row['daily_first_roi'] !== null ? number_format($row['daily_first_roi'],2) : '—' }}</span>@if($isTimezoneRoiMode && !empty($row['roi_timezone_missing']))<small style="display:block;margin-top:5px;color:#c46b19">缺少账号时区{{ !empty($row['roi_timezone_account']) ? '（'.$row['roi_timezone_account'].'）' : '' }}</small>@endif</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ (int)$row['daily_renewal_orders'] }}</td>
                <td class="daily-summary-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}">{{ number_format($row['daily_renewal_revenue'],2) }}</td>
                @endif
                @if(($reportRowspans[$loop->index] ?? 0) > 0)<td class="ad-cell" rowspan="1" data-detail-rowspan="{{ $reportRowspans[$loop->index] }}" data-report-column="submission-status"><span class="submission-badge {{ $row['submission_status'] ?: 'missing' }}">{{ $row['submission_status_label'] }}</span></td>@endif
            </tr>@empty<tr><td colspan="27" class="empty-report"><i class="fa fa-inbox fa-2x"></i><br><br>当前查询范围没有可统计的订单数据</td></tr>@endforelse</tbody>
            <tfoot><tr><td>合计</td><td></td><td class="detail-shop-column" data-report-column="shop"></td><td class="money" data-report-column="ad-spend">{{ number_format($totals['actual_ad_spend'],2) }}</td>@foreach(['first_subscription_orders','first_subscription_revenue','first_normal_orders','first_normal_revenue','first_total_orders','first_total_revenue','first_purchase_cost','first_shipping_cost','first_return_fee'] as $field)<td class="{{ str_contains($field,'orders') ? 'number' : 'money' }} {{ $field === 'first_subscription_orders' ? '' : 'detail-metric-column' }}" @if($field === 'first_total_revenue') data-report-column="first-total-revenue" @endif>{{ str_contains($field,'orders') ? (int)$totals[$field] : number_format($totals[$field],2) }}</td>@endforeach<td class="money detail-metric-column">{{ number_format($totals['first_total_cost'],2) }}</td>@foreach(['renewal_orders','renewal_revenue'] as $field)<td class="{{ str_contains($field,'orders') ? 'number' : 'money' }} detail-metric-column">{{ str_contains($field,'orders') ? (int)$totals[$field] : number_format($totals[$field],2) }}</td>@endforeach<td class="number">{{ (int)$totals['first_total_orders'] }}</td><td class="number">{{ $totals['first_total_orders'] > 0 ? number_format($totals['first_subscription_orders'] / $totals['first_total_orders'] * 100,2).'%' : '—' }}</td><td class="money">{{ number_format($totals['first_total_revenue'],2) }}</td><td class="money">{{ $totals['first_average_order_value'] !== null ? number_format($totals['first_average_order_value'],2) : '—' }}</td><td class="money">{{ number_format($totals['first_total_cost'],2) }}</td><td class="number">{{ $totals['first_loss_rate'] !== null ? number_format($totals['first_loss_rate']*100,2).'%' : '—' }}</td><td class="number">—</td><td class="roi">{{ $totals['first_roi'] !== null ? number_format($totals['first_roi'],2) : '—' }}</td><td class="number">{{ (int)$totals['renewal_orders'] }}</td><td class="money">{{ number_format($totals['renewal_revenue'],2) }}</td><td class="ad-cell">—</td></tr></tfoot>
        </table></div>
    </div>

    @endif
    <div class="modal fade report-enlarge-modal" id="assistantReportEnlargeModal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><div class="btn-group btn-group-sm report-screenshot-mode"><button type="button" class="btn active" data-report-shot-mode="core"><i class="fa fa-eye"></i> 清晰截图</button><button type="button" class="btn" data-report-shot-mode="all"><i class="fa fa-columns"></i> 全部字段</button></div><span class="report-scale-note" id="assistantReportScaleNote">正在适配全部数据…</span></div>
        <div class="modal-body" id="assistantReportEnlargeBody"></div>
    </div></div></div>

    <div class="modal fade assistant-order-modal" id="assistantOrderDetailModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><i class="fa fa-list-alt"></i> 订单明细与计算数据</h4></div>
        <div class="modal-body" id="assistantOrderDetailBody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">关闭</button></div>
    </div></div></div>
    <div class="excel-export-progress-overlay" id="assistantExcelExportProgress" data-progress-url="{{ $exportProgressUrl ?? '' }}" hidden aria-live="polite" aria-busy="true">
        <div class="excel-export-progress-card" role="status">
            <div class="excel-export-progress-title"><i class="fa fa-file-excel-o"></i><span>正在导出 Excel</span></div>
            <div class="excel-export-progress-status" data-export-progress-status>正在准备导出数据，请稍候…</div>
            <div class="excel-export-progress-track"><div class="excel-export-progress-bar" data-export-progress-bar></div></div>
            <div class="excel-export-progress-meta"><span data-export-progress-label>生成文件中</span><strong data-export-progress-percent>0%</strong></div>
            <div class="excel-export-progress-tip">数据量较大时生成时间会相应增加，请不要关闭当前页面；文件生成后浏览器会自动开始下载。</div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-1"></script>
@if($isOperationPortal)
<script>
(function () {
    const departments = document.getElementById('assistant-report-departments');
    const operator = document.getElementById('assistant-report-operator');
    function syncOperators() {
        const selected = new Set(Array.from(departments.selectedOptions, option => option.value));
        for (const option of operator.options) {
            if (!option.value) continue;
            const excluded = selected.size > 0 && !option.dataset.departments.split(',').some(id => selected.has(id));
            option.disabled = option.hidden = excluded;
            if (excluded && option.selected) operator.value = '';
        }
        const search = operator.nextElementSibling?.querySelector('input[type="search"]');
        if (search) search.value = '';
        operator.dispatchEvent(new Event('change', { bubbles: true }));
    }
    departments.addEventListener('change', syncOperators);
    window.addEventListener('pageshow', syncOperators);
    syncOperators();
})();
</script>
@endif
@if ($useReportShortcuts)
    <script src="{{ asset('js/assistant-subscription-report-dates.js') }}?v=20261204-1"></script>
@endif
<script>
(function(){
    var mode=document.getElementById('assistant-report-data-mode'),field=document.getElementById('assistant-report-timezone-field'),timezone=document.getElementById('assistant-report-timezone');
    if(!mode||!field||!timezone)return;
    function refresh(){var automatic=mode.value==='timezone_roi';field.hidden=automatic;timezone.disabled=automatic;}
    mode.addEventListener('change',refresh);refresh();
})();
(function(){
    var buttons=Array.prototype.slice.call(document.querySelectorAll('.report-excel-download'));
    var overlay=document.getElementById('assistantExcelExportProgress');
    if(!buttons.length||!overlay)return;
    var bar=overlay.querySelector('[data-export-progress-bar]');
    var percent=overlay.querySelector('[data-export-progress-percent]');
    var status=overlay.querySelector('[data-export-progress-status]');
    var label=overlay.querySelector('[data-export-progress-label]');
    var progressUrl=overlay.getAttribute('data-progress-url')||'';
    var active=false;

    function setProgress(value){
        value=Math.max(0,Math.min(100,Math.round(value)));
        bar.style.width=value+'%';
        percent.textContent=value+'%';
    }
    function toggleButtons(disabled){buttons.forEach(function(button){button.classList.toggle('is-exporting',disabled);button.setAttribute('aria-disabled',disabled?'true':'false');});}

    buttons.forEach(function(button){button.addEventListener('click',function(event){
        if(active)return;
        event.preventDefault();
        active=true;
        toggleButtons(true);
        setProgress(4);
        status.textContent='正在生成'+(button.getAttribute('data-export-label')||'Excel')+'，请稍候…';
        label.textContent='生成文件中';
        overlay.hidden=false;

        var token=Date.now().toString(36)+Math.random().toString(36).slice(2,10);
        var url=new URL(button.href,window.location.href);
        url.searchParams.set('download_token',token);
        var frame=document.createElement('iframe');
        frame.hidden=true;
        frame.setAttribute('aria-hidden','true');
        frame.src=url.toString();
        document.body.appendChild(frame);

        var current=4;
        var progressTimer=window.setInterval(function(){
            current=Math.min(90,current+(current<45?5:current<72?3:1));
            setProgress(current);
        },500);
        var pollBusy=false;
        var pollTimer=window.setInterval(function(){
            if(!progressUrl||pollBusy)return;
            pollBusy=true;
            var checkUrl=new URL(progressUrl,window.location.href);
            checkUrl.searchParams.set('download_token',token);
            fetch(checkUrl.toString(),{
                credentials:'same-origin',
                cache:'no-store',
                headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}
            }).then(function(response){return response.ok?response.json():null;}).then(function(result){
                if(!result||result.status!=='complete')return;
            window.clearInterval(progressTimer);
            window.clearInterval(pollTimer);
            window.clearTimeout(timeoutTimer);
            setProgress(100);
            status.textContent='文件已生成并开始下载。';
            label.textContent='导出完成';
            window.setTimeout(function(){overlay.hidden=true;toggleButtons(false);active=false;},1200);
            window.setTimeout(function(){frame.remove();},10*60*1000);
            }).catch(function(){
                // 网络短暂波动时继续轮询，不中断正在进行的文件下载。
            }).finally(function(){pollBusy=false;});
        },300);
        var timeoutTimer=window.setTimeout(function(){
            window.clearInterval(progressTimer);
            window.clearInterval(pollTimer);
            overlay.hidden=true;
            toggleButtons(false);
            active=false;
            window.alert('导出处理时间较长，文件生成完成后仍会自动开始下载，请稍后查看浏览器下载记录。');
            window.setTimeout(function(){frame.remove();},10*60*1000);
        },5*60*1000);
    });});
})();
(function(){var mode=document.getElementById('subscription-display-mode');if(!mode)return;var personal=document.querySelectorAll('.personal-mode-setting'),standard=document.querySelectorAll('.standard-mode-setting');function refresh(){var active=mode.value==='personal';personal.forEach(function(el){el.style.display=active?'':'none';});standard.forEach(function(el){el.style.display=active?'none':'';});}document.querySelectorAll('[data-dashboard-mode]').forEach(function(button){button.addEventListener('click',function(){var next=button.getAttribute('data-dashboard-mode');if(!next||next===mode.value)return;mode.value=next;if(next==='performance'||next==='department'){var range=mode.form.querySelector('[name="date_range"]');if(range)range.value='yesterday';}else{var personalRange=mode.form.querySelector('.personal-range-select');if(personalRange)personalRange.dispatchEvent(new Event('change'));}mode.form.submit();});});refresh();})();
(function(){var select=document.querySelector('.personal-range-select');if(!select)return;select.addEventListener('change',function(){if(select.value==='custom')return;var end=new Date(select.getAttribute('data-range-end')+'T00:00:00'),days=Number(select.value)||7,start=new Date(end);start.setDate(start.getDate()-days+1);function value(date){return date.getFullYear()+'-'+String(date.getMonth()+1).padStart(2,'0')+'-'+String(date.getDate()).padStart(2,'0');}select.form.querySelector('[name="date_from"]').value=value(start);select.form.querySelector('[name="date_to"]').value=value(end);});})();
(function($){
    var modal=$('#subscriptionPersonalDetailModal');
    if(!modal.length)return;
    var rows=@json($personalRows),coefficient=@json($profitCoefficient),dateFrom=@json($dateFrom),dateTo=@json($dateTo);
    function money(value){return '$'+Number(value||0).toFixed(2);}
    function chart(days){
        if(!days.length)return '<div class="text-center text-muted" style="padding:28px">暂无趋势数据</div>';
        var width=920,height=280,left=72,right=24,top=22,bottom=48,plotWidth=width-left-right,plotHeight=height-top-bottom;
        var series=[{key:'profit',name:'盈亏结果',color:'#21a179'}];
        var values=[0];
        days.forEach(function(day){series.forEach(function(item){values.push(Number(day[item.key]||0));});});
        var min=Math.min.apply(Math,values),max=Math.max.apply(Math,values);
        if(min===max){min-=1;max+=1;}
        var padding=(max-min)*.08;min-=padding;max+=padding;
        function x(index){return left+(days.length===1?plotWidth/2:index*plotWidth/(days.length-1));}
        function y(value){return top+(max-Number(value||0))/(max-min)*plotHeight;}
        function compact(value){var absolute=Math.abs(value);if(absolute>=1000)return (value/1000).toFixed(1)+'k';return Number(value).toFixed(0);}
        var svg='<svg viewBox="0 0 '+width+' '+height+'" preserveAspectRatio="none" role="img" aria-label="每日盈亏趋势">';
        for(var tick=0;tick<=4;tick++){
            var tickValue=max-(max-min)*tick/4,tickY=top+plotHeight*tick/4;
            svg+='<line class="personal-trend-grid" x1="'+left+'" y1="'+tickY+'" x2="'+(width-right)+'" y2="'+tickY+'"></line>';
            svg+='<text class="personal-trend-axis-label" x="'+(left-9)+'" y="'+(tickY+4)+'" text-anchor="end">$'+compact(tickValue)+'</text>';
        }
        if(min<0&&max>0)svg+='<line class="personal-trend-zero" x1="'+left+'" y1="'+y(0)+'" x2="'+(width-right)+'" y2="'+y(0)+'"></line>';
        days.forEach(function(day,index){
            var showLabel=days.length<=10||index%Math.ceil(days.length/8)===0||index===days.length-1;
            if(showLabel)svg+='<text class="personal-trend-axis-label" x="'+x(index)+'" y="'+(height-18)+'" text-anchor="middle">'+String(day.date||'').slice(5)+'</text>';
        });
        series.forEach(function(item){
            var points=days.map(function(day,index){return x(index)+','+y(day[item.key]);}).join(' ');
            svg+='<polyline class="personal-trend-line" stroke="'+item.color+'" points="'+points+'"></polyline>';
            days.forEach(function(day,index){
                var value=Number(day[item.key]||0);
                svg+='<circle class="personal-trend-point" fill="'+item.color+'" cx="'+x(index)+'" cy="'+y(value)+'" r="4"><title>'+day.date+' '+item.name+'：'+money(value)+'</title></circle>';
            });
        });
        return svg+'</svg>';
    }
    $(document).on('click','.personal-detail-button',function(){
        var button=$(this),row=rows[Number(button.attr('data-personal-index'))];
        if(!row)return;
        var days=row.days||[];
        $('#subscriptionPersonalDetailTitle').text(row.operator_name+' · '+dateFrom+' 至 '+dateTo+' 业绩情况');
        var html='<div class="report-note" style="margin-bottom:12px">每日盈亏＝首单总营业额 ÷ '+Number(coefficient).toFixed(2)+' − 广告费</div><div class="personal-detail-table-wrap"><table class="table table-bordered table-striped"><thead><tr><th>日期</th><th>首单订阅单量</th><th>首单总量</th><th>首单总营业额</th><th>广告费</th><th>ROI</th><th>盈亏结果</th></tr></thead><tbody>';
        days.forEach(function(day){var profit=Number(day.profit||0),profitClass=profit<0?'personal-profit-negative':'personal-profit-positive';html+='<tr><td>'+day.date+'</td><td class="text-right">'+day.first_subscription_orders+'</td><td class="text-right">'+day.first_total_orders+'</td><td class="text-right">'+money(day.first_total_revenue)+'</td><td class="text-right">'+money(day.ad_spend)+'</td><td class="text-center">'+(day.roi===null?'—':Number(day.roi).toFixed(2))+'</td><td class="text-right '+profitClass+'">'+money(profit)+'</td></tr>';});
        html+='</tbody><tfoot><tr><th colspan="6">筛选期间盈亏合计</th><th class="text-right '+(Number(row.profit)<0?'personal-profit-negative':'personal-profit-positive')+'">'+money(row.profit)+'</th></tr></tfoot></table></div>';
        html+='<div class="personal-trend-panel"><div class="personal-trend-header"><h4><i class="fa fa-line-chart"></i> 每日盈亏趋势</h4><div class="personal-trend-legend"><span><i style="background:#21a179"></i>盈亏结果</span></div></div><div class="personal-detail-table-wrap"><div class="personal-trend-chart">'+chart(days)+'</div></div></div>';
        $('#subscriptionPersonalDetailBody').html(html);
        var lossModal=$('#subscriptionContinuousLossModal');
        if(button.attr('data-dismiss-loss-modal')&&lossModal.hasClass('in')){lossModal.one('hidden.bs.modal',function(){modal.modal('show');}).modal('hide');}else{modal.modal('show');}
    });
})(jQuery);
(function(){var root=document.querySelector('.department-multi-dropdown');if(!root)return;var menu=root.querySelector('.department-multi-menu'),tags=root.querySelector('[data-department-tags]'),placeholder=root.querySelector('[data-department-placeholder]'),boxes=root.querySelectorAll('input[type="checkbox"]'),clear=root.querySelector('.department-multi-clear');function refresh(){tags.innerHTML='';var count=0;boxes.forEach(function(box){if(!box.checked)return;count++;var tag=document.createElement('span');tag.className='department-tag';tag.setAttribute('data-tag-id',box.value);tag.appendChild(document.createTextNode(box.getAttribute('data-name')||''));var remove=document.createElement('span');remove.className='department-tag-remove';remove.setAttribute('data-remove-id',box.value);remove.textContent='×';tag.appendChild(remove);tags.appendChild(tag);});placeholder.style.display=count?'none':'inline-block';}menu.addEventListener('click',function(event){event.stopPropagation();var group=event.target.closest('[data-department-group]');if(group&&!event.target.closest('input')){root.querySelectorAll('[data-department-group]').forEach(function(item){item.classList.toggle('active',item===group);});root.querySelectorAll('[data-department-panel]').forEach(function(panel){panel.classList.toggle('active',panel.getAttribute('data-department-panel')===group.getAttribute('data-department-group'));});}});root.addEventListener('click',function(event){var remove=event.target.closest('[data-remove-id]');if(!remove)return;event.preventDefault();event.stopPropagation();var box=root.querySelector('input[value="'+CSS.escape(remove.getAttribute('data-remove-id'))+'"]');if(box)box.checked=false;refresh();});boxes.forEach(function(box){box.addEventListener('change',refresh);});clear.addEventListener('click',function(){boxes.forEach(function(box){box.checked=false;});refresh();});refresh();})();
(function(){var root=document.querySelector('.department-multi-dropdown'),clear=root&&root.querySelector('.department-multi-clear');if(!clear)return;var actions=document.createElement('div'),selectAll=document.createElement('button');actions.className='department-multi-actions';selectAll.className='department-multi-select-all';selectAll.type='button';selectAll.innerHTML='<i class="fa fa-check-square-o"></i> 全选部门';clear.parentNode.insertBefore(actions,clear);actions.appendChild(selectAll);actions.appendChild(clear);clear.innerHTML='<i class="fa fa-times-circle"></i> 清空选择';selectAll.addEventListener('click',function(){var boxes=root.querySelectorAll('input[type="checkbox"]');boxes.forEach(function(box){box.checked=true;});if(boxes.length)boxes[boxes.length-1].dispatchEvent(new Event('change',{bubbles:true}));});})();
(function(){var root=document.querySelector('.department-multi-dropdown');if(!root)return;var search=root.querySelector('[data-department-search]');if(!search)return;var groups=Array.prototype.slice.call(root.querySelectorAll('[data-department-group]'));function activate(group){if(!group)return;var id=group.getAttribute('data-department-group');groups.forEach(function(item){item.classList.toggle('active',item===group);});root.querySelectorAll('[data-department-panel]').forEach(function(panel){panel.classList.toggle('active',panel.getAttribute('data-department-panel')===id);});}search.addEventListener('input',function(){var keyword=search.value.trim().toLowerCase(),firstVisible=null,activeVisible=false;groups.forEach(function(group){var id=group.getAttribute('data-department-group'),panel=root.querySelector('[data-department-panel="'+id+'"]'),groupMatch=group.textContent.toLowerCase().indexOf(keyword)!==-1,childMatch=false;if(panel){panel.querySelectorAll('.department-multi-option').forEach(function(option){var matched=!keyword||option.textContent.toLowerCase().indexOf(keyword)!==-1;option.classList.toggle('department-search-hidden',!matched);childMatch=childMatch||matched;});}var visible=!keyword||groupMatch||childMatch;group.classList.toggle('department-search-hidden',!visible);if(visible&&!firstVisible)firstVisible=group;if(visible&&group.classList.contains('active'))activeVisible=true;});if(!activeVisible)activate(firstVisible);});})();
(function(){
    window.syncOperationReportRowspans=function(table,collapsed){
        if(!table)return;
        table.querySelectorAll('[data-detail-rowspan]').forEach(function(cell){
            cell.rowSpan=collapsed?1:Number(cell.getAttribute('data-detail-rowspan')||1);
        });
    };
    window.reorderOperationReportColumns=function(table){
        if(!table)return;
        var summaryHeader=Array.prototype.find.call(table.querySelectorAll('thead th'),function(cell){
            return cell.textContent.trim()==='首单总营业额($)';
        });
        if(summaryHeader){
            summaryHeader.setAttribute('data-report-column','first-total-summary');
            var footer=table.querySelector('tfoot tr');
            if(footer){
                Array.prototype.forEach.call(footer.cells,function(cell){
                    if(cell.getAttribute('data-report-column')==='first-total-summary'){
                        cell.removeAttribute('data-report-column');
                    }
                });
                // cellIndex is already zero-based; the footer summary is in the same column.
                var summaryFooterCell=footer.cells[summaryHeader.cellIndex];
                if(summaryFooterCell){
                    summaryFooterCell.setAttribute('data-report-column','first-total-summary');
                }
            }
        }
        table.querySelectorAll('tr').forEach(function(row){
            var ad=row.querySelector('[data-report-column="ad-spend"]');
            var revenue=row.querySelector('[data-report-column="first-total-summary"]');
            if(ad&&revenue)row.insertBefore(ad,revenue);
        });
    };
    document.querySelectorAll('.report-table').forEach(function(table){
        window.reorderOperationReportColumns(table);
    });
    document.querySelectorAll('.detail-column-toggle').forEach(function(button){
        button.addEventListener('click',function(){
            var table=document.getElementById(button.getAttribute('data-table'));
            if(!table)return;
            var collapsed=table.classList.toggle('details-collapsed');
            window.reorderOperationReportColumns(table);
            window.syncOperationReportRowspans(table,collapsed);
            button.querySelector('span').textContent=collapsed?(button.dataset.showLabel||'显示明细列'):(button.dataset.hideLabel||'隐藏明细列');
        });
    });
})();
(function(){
    var table=document.getElementById('assistant-report-table');
    if(!table)return;
    var wrapper=table.closest('.report-table-wrap');
    if(!wrapper)return;
    var topScroll=document.createElement('div'),track=document.createElement('div'),syncing=false;
    topScroll.className='report-detail-top-scroll';
    topScroll.setAttribute('aria-label','明细表格横向滚动条');
    track.className='report-detail-top-scroll-track';
    topScroll.appendChild(track);
    wrapper.parentNode.insertBefore(topScroll,wrapper);
    function refresh(){
        window.requestAnimationFrame(function(){
            var expanded=!table.classList.contains('details-collapsed');
            track.style.width=Math.max(table.scrollWidth,table.offsetWidth,wrapper.scrollWidth,wrapper.clientWidth+1)+'px';
            topScroll.classList.toggle('is-visible',expanded);
            if(!expanded){topScroll.scrollLeft=0;wrapper.scrollLeft=0;}
        });
    }
    topScroll.addEventListener('scroll',function(){if(syncing)return;syncing=true;wrapper.scrollLeft=topScroll.scrollLeft;syncing=false;});
    wrapper.addEventListener('scroll',function(){if(syncing)return;syncing=true;topScroll.scrollLeft=wrapper.scrollLeft;syncing=false;});
    new MutationObserver(refresh).observe(table,{attributes:true,attributeFilter:['class']});
    document.querySelectorAll('.detail-column-toggle').forEach(function(button){button.addEventListener('click',refresh);});
    if(window.ResizeObserver){new ResizeObserver(refresh).observe(table);new ResizeObserver(refresh).observe(wrapper);}
    window.addEventListener('resize',refresh);
    refresh();
})();
(function(){
    var tables=Array.prototype.slice.call(document.querySelectorAll('.assistant-operation-report-template .report-table-wrap > .report-table'));
    if(!tables.length)return;
    var scheduled=false;
    function fixedHeaderBottom(){
        var header=document.querySelector('.main-header');
        if(!header)return 0;
        var rect=header.getBoundingClientRect();
        return Math.max(0,rect.bottom);
    }
    function update(){
        scheduled=false;
        var fixedTop=fixedHeaderBottom();
        tables.forEach(function(table){
            var wrapper=table.closest('.report-table-wrap'),head=table.tHead;
            if(!wrapper||!head||wrapper.classList.contains('report-image-render-source'))return;
            var wrapperRect=wrapper.getBoundingClientRect(),headHeight=head.getBoundingClientRect().height;
            var visible=wrapperRect.top<fixedTop&&wrapperRect.bottom>fixedTop+headHeight;
            var offset=visible?Math.min(fixedTop-wrapperRect.top,Math.max(0,wrapperRect.height-headHeight)):0;
            // The scroll offset is in viewport pixels, but the header moves inside the scaled table.
            if(table.classList.contains('rp-fit'))offset/=(parseFloat(getComputedStyle(table).zoom)||1);
            head.style.transform=offset>0?'translate3d(0,'+offset+'px,0)':'';
            head.classList.toggle('is-page-sticky',offset>0);
        });
    }
    function schedule(){
        if(scheduled)return;
        scheduled=true;
        window.requestAnimationFrame(update);
    }
    tables.forEach(function(table){table.addEventListener('report-layout-change',schedule);});
    window.addEventListener('scroll',schedule,{passive:true});
    window.addEventListener('resize',schedule);
    document.querySelectorAll('.detail-column-toggle').forEach(function(button){button.addEventListener('click',schedule);});
    schedule();
})();
(function(){
    var buttons=document.querySelectorAll('[data-report-image-download]'),source=document.getElementById('assistant-report-table');
    if(!buttons.length||!source)return;
    @php
        $imageDepartments = collect($departments)->whereIn('id', $selectedDepartmentIds)->pluck('name')->implode('、');
        $imageOperator = collect($operatorOptions)->firstWhere('id', $selectedOperatorId);
        $imageTimezone = $isTimezoneRoiMode ? '按广告账号自动确定' : ($timezoneOptions[$timezone] ?? $timezone);
        $imageFilters = '日期：'.$dateFrom.($dateFrom === $dateTo ? '' : ' 至 '.$dateTo)
            .'　时区：'.$imageTimezone.'　运营部门：'.($imageDepartments ?: '全部绑定部门')
            .'　运营人员：'.($imageOperator ? ($imageOperator->name ?: $imageOperator->username) : $reportText('all_operators'));
        $imageRoi = '合计首单 ROI 仅统计已审核且广告费大于 0 的分组';
        if ($totals['first_roi'] !== null) {
            $imageRoi .= '　计入首单营业额 $'.number_format($totals['first_roi_revenue'], 2)
                .' ÷ 广告费 $'.number_format($totals['actual_ad_spend'], 2).' = '.number_format($totals['first_roi'], 2);
        }
        $imageStats = [
            ['首单总量', number_format($totals['first_total_orders']).' 单'],
            ['首单营业额', '$'.number_format($totals['first_total_revenue'], 2)],
            ['广告费', '$'.number_format($totals['actual_ad_spend'], 2)],
            ['首单总成本', '$'.number_format($totals['first_total_cost'], 2)],
            ['首单 ROI', $totals['first_roi'] === null ? '—' : number_format($totals['first_roi'], 2)],
            ['续费单量', number_format($totals['renewal_orders']).' 单'],
            ['续费营业额', '$'.number_format($totals['renewal_revenue'], 2)],
        ];
    @endphp
    var imageStats=@json($imageStats);
    var filterSummary=@json($imageFilters), roiSummary=@json($imageRoi);
    function removeZeroValueRows(table){
        table.querySelectorAll('tbody tr[data-image-empty]').forEach(function(row){row.remove();});
    }
    function drawReportHeader(ctx, width, padding, isList) {
        var font=' "Microsoft YaHei","PingFang SC",Arial,sans-serif';
        ctx.fillStyle='#b9d8ea';
        ctx.fillRect(0,0,width,112);
        ctx.fillStyle='#2f789e';
        ctx.fillRect(padding,23,6,33);
        ctx.textBaseline='middle';
        ctx.fillStyle='#173d5f';
        ctx.font='700 32px'+font;
        ctx.fillText('Shopify 订阅报表',padding+21,40);
        ctx.font='600 19px'+font;
        ctx.fillStyle='#245d7d';
        ctx.fillText(isList?'运营汇总':'店铺明细',padding+310,42);
        ctx.fillStyle='#315d78';
        ctx.font='500 18px'+font;
        ctx.fillText(filterSummary,padding,82,width-2*padding);
        var gap=14, box=(width-2*padding-gap*(imageStats.length-1))/imageStats.length;
        imageStats.forEach(function(stat,i){
            var x=padding+i*(box+gap);
            ctx.fillStyle='#fff';
            cardPath(ctx,x,130,box,86,10);
            ctx.fill();
            ctx.fillStyle='#536e82';
            ctx.font='500 16px'+font;
            ctx.fillText(stat[0],x+19,154);
            ctx.fillStyle=['#164469','#164469','#b15a16','#164469','#116d78','#126c65','#126c65'][i];
            ctx.font='700 26px'+font;
            ctx.fillText(stat[1],x+19,189,box-38);
        });
        ctx.fillStyle='#46647a';
        ctx.font='500 16px'+font;
        ctx.fillText(roiSummary,padding,244,width-2*padding);
    }
    function cellText(cell){var collapsed=cell.querySelector('.collapsed-summary'),expanded=cell.querySelector('.expanded-detail');if(collapsed&&expanded)return (getComputedStyle(collapsed).display==='none'?expanded:collapsed).textContent.replace(/\s+/g,' ').trim();var mediaItems=cell.querySelectorAll('.daily-media-item');if(mediaItems.length)return Array.prototype.map.call(mediaItems,function(item){var name=item.querySelector('.daily-media-name'),metrics=item.querySelectorAll('.daily-media-metric');return [name?name.textContent.trim():'',metrics[0]?metrics[0].textContent.replace(/\s+/g,' ').trim():'',metrics[1]?metrics[1].textContent.replace(/\s+/g,' ').trim():'',metrics[2]?metrics[2].textContent.replace(/\s+/g,' ').trim():''].filter(Boolean).join(' ｜ ');}).join('\n');return cell.textContent.replace(/\s+/g,' ').trim();}
    function cardPath(ctx,x,y,w,h,r){r=Math.min(r,w/2,h/2);ctx.beginPath();ctx.moveTo(x+r,y);ctx.lineTo(x+w-r,y);ctx.quadraticCurveTo(x+w,y,x+w,y+r);ctx.lineTo(x+w,y+h-r);ctx.quadraticCurveTo(x+w,y+h,x+w-r,y+h);ctx.lineTo(x+r,y+h);ctx.quadraticCurveTo(x,y+h,x,y+h-r);ctx.lineTo(x,y+r);ctx.quadraticCurveTo(x,y,x+r,y);ctx.closePath();}
    function roiCanvasColors(value){var roi=Number(String(value||'').replace(/[^0-9.-]/g,''));if(!Number.isFinite(roi))return null;if(roi>1.6)return {backgroundColor:'#d8eee2',color:'#14532d'};if(roi>=1.3)return {backgroundColor:'#fff0b8',color:'#8a6500'};if(roi>=1.1)return {backgroundColor:'#ffe0ad',color:'#b45309'};return {backgroundColor:'#f8c9c9',color:'#8b1a1a'};}
    function renderMediaCards(cell,tableRect,ctx,offsetY){
        Array.prototype.forEach.call(cell.querySelectorAll('.daily-media-item'),function(item){
            var ir=item.getBoundingClientRect(),ix=ir.left-tableRect.left,iy=ir.top-tableRect.top+offsetY,iw=ir.width,ih=ir.height;
            cardPath(ctx,ix+.5,iy+.5,iw-1,ih-1,6);ctx.fillStyle='rgba(255,255,255,.72)';ctx.fill();ctx.strokeStyle='rgba(57,120,160,.28)';ctx.lineWidth=1;ctx.stroke();
            var fields=[item.querySelector('.daily-media-name')].concat(Array.prototype.slice.call(item.querySelectorAll('.daily-media-metric')));
            fields.forEach(function(field,index){if(!field)return;var fr=field.getBoundingClientRect(),fx=fr.left-tableRect.left,fy=fr.top-tableRect.top+offsetY,fw=fr.width,fh=fr.height,text=field.textContent.replace(/\s+/g,' ').trim(),tier=field.querySelector('.roi-tier');if(tier){var ts=getComputedStyle(tier);ctx.fillStyle=ts.backgroundColor;cardPath(ctx,fx-3,fy+2,fw+6,fh-4,6);ctx.fill();ctx.fillStyle=ts.color;}ctx.textAlign='left';ctx.textBaseline='middle';ctx.font=(index===0?'700 ':'600 ')+'15px "Microsoft YaHei","PingFang SC",Arial,sans-serif';if(!tier)ctx.fillStyle=index===0?'#174f73':(field.classList.contains('daily-media-spend')?'#b85f18':'#405d71');ctx.fillText(text,fx,fy+fh/2,Math.max(10,fw-3));});
        });
    }
    function fitCanvasText(ctx,text,maxWidth){var value=String(text||'').replace(/\s+/g,' ').trim();if(!value||ctx.measureText(value).width<=maxWidth)return value;while(value.length>1&&ctx.measureText(value+'…').width>maxWidth)value=value.slice(0,-1);return value+'…';}
    function drawCanvasPill(ctx,text,x,centerY,options){var config=options||{},paddingX=config.paddingX||9,height=config.height||24;ctx.font=(config.fontWeight||'600')+' '+(config.fontSize||12)+'px "Microsoft YaHei","PingFang SC",Arial,sans-serif';var width=Math.ceil(ctx.measureText(text).width+paddingX*2);cardPath(ctx,x,centerY-height/2,width,height,height/2);ctx.fillStyle=config.background||'#e6f2f9';ctx.fill();if(config.border){ctx.strokeStyle=config.border;ctx.lineWidth=1;ctx.stroke();}ctx.fillStyle=config.color||'#28658d';ctx.textAlign='left';ctx.textBaseline='middle';ctx.fillText(text,x+paddingX,centerY+.5);return width;}
    function renderOperatorSummary(cell,tableRect,ctx,offsetY){
        var nameNode=cell.querySelector('.operator-summary-name');if(!nameNode)return false;
        var r=cell.getBoundingClientRect(),x=r.left-tableRect.left,y=r.top-tableRect.top+offsetY,w=r.width,h=r.height;if(w<120||h<50)return false;
        var statusNode=cell.querySelector('.employment-resigned, .team-position'),departmentNode=cell.querySelector('.department-badge'),daysNode=cell.querySelector('.operator-summary-days');
        var status=statusNode?statusNode.textContent.replace(/\s+/g,' ').trim():'',department=departmentNode?departmentNode.textContent.replace(/\s+/g,' ').trim():'',days=daysNode?daysNode.textContent.replace(/\s+/g,' ').trim():'';
        var cardWidth=Math.max(100,w-20),cardHeight=Math.min(70,Math.max(58,h-14)),cardX=x+10,cardY=y+(h-cardHeight)/2;
        cardPath(ctx,cardX+.5,cardY+.5,cardWidth-1,cardHeight-1,9);ctx.fillStyle='rgba(255,255,255,.82)';ctx.fill();ctx.strokeStyle='rgba(80,139,177,.30)';ctx.lineWidth=1;ctx.stroke();
        var contentX=cardX+12,contentRight=cardX+cardWidth-12,primaryY=cardY+21,metaY=cardY+49,statusWidth=0;
        if(status){ctx.font='600 12px "Microsoft YaHei","PingFang SC",Arial,sans-serif';statusWidth=Math.ceil(ctx.measureText(status).width+16);}
        ctx.font='700 16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';ctx.fillStyle='#173f5c';ctx.textAlign='left';ctx.textBaseline='middle';var name=fitCanvasText(ctx,nameNode.textContent,Math.max(50,contentRight-contentX-statusWidth-(status?8:0)));ctx.fillText(name,contentX,primaryY);
        if(status){var statusX=Math.max(contentX+ctx.measureText(name).width+8,contentRight-statusWidth);drawCanvasPill(ctx,status,statusX,primaryY,{height:22,paddingX:8,fontSize:11,background:statusNode.classList.contains('employment-resigned')?'#f8d7da':(statusNode.classList.contains('manager')?'#d8eee2':'#dcecf6'),color:statusNode.classList.contains('employment-resigned')?'#9c2430':(statusNode.classList.contains('manager')?'#14532d':'#276589')});}
        var departmentWidth=0;if(department){var available=Math.max(70,(contentRight-contentX)*.62);ctx.font='600 11px "Microsoft YaHei","PingFang SC",Arial,sans-serif';var departmentText=fitCanvasText(ctx,department,available-18);departmentWidth=drawCanvasPill(ctx,departmentText,contentX,metaY,{height:22,paddingX:8,fontSize:11,background:'#e7f1f8',color:'#28658d'});}
        if(days){ctx.font='500 11px "Microsoft YaHei","PingFang SC",Arial,sans-serif';ctx.fillStyle='#71889a';ctx.textAlign='right';ctx.fillText(fitCanvasText(ctx,days,Math.max(55,contentRight-contentX-departmentWidth-9)),contentRight,metaY);}
        return true;
    }
    function renderTable(table,ctx,offsetY){
        var rect=table.getBoundingClientRect();
        Array.prototype.forEach.call(table.querySelectorAll('th,td'),function(cell){
            if(cell.offsetParent===null)return;
            var r=cell.getBoundingClientRect(),x=r.left-rect.left,y=r.top-rect.top+offsetY,w=r.width,h=r.height,style=getComputedStyle(cell),isHeader=cell.tagName==='TH',isFooter=cell.closest('tfoot');
            var column=cell.dataset.reportColumn, summary=cell.hasAttribute('data-detail-rowspan');
            var band=cell.parentElement.classList.contains('report-band-1');
            ctx.fillStyle=isHeader?'#244d6c':isFooter?'#d9ebf5':band?'#f0f6fb':'#ffffff';
            ctx.fillRect(x,y,w,h);
            ctx.strokeStyle=isHeader?'#416786':'#d3e1eb';
            ctx.lineWidth=1;
            ctx.strokeRect(x+.5,y+.5,w-1,h-1);
            if(column==='date-range' && !isHeader){
                ctx.fillStyle=band?'#588aae':'#31a59c';
                ctx.fillRect(x,y,4,h);
            }
            if(cell.querySelector('.daily-media-item')){renderMediaCards(cell,rect,ctx,offsetY);return;}
            var displayLines=cell.querySelectorAll('.subscription-list-line');
            if(displayLines.length){
                var lineHeight=20, firstLineY=y+(h-displayLines.length*lineHeight)/2+lineHeight/2;
                ctx.font='500 16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';
                ctx.textAlign='left';
                ctx.textBaseline='middle';
                Array.prototype.forEach.call(displayLines,function(line,index){
                    var primary=index===0 && column==='operator-summary';
                    ctx.fillStyle=primary?'#143e60':line.querySelector('.is-resigned')?'#ad4741':'#4c677d';
                    ctx.font=(primary?'700 17px':'500 15px')+' "Microsoft YaHei","PingFang SC",Arial,sans-serif';
                    ctx.fillText(line.textContent.trim().replace(/\s+/g,' '),x+14,firstLineY+index*lineHeight,w-26);
                });
                return;
            }
            if(cell.classList.contains('operator-summary-cell')&&renderOperatorSummary(cell,rect,ctx,offsetY))return;
            var tier=cell.querySelector('.roi-tier'), text=tier?tier.textContent.trim():cellText(cell);
            var tierStyle=tier?getComputedStyle(tier):cell.classList.contains('roi') && text!=='—'?roiCanvasColors(text):null;
            var center=y+h/2, note=tier && cell.querySelector('small');
            var emphasis=isHeader || isFooter || column==='first-total-summary' || column==='ad-spend' || tierStyle;
            ctx.font=(emphasis?'700 ':'500 ')+'16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';
            ctx.textBaseline='middle';
            ctx.textAlign=isHeader || tierStyle?'center':summary && cell.classList.contains('daily-summary-cell')?'right':style.textAlign==='right'?'right':style.textAlign==='center'?'center':'left';
            var textX=ctx.textAlign==='right'?x+w-10:ctx.textAlign==='center'?x+w/2:x+10;
            ctx.fillStyle=isHeader?'#fff':isFooter?'#113b59':column==='ad-spend'?'#a85516':column==='first-total-summary'?'#105e89':column==='shop'?'#245d84':'#263e52';
            if(tierStyle){
                if(note) center-=10;
                var pill=Math.min(w-8,Math.max(56,ctx.measureText(text).width+22));
                ctx.fillStyle=tierStyle.backgroundColor;
                cardPath(ctx,x+(w-pill)/2,center-15,pill,30,9);
                ctx.fill();
                ctx.fillStyle=tierStyle.color;
            }
            ctx.fillText(text,textX,center,Math.max(10,w-18));
            if(note){
                ctx.fillStyle='#566f84';
                ctx.font='500 13px "Microsoft YaHei","PingFang SC",Arial,sans-serif';
                ctx.fillText(note.textContent.trim(),textX,center+26,w-10);
            }
        });return rect;
    }
    buttons.forEach(function(button){button.addEventListener('click',function(){
        if(button.disabled)return;button.disabled=true;var label=button.querySelector('span'),original=label.textContent;label.textContent='正在生成高清图片…';
                var imageType=button.getAttribute('data-report-image-download'),isList=imageType==='list',isDepartment=imageType==='department';
        var holder=document.createElement('div'),table=source.cloneNode(true);holder.className='report-image-render-source '+(isList?'report-image-list':'report-image-detail');table.removeAttribute('id');table.classList.toggle('details-collapsed',isList);table.querySelectorAll('.roi-statistics-timezone').forEach(function(node){node.remove();});removeZeroValueRows(table);if(!@json($isDepartmentMode)){window.reorderOperationReportColumns(table,!isList);window.syncOperationReportRowspans(table,isList);}holder.appendChild(table);document.body.appendChild(holder);
        window.requestAnimationFrame(function(){
            try {
                var rect=table.getBoundingClientRect(), padding=28, headerHeight=270;
                var width=Math.ceil(rect.width+padding*2), height=Math.ceil(rect.height+headerHeight+padding);
                var pixelRatio=Math.min(2,30000/Math.max(width,height),Math.sqrt(100000000/(width*height)));
                var canvas=document.createElement('canvas');
                canvas.width=Math.ceil(width*pixelRatio);
                canvas.height=Math.ceil(height*pixelRatio);
                var ctx=canvas.getContext('2d');
                ctx.scale(pixelRatio,pixelRatio);
                ctx.fillStyle='#edf3f8';
                ctx.fillRect(0,0,width,height);
                drawReportHeader(ctx,width,padding,isList);
                ctx.translate(padding,0);
                renderTable(table,ctx,headerHeight);
                var link=document.createElement('a');
                link.download='Shopify订阅报表_'+(isDepartment?'部门汇总':(isList?'列表':'明细'))+'_{{$dateFrom}}_{{$dateTo}}.png';
                link.href=canvas.toDataURL('image/png');
                if(link.href==='data:,') throw new Error('Canvas export failed');
                document.body.appendChild(link);
                link.click();
                link.remove();
            } catch(error) {
                window.alert('图片生成失败，请刷新页面后重试。');
                if(window.console) console.error(error);
            } finally {
                holder.remove();
                button.disabled=false;
                label.textContent=original;
            }
        });
    });});
})();
(function($){var modal=$('#assistantReportEnlargeModal'),body=document.getElementById('assistantReportEnlargeBody'),note=document.getElementById('assistantReportScaleNote'),mode='core';function fit(){var stage=body&&body.querySelector('.report-screenshot-stage');if(!stage)return;stage.style.transform='none';if(body){body.scrollTop=0;body.scrollLeft=0;}if(note)note.textContent=(mode==='core'?'清晰核心数据':'全部字段')+' · 100% 清晰显示 · 可滚动查看全部数据';}function applyMode(nextMode){mode=nextMode;var table=body&&body.querySelector('.report-table');if(!table)return;table.classList.toggle('details-collapsed',mode==='core');window.reorderOperationReportColumns(table,mode!=='core');window.syncOperationReportRowspans(table,mode==='core');modal.find('[data-report-shot-mode]').removeClass('active').filter('[data-report-shot-mode="'+mode+'"]').addClass('active');window.requestAnimationFrame(fit);}modal.on('show.bs.modal',function(){var source=document.getElementById('assistant-report-table');if(!source||!body)return;var stage=document.createElement('div'),table=source.cloneNode(true);stage.className='report-screenshot-stage';table.removeAttribute('id');table.classList.add('details-collapsed');window.reorderOperationReportColumns(table,false);window.syncOperationReportRowspans(table,true);stage.appendChild(table);body.innerHTML='';body.appendChild(stage);mode='core';modal.find('[data-report-shot-mode]').removeClass('active').filter('[data-report-shot-mode="core"]').addClass('active');if(note)note.textContent='正在加载清晰数据…';});modal.on('shown.bs.modal',function(){window.requestAnimationFrame(fit);});modal.on('hidden.bs.modal',function(){if(body)body.innerHTML='';});modal.on('click','[data-report-shot-mode]',function(){applyMode($(this).attr('data-report-shot-mode'));});$(window).on('resize',function(){if(modal.hasClass('in'))fit();});})(jQuery);
(function($){
    var endpoint=@json($orderDetailsUrl), activeQuery=null;
    var typeLabels={first_subscription:'首单订阅',first_normal:'首单普通',first_total:'首单合计',renewal:'续费单',total:'全部订单'};
    function esc(value){return $('<div>').text(value==null?'':String(value)).html();}
    function money(value){return '$'+Number(value||0).toFixed(2);}
    function num(value){return Number(value||0).toLocaleString(undefined,{maximumFractionDigits:2});}
    function render(data,type){
        var s=data.summary,html='<div class="detail-formula" style="margin-bottom:12px"><strong>'+esc(typeLabels[type])+'</strong> · '+esc(s.date)+' · '+esc(s.shop_domain)+' · '+esc(s.media_source)+'</div>';
        var domains=s.shop_domains||[];html+='<div class="detail-domain-panel"><span class="detail-domain-title"><i class="fa fa-globe"></i> 运营对应店铺域名</span><div class="detail-domain-list">'+(domains.length?domains.map(function(domain){return '<span class="detail-domain-badge">'+esc(domain)+'</span>';}).join(''):'<span class="text-muted">暂无店铺域名</span>')+'</div></div>';
        html+='<div class="detail-summary"><div><span>订单数量</span><strong>'+s.order_count+' 单</strong></div><div><span>营业额</span><strong>'+money(s.revenue)+'</strong></div><div><span>采购费</span><strong>'+money(s.purchase_cost)+'</strong></div><div><span>运费</span><strong>'+money(s.shipping_cost)+'</strong></div><div><span>交易退货费</span><strong>'+money(s.return_fee)+'</strong></div></div>';
        if(s.media_breakdown&&s.media_breakdown.length){html+='<div class="detail-media-breakdown">';s.media_breakdown.forEach(function(media){html+='<div class="detail-media-item"><b>'+esc(media.media_source)+'</b><span>'+media.order_count+' 单</span><span>'+money(media.revenue)+'</span></div>';});html+='</div>';}
        data.orders.forEach(function(order){
            html+='<div class="detail-order"><div class="detail-order-head"><div><strong>订单 '+esc(order.order_number)+'</strong> <span class="label label-info">'+esc(order.subscription_type)+'</span><span class="detail-order-media">'+esc(order.media_source)+'</span><span class="detail-order-domain"><i class="fa fa-globe"></i> '+esc(order.shop_domain)+'</span><div class="detail-formula">订单ID：'+esc(order.shopify_order_id)+' · 系统ID：'+esc(order.id)+' · 店铺：'+esc(order.shop_domain)+' · 下单时间（UTC-4）：'+esc(order.ordered_at)+'</div></div><div class="detail-order-metrics"><span>营业额 <b>'+money(order.revenue)+'</b></span><span>采购费 <b>'+money(order.purchase_cost)+'</b></span><span>重量 <b>'+num(order.total_weight_gram)+'g</b></span><span>运费 <b>'+money(order.shipping_cost)+'</b></span><span>退货费 <b>'+money(order.return_fee)+'</b></span></div></div>';
            html+='<div class="table-responsive"><table class="table detail-item-table"><thead><tr><th>商品</th><th>SKU</th><th>数量</th><th>采购价(CNY)</th><th>采购费($)</th><th>单件重量</th><th>商品总重量</th></tr></thead><tbody>';
            order.items.forEach(function(item){var image=item.image_url?'<img src="'+esc(item.image_url)+'" alt="">':'';html+='<tr><td><div class="detail-product">'+image+'<span>'+esc(item.product_name)+'</span></div></td><td>'+esc(item.sku)+'</td><td>'+num(item.quantity)+'</td><td>'+(item.guide_cost_cny==null?'<span class="text-danger">缺失</span>':'¥'+num(item.guide_cost_cny))+'</td><td>'+money(item.purchase_cost_usd)+'</td><td>'+(item.unit_weight_gram==null?'<span class="text-danger">缺失</span>':num(item.unit_weight_gram)+'g')+'</td><td>'+num(item.total_weight_gram)+'g</td></tr>';});
            html+='</tbody></table></div><div class="detail-formula" style="padding:0 14px 12px">采购费＝采购价 × 数量 ÷ 6.5；运费＝（订单商品总重量 ÷ 1000 × 80 ＋ 20）÷ 6.5；首单交易退货费＝营业额 × 12%</div></div>';
        });
        var p=data.pagination;if(p&&p.total>0){html+='<div class="detail-pagination"><span>显示第 '+p.from+'-'+p.to+' 条，共 '+p.total+' 个订单</span><div class="detail-pagination-buttons"><button class="btn btn-default btn-sm detail-page-btn" data-page="'+(p.current_page-1)+'" '+(p.current_page<=1?'disabled':'')+'><i class="fa fa-angle-left"></i></button>';var start=Math.max(1,p.current_page-2),end=Math.min(p.last_page,start+4);start=Math.max(1,end-4);for(var page=start;page<=end;page++)html+='<button class="btn btn-default btn-sm detail-page-btn '+(page===p.current_page?'active':'')+'" data-page="'+page+'">'+page+'</button>';html+='<button class="btn btn-default btn-sm detail-page-btn" data-page="'+(p.current_page+1)+'" '+(p.current_page>=p.last_page?'disabled':'')+'><i class="fa fa-angle-right"></i></button></div></div>';}
        return html;
    }
    function load(page){var body=$('#assistantOrderDetailBody');body.html('<div class="text-center text-muted" style="padding:50px"><i class="fa fa-spinner fa-spin"></i> 正在加载订单明细...</div>');$.get(endpoint,$.extend({},activeQuery,{page:page,per_page:10})).done(function(data){body.html(render(data,activeQuery.type));}).fail(function(xhr){body.html('<div class="alert alert-danger">订单明细加载失败：'+esc((xhr.responseJSON&&xhr.responseJSON.message)||'请稍后重试')+'</div>');});}
    $(document).on('click','.order-count-link',function(){var b=$(this),rowTimezone=String(b.closest('tr').attr('data-roi-timezone')||'');if(@json($isTimezoneRoiMode)&&!rowTimezone){window.alert('该统计范围包含缺少时区或多个不同时区，暂不能直接查看合并订单明细。');return;}activeQuery={date_from:b.attr('data-date-from'),date_to:b.attr('data-date-to'),timezone:rowTimezone||@json($timezone),operator_user_id:b.data('operator'),type:b.data('type')};var mediaSource=b.attr('data-media-source'),shopDomain=b.attr('data-shop-domain');if(mediaSource)activeQuery.media_source=mediaSource;if(shopDomain)activeQuery.shop_domain=shopDomain;$('#assistantOrderDetailModal').modal('show');load(1);});
    $(document).on('click','.detail-page-btn:not([disabled])',function(){load(Number($(this).data('page')));});
})(jQuery);
</script>
@unless($isPersonalMode)
<script>
(function () {
    var button = document.getElementById('subscriptionDepartmentImageDownload');
    if (!button) return;
    var rows = @json(collect($departmentSummaryRows ?? [])->values());
    var title = {{ Illuminate\Support\Js::from(($reportProjectLabel ?? 'Shopify订阅报表').'部门汇总') }};
    var dateText = {{ Illuminate\Support\Js::from($dateFrom.' 至 '.$dateTo) }};
    function money(value) { return '$' + Number(value || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    button.addEventListener('click', function () {
        if (!rows.length) { window.alert('当前筛选范围暂无部门数据'); return; }
        button.disabled = true;
        try {
            var headers = ['项目名','媒体','团队','订单量','销售额','客单价','广告费','服务费','店铺手续费 USD','杂费 RMB','ROI','毛利'];
            var widths = [180,130,150,90,120,100,110,100,145,110,80,120], pad = 24, headH = 54, rowH = 42, totalH = 48;
            var total = {orders: 0, revenue: 0, spend: 0, service: 0, store: 0, misc: 0, profit: 0};
            var data = rows.map(function (row) {
                total.orders += Number(row.order_count || 0); total.revenue += Number(row.revenue || 0); total.spend += Number(row.ad_spend || 0);
                total.service += Number(row.service_fee || 0); total.store += Number(row.store_fee || 0); total.misc += Number(row.misc_fee_rmb || 0); total.profit += Number(row.profit || 0);
                return [title, row.media || '合并媒体', row.department || '未分配部门', String(row.order_count || 0), money(row.revenue), row.aov == null ? '—' : money(row.aov), money(row.ad_spend), money(row.service_fee), money(row.store_fee), '¥' + Number(row.misc_fee_rmb || 0).toFixed(2), row.roi == null ? '—' : Number(row.roi).toFixed(2), money(row.profit)];
            });
            var average = total.orders ? total.revenue / total.orders : 0, roi = total.spend ? total.revenue / total.spend : null;
            data.push(['汇总', '—', '—', String(total.orders), money(total.revenue), money(average), money(total.spend), money(total.service), money(total.store), '¥' + total.misc.toFixed(2), roi == null ? '—' : roi.toFixed(2), money(total.profit)]);
            var width = widths.reduce(function (sum, value) { return sum + value; }, 0), height = 130 + headH + data.length * rowH + totalH, ratio = Math.min(2, 30000 / Math.max(width + pad * 2, height));
            var canvas = document.createElement('canvas'); canvas.width = Math.ceil((width + pad * 2) * ratio); canvas.height = Math.ceil(height * ratio);
            var ctx = canvas.getContext('2d'); ctx.scale(ratio, ratio); ctx.fillStyle = '#f4f8fb'; ctx.fillRect(0, 0, width + pad * 2, height);
            ctx.fillStyle = '#173d5f'; ctx.font = '700 25px "Microsoft YaHei",Arial'; ctx.textAlign = 'center'; ctx.fillText(dateText + ' | ' + title, (width + pad * 2) / 2, 32); ctx.font = '500 16px "Microsoft YaHei",Arial'; ctx.fillText('部门数据汇总', (width + pad * 2) / 2, 62); ctx.textAlign = 'left'; ctx.fillStyle = '#acd4e9'; ctx.fillRect(pad, 88, width, 3);
            var y = 108, x = pad; ctx.font = '700 14px "Microsoft YaHei",Arial';
            headers.forEach(function (header, index) { ctx.fillStyle = '#b9d8ea'; ctx.fillRect(x, y, widths[index], headH); ctx.strokeStyle = '#66889b'; ctx.strokeRect(x + .5, y + .5, widths[index] - 1, headH - 1); ctx.fillStyle = '#173d5f'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(header, x + widths[index] / 2, y + headH / 2); x += widths[index]; });
            y += headH; data.forEach(function (row, rowIndex) { x = pad; var totalRow = rowIndex === data.length - 1; row.forEach(function (value, index) { ctx.fillStyle = totalRow ? '#c9e5b8' : (rowIndex % 2 ? '#fff' : '#edf5fa'); ctx.fillRect(x, y, widths[index], rowH); ctx.strokeStyle = '#9eb6c3'; ctx.strokeRect(x + .5, y + .5, widths[index] - 1, rowH - 1); ctx.fillStyle = '#233f52'; ctx.font = (totalRow ? '700 ' : '500 ') + '13px "Microsoft YaHei",Arial'; ctx.textAlign = 'center'; ctx.fillText(String(value), x + widths[index] / 2, y + rowH / 2); x += widths[index]; }); y += rowH; });
            var link = document.createElement('a'); link.download = title + '_' + dateText.replace(/\s+/g, '_') + '.png'; link.href = canvas.toDataURL('image/png'); document.body.appendChild(link); link.click(); link.remove();
        } catch (error) { window.alert('部门汇总图片生成失败'); if (window.console) console.error(error); } finally { button.disabled = false; }
    });
})();
</script>
@endunless
@endpush

@include('portals.partials.report-calculations', ['calculationConfig' => ['kind'=>'subscription-dashboard', 'roiRevenue'=>$totals['first_roi_revenue'] ?? null, 'coefficient'=>$profitCoefficient ?? null]])
