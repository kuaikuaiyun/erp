@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/store-launch-comments.css') }}?v=20261219-1">
    @endpush
    @push('scripts')
        <dialog id="launch-chat" aria-labelledby="launch-chat-title">
            <header>
                <strong id="launch-chat-title">进度留言</strong>
                <button type="button" data-load-more hidden>加载更早留言</button>
                <button type="button" data-refresh><i class="fa fa-refresh"></i> 刷新</button>
                <button type="button" data-close aria-label="关闭">×</button>
            </header>
            <div class="lc-subject"></div>
            <div class="lc-thread" role="log" aria-label="留言记录"></div>
            <form data-loading="off">
                @csrf
                <textarea name="body" rows="3" required maxlength="1000" aria-label="进度留言" placeholder="填写当前进度、待确认事项或补充信息"></textarea>
                <p role="alert" hidden></p>
                <footer>
                    <span>助理和运营均可见，发送不会改变处理状态。</span>
                    <button class="btn btn-primary" type="submit">发送留言</button>
                </footer>
            </form>
        </dialog>
        <script src="{{ asset('js/store-launch-comments.js') }}?v=20261224-2"></script>
    @endpush
@endonce
<button type="button" class="btn lc-open" data-discussion="{{ route($commentRoute, $item) }}"
        data-subject="{{ $item->operator_name }} · {{ $item->project_name }} / {{ $item->website_system_name ?? $item->media }} #{{ $item->id }}">
    <i class="fa fa-comments-o" aria-hidden="true"></i> 进度留言 <b>{{ $item->comments_count }}</b>
    <span>@if($item->latestComment){{ $item->latestComment->author_name }}：{{ Str::limit($item->latestComment->body, 45) }}@endif</span>
</button>
