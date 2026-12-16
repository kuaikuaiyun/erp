@php
    $lines = [];
    foreach ($changes ?? [] as $label => $value) {
        $lines[] = $label.'：'.$value;
    }
    foreach ($fields as $label => $value) {
        if (!isset($changes[$label])) {
            $lines[] = $label.'：'.$value;
        }
    }
@endphp
<div style="min-width:170px;max-width:460px;white-space:normal;overflow-wrap:anywhere;line-height:1.7">
    @if (!$lines)
        <span class="text-muted">无可展示参数</span>
    @else
        @if (!empty($changes))<span class="label label-success">变更</span> @endif
        {{ $lines[0] }}
        @if (count($lines) > 1)
            <details>
                <summary style="cursor:pointer;color:#1875ad">展开其余 {{ count($lines) - 1 }} 项</summary>
                @foreach (array_slice($lines, 1) as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </details>
        @endif
    @endif
</div>
