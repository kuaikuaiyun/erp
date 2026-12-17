<header class="audit-bar audit-heading">
    <div class="audit-group">
        <h1>@yield('page_title')</h1>
        <span class="audit-state pending"><i class="fa fa-clock-o"></i> 待审核 <b>{{ $pendingCount }}</b></span>
    </div>
    <div class="audit-group">
        <a class="btn btn-default" id="audit-export" href="{{ route($auditRoute.'.export', $auditProject + request()->except(['page', 'report_ids'])) }}"><i class="fa fa-file-excel-o"></i> <span>导出当前数据</span></a>
        <a class="btn btn-default" href="{{ route($auditRoute.'.import-template', $auditProject) }}"><i class="fa fa-download"></i> 下载模板</a>
        <button class="btn btn-primary" type="button" data-toggle="modal" data-target="{{ $fashion ? '#fashion-import-modal' : '#review-import-modal' }}"><i class="fa fa-upload"></i> 批量导入</button>
    </div>
</header>
