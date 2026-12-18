<button type="button" class="flt-btn" data-toggle="modal" data-target="#fashion-order-export-modal" @disabled($orders->total() === 0)>
    <i class="fa fa-download" aria-hidden="true"></i> {{ $listText('export') }}
</button>
<div class="modal fashion-order-modal fashion-order-export-modal" id="fashion-order-export-modal" tabindex="-1" role="dialog" aria-labelledby="fashion-order-export-title">
    <div class="modal-dialog" role="document">
        <form class="modal-content" method="post" action="{{ route($exportRoute) }}" data-fashion-export data-loading="off">
            @csrf
            @foreach ($filters as $name => $value)
                @if ($name !== 'per_page' && $value !== null && $value !== '')
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endif
            @endforeach
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $listText('close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="fashion-order-export-title">{{ $listText('export') }}</h4>
            </div>
            <div class="modal-body">
                <label class="flt-export-choice">
                    <input type="radio" name="export_scope" value="filtered" checked>
                    <span>{{ $listText('export_filtered', ['count' => number_format($orders->total())]) }}</span>
                </label>
                <label class="flt-export-choice">
                    <input type="radio" name="export_scope" value="selected" data-fashion-export-selected disabled>
                    <span data-fashion-export-count data-template="{{ $listText('export_selected') }}">{{ $listText('export_selected', ['count' => 0]) }}</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="flt-btn" data-dismiss="modal">{{ $listText('close') }}</button>
                <button type="submit" class="flt-btn flt-primary" @disabled($orders->total() === 0)>{{ $listText('export_excel') }}</button>
            </div>
        </form>
    </div>
</div>
