<div class="audit-panel">
    <form id="bulk-review-form" method="post" action="{{ route($auditRoute.'.bulk-review') }}">
        @csrf
        @if($fashion)
            <input type="hidden" name="project_code" value="{{ $reviewProject['code'] }}">
        @endif
        <input type="hidden" name="{{ $fashion ? 'decision' : 'review_action' }}" id="bulk-review-action">
        <div class="audit-bar audit-tools">
            <h2>报表提交记录 <small>共 {{ $reports->total() }} 份 · 业绩统计时区 UTC{{ $fashion ? \App\Portals\Fashion\OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE : \App\Portals\Operation\OperationReportMetricsService::REPORT_TIMEZONE }}</small></h2>
            <div class="audit-group">
                <span id="bulk-review-count" aria-live="polite" data-format="{{ __('advertising.selected_reports') }}"></span>
                <button class="btn btn-success" type="button" id="bulk-approve" data-confirm="{{ __('advertising.confirm_approve') }}"><i class="fa fa-check"></i> 批量通过</button>
                <button class="btn btn-danger" type="button" id="bulk-reject"><i class="fa fa-times"></i> 批量不通过</button>
            </div>
        </div>
        <div id="bulk-reject-box" hidden>
            <label for="bulk-review-reason">统一审核不通过原因 <span class="text-red">*</span></label>
            <textarea class="form-control" id="bulk-review-reason" name="review_reason" rows="2" maxlength="1000" placeholder="请输入所选报表审核不通过的原因"></textarea>
            <button class="btn btn-danger" type="button" id="confirm-bulk-reject" data-confirm="{{ __('advertising.confirm_reject') }}">确认批量审核不通过</button>
            <button class="btn btn-default" type="button" id="cancel-bulk-reject">取消</button>
        </div>
        <div class="audit-grid audit-labels">
            <label><input type="checkbox" id="select-all-pending" aria-label="{{ __('advertising.select_pending') }}"><span>{{ __('advertising.select_pending') }}</span></label>
            <span>运营人员 / 团队</span><span>报表日期 / 提交时间</span><span>广告社媒 / 明细</span>
            <span class="audit-num">实际广告费</span><span class="audit-num">{{ $fashion ? 'ROI' : '首单 ROI' }}</span>
            <span class="audit-num">{{ $fashion ? '营业额 / 订单量' : '首单 / 整体利润' }}</span>
            <span>审核状态 / 审核人</span><span>操作</span>
        </div>
        @forelse($reports as $report)
            @include('portals.assistant.partials.advertising-audit-row')
        @empty
            <div class="audit-empty"><i class="fa fa-inbox"></i>{{ __('advertising.empty_reports') }}</div>
        @endforelse
    </form>
    @include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $reports, 'unit' => '份'])
</div>
