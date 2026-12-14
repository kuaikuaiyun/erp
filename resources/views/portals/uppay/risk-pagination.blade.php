<div class="risk-footer">
    <span class="risk-muted">显示 {{ $alerts->firstItem() ?? 0 }}–{{ $alerts->lastItem() ?? 0 }} {{ $resultUnit ?? '条' }}，共 {{ number_format($alerts->total()) }} {{ $resultUnit ?? '条' }}</span>
    <nav class="finance-numbered-pages" aria-label="{{ $paginationLabel ?? '检查结果分页' }}">
        <form method="get" class="finance-page-size">
            @foreach(\Illuminate\Support\Arr::except($filters, ['per_page', 'page']) as $key => $value)
                @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <label for="risk-page-size">每页</label>
            <select id="risk-page-size" class="form-control" name="per_page" @if($submitPageSize ?? false) onchange="this.form.requestSubmit()" @else data-risk-page-size @endif>
                @foreach([5, 10, 20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($alerts->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </form>
        @if($alerts->onFirstPage())<button class="btn btn-default" type="button" disabled>上一页</button>
        @else<a class="btn btn-default" href="{{ $alerts->previousPageUrl() }}">上一页</a>@endif
        <strong aria-current="page">第 {{ $alerts->currentPage() }} / {{ $alerts->lastPage() }} 页</strong>
        @if($alerts->hasMorePages())<a class="btn btn-default" href="{{ $alerts->nextPageUrl() }}">下一页</a>
        @else<button class="btn btn-default" type="button" disabled>下一页</button>@endif
        @if(($showPageJump ?? true) && $alerts->lastPage() > 1)
            <form class="finance-page-jump" method="get">
                @foreach(\Illuminate\Support\Arr::except($filters, 'page') as $key => $value)
                    @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <label>跳至 <input class="form-control" type="number" name="page" min="1" max="{{ $alerts->lastPage() }}" placeholder="页码" required aria-label="跳转页码"></label>
                <button class="btn btn-primary" type="submit">跳转</button>
            </form>
        @endif
    </nav>
</div>
