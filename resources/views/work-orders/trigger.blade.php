@if (config('work_orders.enabled') && $workOrderUser instanceof \App\Models\AdminUser && (int) $workOrderUser->status === \App\Models\AdminUser::STATUS_ACTIVE)
    @php($workOrderTitle = __('work_orders.'.($workOrderUser->isAdministrator() ? 'all_title' : 'title')))
    <li class="erp-wo-trigger">
        <a href="#" data-work-orders-open aria-haspopup="dialog" aria-controls="erp-work-orders-dialog"
            title="{{ $workOrderTitle }}" aria-label="{{ $workOrderTitle }}">
            <i class="fa fa-wrench" aria-hidden="true"></i>
            <span class="label label-warning" data-wo-badge hidden></span>
        </a>
    </li>
@endif
