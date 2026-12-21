@extends('portal.layout')
@section('page_title', '开户需求')
@push('styles')
<style>
.status-pill.rejected{background:#fde2e2;color:#b42318}
.opening-form .flt-picker summary[aria-invalid="true"]{border-color:#b42318;outline:1px solid #b42318}
.opening-form .opening-field-error{margin-top:5px;color:#b42318;font-size:13px}
</style>
@endpush
@push('styles')
<style>.opening-box{border:0;border-radius:12px;box-shadow:0 5px 18px rgba(31,67,98,.09);overflow:hidden}.opening-box .box-header{padding:15px 18px}.opening-form{display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:14px;padding:18px}.opening-form .form-group{margin:0}.opening-form label{color:#526d82}.opening-form .form-control{height:38px;border-radius:6px}.opening-form textarea.form-control{height:auto;min-height:88px;resize:vertical}.opening-remark,.opening-actions{grid-column:1/-1}.opening-extra{display:none}.opening-table{min-width:1250px;margin:0}.opening-table th{background:#eaf3f9;text-align:center}.status-pill{display:inline-block;padding:5px 11px;border-radius:15px;font-size:12px}.status-pill.pending{background:#fff0c2;color:#986700}.status-pill.processed{background:#dff5e9;color:#18784c}@media(max-width:900px){.opening-form{grid-template-columns:1fr}}</style>
@endpush
@include('portals.operation.daily-submissions.partials.template-assets')
@section('content')
<section class="content-header"><h1>开户需求 <small>提交广告平台开户资料</small></h1></section>
<section class="content daily-submission-template-page">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><strong>提交失败：</strong>{{ $errors->first() }}</div>@endif
<div class="box opening-box"><div class="box-header with-border"><h3 class="box-title">填写开户需求</h3></div>
<form method="post" action="{{ route('operation.daily-submissions.account-opening.store') }}">@csrf<div class="opening-form">
@if($isBoss)<div class="form-group"><label>提交运营账号 *</label><select class="form-control" id="opening-operator" name="operator_user_id" data-url="{{ route('operation.daily-submissions.index',['type'=>'account-opening']) }}" data-filter-multiselect data-placeholder="请选择运营账号" data-search-placeholder="搜索运营账号" required>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @selected((int)$selectedOperator->id===(int)$operator->id)>{{ $operator->name ?: $operator->username }}（{{ $operator->username }}）</option>@endforeach</select></div>@endif
<div class="form-group"><label for="opening-project">项目 *</label><select class="form-control" id="opening-project" name="project_id" data-filter-multiselect data-placeholder="请选择项目" data-search-placeholder="搜索项目" required><option value="">请选择项目</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string)old('project_id') === (string)$project->id)>{{ $project->name }}</option>@endforeach</select></div>
<div class="form-group"><label>广告代理 *</label><select class="form-control" id="opening-agency-name" data-filter-multiselect data-placeholder="请选择广告代理" data-search-placeholder="搜索广告代理" required><option value="">请选择广告代理</option>@foreach(array_keys($advertisingAgencyGroups) as $agencyName)<option value="{{ $agencyName }}">{{ $agencyName }}</option>@endforeach</select></div>
<div class="form-group"><label>社媒 *</label><select class="form-control" id="opening-media" name="agency_id" data-old-agency-id="{{ old('agency_id') }}" required disabled><option value="">请先选择广告代理</option></select></div>
<div class="form-group"><label>开户数量 *</label><input class="form-control" type="number" name="quantity" min="1" max="10000" value="{{ old('quantity',1) }}" required></div>
<div class="form-group opening-extra" id="opening-email-wrap"><label>邮箱 *</label><input class="form-control" id="opening-email" type="text" name="email" value="{{ old('email') }}"></div>
<div class="form-group opening-extra" id="opening-domain-wrap">
    <label for="opening-domain">域名 *</label>
    <input class="form-control" id="opening-domain" name="domain" value="{{ old('domain') }}" placeholder="例如 example.com 或 无" aria-describedby="opening-domain-hint" maxlength="253" disabled>
    <div class="help-block" id="opening-domain-hint">该域名首次在 Google 投放时，请填写域名。之前已投放过，请填写<strong>“无”</strong>。</div>
</div>
<div class="form-group opening-extra" id="opening-profile-wrap"><label>个号链接 *</label><input class="form-control" id="opening-profile" type="text" name="profile_link" value="{{ old('profile_link') }}"></div>
<div class="form-group opening-extra" id="opening-bcid-wrap"><label>BCID *</label><input class="form-control" id="opening-bcid" name="bcid" value="{{ old('bcid') }}"></div>
<div class="form-group opening-remark"><label>备注</label><textarea class="form-control" name="remark" rows="3" maxlength="2000" placeholder="请输入备注内容（可不填）">{{ old('remark') }}</textarea></div>
<div class="opening-actions"><button class="btn btn-primary" type="submit"><i class="fa fa-send"></i> 提交开户需求</button></div>
</div></form></div>
<div class="box opening-box"><div class="box-header with-border"><h3 class="box-title">提交记录 <small>共 {{ $history->total() }} 条</small></h3></div><div class="table-responsive"><table class="table table-bordered table-hover opening-table"><thead><tr><th>提交时间</th><th>运营</th><th>项目</th><th>广告代理</th><th>社媒</th><th>数量</th><th>邮箱</th><th>域名</th><th>个号链接</th><th>BCID</th><th>备注</th><th>状态</th><th>助理回复</th><th>处理人/时间</th></tr></thead><tbody>@forelse($history as $item)<tr><td>{{ $item->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td>{{ $item->operator_name }}</td><td>{{ $item->project_name ?: '—' }}</td><td>{{ $item->agency_name ?: '—' }}</td><td>{{ $item->media }}</td><td>{{ $item->quantity }}</td><td>{{ $item->email ?: '—' }}</td><td style="min-width:120px;overflow-wrap:anywhere">{{ $item->domain ?: '—' }}</td><td>{{ $item->profile_link ?: '—' }}</td><td>{{ $item->bcid ?: '—' }}</td><td style="white-space:pre-wrap;min-width:180px">{{ $item->remark ?: '—' }}</td><td><span class="status-pill {{ $item->status }}">{{ $item->statusLabel() }}</span>
@if($item->canDiscussProgress())
    <div style="margin-top:6px">@include('portals.shared.store-launch-comments', ['commentRoute' => 'operation.daily-submissions.account-opening.comments'])</div>
@endif
</td><td style="white-space:pre-wrap;min-width:220px">{{ $item->response_text ?: '—' }}</td><td>{{ $item->processed_by_name ?: '—' }}@if($item->processed_at)<br><small>{{ $item->processed_at->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>@endif</td></tr>@empty<tr><td colspan="14" class="text-center text-muted">暂无开户需求</td></tr>@endforelse</tbody></table></div>@include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $history, 'unit' => '条记录'])</div>
</section>
@endsection
@push('scripts')
<script>
(function () {
    // The searchable picker hides the native select, so its validation bubble is invisible.
    document.querySelectorAll('.opening-form select[data-filter-multiselect][required]').forEach(function (select) {
        var group = select.closest('.form-group');
        var error = document.createElement('div');
        error.id = select.id + '-error';
        error.className = 'opening-field-error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        group.appendChild(error);

        select.addEventListener('invalid', function (event) {
            var trigger = group.querySelector('.flt-picker summary');
            if (!trigger || !select.validity.valueMissing) return;
            event.preventDefault();
            error.hidden = false;
            error.textContent = select.dataset.placeholder + '。';
            trigger.setAttribute('aria-invalid', 'true');
            trigger.setAttribute('aria-describedby', error.id);
            if (select.form.querySelector(':invalid') === select) trigger.focus();
        });

        select.addEventListener('change', function () {
            if (!select.validity.valid) return;
            error.hidden = true;
            var trigger = group.querySelector('.flt-picker summary');
            if (trigger) {
                trigger.removeAttribute('aria-invalid');
                trigger.removeAttribute('aria-describedby');
            }
        });
    });
})();
</script>
<script>(function(){var agency=document.getElementById('opening-agency-name'),media=document.getElementById('opening-media'),operator=document.getElementById('opening-operator'),groups=@json($advertisingAgencyGroups),oldAgencyId=String(media.getAttribute('data-old-agency-id')||''),emailWrap=document.getElementById('opening-email-wrap'),profileWrap=document.getElementById('opening-profile-wrap'),bcidWrap=document.getElementById('opening-bcid-wrap'),email=document.getElementById('opening-email'),profile=document.getElementById('opening-profile'),bcid=document.getElementById('opening-bcid');
var domain = document.getElementById('opening-domain');
function validateDomain() {
    domain.setCustomValidity(domain.required && !domain.value.trim() ? 'Google 开户必须填写域名。' : '');
}
domain.addEventListener('input', validateDomain);
function toggle() {
    var current = media.options[media.selectedIndex]?.dataset.openingType;
    var needsEmail = ['facebook', 'email', 'google'].includes(current);
    emailWrap.style.display = needsEmail ? 'block' : 'none';
    profileWrap.style.display = current === 'facebook' ? 'block' : 'none';
    bcidWrap.style.display = current === 'tiktok' ? 'block' : 'none';
    document.getElementById('opening-domain-wrap').style.display = current === 'google' ? 'block' : 'none';
    domain.disabled = current !== 'google';
    domain.required = current === 'google';
    validateDomain();
    email.required = needsEmail;
    profile.required = current === 'facebook';
    bcid.required = current === 'tiktok';
}
function fill(selected){var options=groups[agency.value]||[];media.innerHTML='<option value="">'+(options.length?'请选择社媒':'该代理暂无可用社媒')+'</option>';options.forEach(function(item){var option=document.createElement('option');option.value=item.key;option.dataset.openingType=item.openingType;option.textContent=item.media;if(String(item.key)===String(selected||''))option.selected=true;media.appendChild(option)});media.disabled=!options.length;toggle()}agency.addEventListener('change',function(){fill('')});media.addEventListener('change',toggle);if(oldAgencyId){Object.keys(groups).some(function(name){if((groups[name]||[]).some(function(item){return String(item.key)===oldAgencyId})){agency.value=name;fill(oldAgencyId);return true}return false})}else toggle();if(operator)operator.addEventListener('change',function(){location.href=this.dataset.url+'?operator_user_id='+encodeURIComponent(this.value)});})();</script>
@endpush
