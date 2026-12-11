@extends('portal.layout')
@section('page_title', '邮箱验证码接收器')
@push('styles')
<style>.mail-page{max-width:920px;margin:0 auto}.mail-card{border:0;border-radius:12px;box-shadow:0 4px 18px rgba(29,70,102,.09)}.mail-card .box-body{padding:24px}.mail-grid{display:grid;grid-template-columns:2fr 1fr;gap:18px}.mail-actions{display:flex;gap:12px;align-items:center;margin-top:20px}.mail-note{margin-top:18px;padding:12px 14px;border-radius:6px;background:#eef7fc;color:#41677e}.mail-result{margin-top:18px;padding:25px;border:1px solid #bfe4d4;border-radius:10px;background:#f2fbf7;text-align:center}.mail-code{display:inline-block;margin:10px;padding:10px 25px;border-radius:8px;background:#fff;color:#117653;font:700 34px Consolas,monospace;letter-spacing:6px}.mail-meta{display:grid;grid-template-columns:100px 1fr;gap:8px 14px;text-align:left}.mail-meta dd{margin:0;word-break:break-all}@media(max-width:767px){.mail-grid{grid-template-columns:1fr}}</style>
@endpush
@section('content')
<section class="content-header"><h1>邮箱验证码接收器 <small>从已保存的邮箱账号获取最新验证码</small></h1></section>
<section class="content mail-page"><div class="box mail-card"><div class="box-body">
<form method="post" action="{{ route('assistant.mailbox-verification-code.fetch') }}" id="mail-form">@csrf
<div class="form-group"><label>助理部门</label><select class="form-control" name="assistant_department_id" onchange="window.location='{{ route('assistant.mailbox-verification-code.index') }}?assistant_department_id='+this.value">@foreach($assistantDepartments as $department)<option value="{{ $department->id }}" @selected($department->id===$selectedAssistantDepartment->id)>{{ $department->name }}</option>@endforeach</select></div>
<div class="mail-grid"><div class="form-group"><label>邮箱账号 *</label><select class="form-control" name="mailbox_account_id" required @disabled($accounts->isEmpty())><option value="">请选择邮箱账号</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected((int)($input['mailbox_account_id'] ?? old('mailbox_account_id')) === $account->id)>{{ $account->email }}（{{ ['gmail'=>'Gmail','163'=>'163 邮箱','outlook'=>'Outlook'][$account->provider] ?? $account->provider }}）</option>@endforeach</select></div>
<div class="form-group"><label>查找时间范围</label><select class="form-control" name="hours">@foreach([1=>'最近 1 小时',6=>'最近 6 小时',24=>'最近 24 小时',72=>'最近 3 天'] as $hours=>$label)<option value="{{ $hours }}" @selected((int)($input['hours'] ?? 24)===$hours)>{{ $label }}</option>@endforeach</select></div></div>
@if($accounts->isEmpty())<div class="alert alert-warning">还没有可用邮箱，请先到“账号信息”添加并启用账号。</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if($mailboxError)<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> {{ $mailboxError }}</div>@endif
<div class="mail-actions"><button class="btn btn-primary" type="submit" id="mail-submit" @disabled($accounts->isEmpty())><i class="fa fa-envelope-open-o"></i> 获取最新验证码</button><a class="btn btn-default" href="{{ route('assistant.mailbox-accounts.index',['assistant_department_id'=>$selectedAssistantDepartment->id]) }}"><i class="fa fa-address-book-o"></i> 账号信息</a><span id="mail-loading" hidden><i class="fa fa-spinner fa-spin"></i> 正在查询…</span></div>
<div class="mail-note"><i class="fa fa-shield"></i> Gmail 应用专用密码已加密保存且不会回显；Outlook 邮件从统一转发邮箱 <strong>{{ $forwardingAddress }}</strong> 中匹配。系统不保存邮件正文或验证码。</div>
</form>
@if($result)<div class="mail-result"><div class="text-success"><i class="fa fa-check-circle"></i> 已获取最新验证码</div><div class="mail-code">{{ $result['code'] }}</div><dl class="mail-meta"><dt>查询邮箱</dt><dd>{{ $result['account'] }}</dd><dt>邮件主题</dt><dd>{{ $result['subject'] }}</dd><dt>发件人</dt><dd>{{ $result['from'] }}</dd><dt>接收时间</dt><dd>{{ $result['received_at'] ?: '邮件未提供时间' }}</dd><dt>邮件摘要</dt><dd>{{ $result['excerpt'] ?: '—' }}</dd><dt>读取方式</dt><dd>{{ $result['read_method'] }}</dd></dl></div>@endif
</div></div></section>
@endsection
@push('scripts')<script>document.getElementById('mail-form').addEventListener('submit',function(){document.getElementById('mail-submit').disabled=true;document.getElementById('mail-loading').hidden=false;});</script>@endpush
