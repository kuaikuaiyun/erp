<div class="al-heading">
    <h2><i class="fa fa-list-ul"></i> 账号消耗明细 <span>{{ number_format($accounts->total()) }}</span></h2>
    <span><i class="fa fa-gift"></i> 礼金截图上传门槛 {{ '$'.number_format($threshold, 2) }}</span>
</div>
@forelse($accounts as $account)
    @if(!$review)
        @php($canUpload = $user->isAdministrator() || strcasecmp((string)$user->username,'kky_boss')===0 || (int)$account['operator_user_id']===(int)$user->getKey())
    @endif
    <article class="al-card">
        <div class="al-overview">
            <div class="al-identity">
                <h3><span class="al-identity-label">账号编号</span><span class="al-number">{{ $account['account_number'] ?: '—' }}</span></h3>
                <div class="al-name"><span class="al-identity-label">账户名</span><span>{{ $account['account_name'] ?: '—' }}</span></div>
            </div>
            <div>
                <span class="al-label">代理 / 广告社媒</span>
                <b>{{ $account['agency'] ?: '—' }}</b>
                <span class="al-media">{{ $account['media'] ?: '—' }}</span>
            </div>
            <div>
                @if($review)
                    @foreach($account['usage_history'] as $usage)
                        <div class="al-user">
                            <span class="al-label">{{ $usage['department'] ?: '—' }} · {{ $usage['start_date'] }} 起</span>
                            <b>{{ $usage['operator_name'] ?: '—' }}</b>
                            @if($loop->last)<span class="al-current">当前</span>@endif
                            {{ '$'.number_format($usage['spend'], 2) }}
                        </div>
                    @endforeach
                @else
                    <span class="al-label">{{ $account['department'] ?: '—' }}</span>
                    <b>{{ $account['operator_name'] }}</b>
                @endif
            </div>
            <div class="al-total">
                <span class="al-label">累计实际消耗</span>
                <strong>{{ '$'.number_format($account['total'], 2) }}</strong>
                <div class="al-track" aria-hidden="true">
                    <span style="width: {{ min(100, max(0, 100 * $account['total'] / max(1, $threshold))) }}%"></span>
                </div>
                @if(!$review && abs($account['total'] - $account['operator_total']) >= 0.01)
                    <small>本人归属 {{ '$'.number_format($account['operator_total'], 2) }}</small>
                @endif
            </div>
            <div>
                <span class="al-label">礼金截图</span>
                <div class="al-gift">
                    @if($account['total'] < $threshold)
                        <span class="al-muted">未达上传门槛</span>
                    @else
                        @if($account['uploaded_screenshot'])
                            @php($picture = route($screenshotRoute, $account['uploaded_screenshot']))
                            <a href="{{ $picture }}" target="_blank"><img class="gift-thumb" src="{{ $picture }}" alt="礼金图"></a>
                            <span class="al-current">已上传</span>
                        @endif
                        @if(!$review && $canUpload)
                            <button type="button" class="btn btn-xs btn-primary js-upload-open" data-key="{{ $account['account_key'] }}" data-toggle="modal" data-target="#spend-upload-modal">
                                <i class="fa fa-picture-o"></i> {{ $account['uploaded_screenshot'] ? '更换礼金图' : '上传礼金图' }}
                            </button>
                            <button type="button" class="btn btn-xs btn-link gift-example-btn" data-toggle="modal" data-target="#gift-example-modal">上传图片示例</button>
                        @elseif(!$account['uploaded_screenshot'])
                            <span class="al-pending">{{ $review ? '未上传' : '待本人上传' }}</span>
                        @endif
                    @endif
                </div>
            </div>
        </div>
        @if($review)
            <div class="al-details al-review">
                <div class="al-field al-store">
                    <span class="al-label">绑定店铺域名</span>
                    @if(in_array($portal->code,['zhuli','yunying-kanban'],true))
                        <form method="post" action="{{ route($appLovinBindingRoute) }}" class="store-binding-form">
                            @csrf
                            <input type="hidden" name="account_key" value="{{ $account['account_key'] }}">
                            <input type="hidden" name="account_number" value="{{ $account['account_number'] }}">
                            <select class="form-control input-sm js-store-binding" name="store_id" data-placeholder="输入域名或店铺名搜索">
                                <option value="">未绑定</option>
                                @foreach($stores->filter(fn($store)=>in_array((int)$account['operator_user_id'],$store->eligible_owner_ids??[],true)) as $store)
                                    <option value="{{ $store->id }}" @selected((int)optional($account['store_binding'])->assistant_domain_store_id===(int)$store->id)>{{ $store->domain }}{{ $store->shop_name ? '（'.$store->shop_name.'）' : '' }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-primary btn-xs" type="submit">保存</button>
                        </form>
                    @else @php($boundStore=$stores->firstWhere('id',(int)optional($account['store_binding'])->assistant_domain_store_id)) {{ $boundStore?->domain ?: '—' }}
                    @endif
                </div>
                <div class="al-field">
                    <span class="al-label">下户时间</span>
                    @if($canEditAccountDetails)
                        <form method="post" action="{{ route('assistant.applovin-spends.account-details.save') }}" class="account-closed-form">
                            @csrf
                            <input type="hidden" name="account_number" value="{{ $account['account_number'] }}">
                            <input class="form-control input-sm account-detail-input" type="date" name="closed_at" value="{{ $account['closed_at']?->format('Y-m-d') }}">
                            <button class="btn btn-primary btn-xs" type="submit" title="保存下户时间"><i class="fa fa-save"></i></button>
                        </form>
                    @else<span class="account-detail-readonly">{{ $account['closed_at']?->format('Y-m-d') ?: '—' }}</span>
                    @endif
                </div>
                <div class="al-field">
                    <span class="al-label">有赠金时间</span>
                    @if($canEditAccountDetails)
                        <form method="post" action="{{ route('assistant.applovin-spends.account-details.save') }}" class="account-closed-form">
                            @csrf
                            <input type="hidden" name="account_number" value="{{ $account['account_number'] }}">
                            <input class="form-control input-sm account-detail-input" type="date" name="gift_granted_at" value="{{ $account['gift_uploaded_at']?->format('Y-m-d') }}">
                            <button class="btn btn-primary btn-xs" type="submit" title="保存有赠金时间"><i class="fa fa-save"></i></button>
                        </form>
                    @else<span class="gift-uploaded-time">{{ $account['gift_uploaded_at']?->format('Y-m-d') ?: '—' }}</span>
                    @endif
                </div>
                <div class="al-field">
                    <span class="al-label">是否挂户</span>
                    @if($canEditAttachmentStatus)
                        <form method="post" action="{{ route('assistant.applovin-spends.account-details.save') }}" class="account-closed-form">
                            @csrf
                            <input type="hidden" name="account_number" value="{{ $account['account_number'] }}">
                            <select class="form-control input-sm" name="is_attached">
                                <option value="">未设置</option>
                                <option value="1" @selected($account['is_attached']===true)>是</option>
                                <option value="0" @selected($account['is_attached']===false)>否</option>
                            </select>
                            <button class="btn btn-primary btn-xs" type="submit" title="保存是否挂户"><i class="fa fa-save"></i></button>
                        </form>
                    @elseif($account['is_attached']===true)<span class="label label-success">是</span>
                    @elseif($account['is_attached']===false)<span class="label label-default">否</span>
                    @else<span class="text-muted">未设置</span>
                    @endif
                </div>
                @if($canViewBillingStatus)
                    <div class="al-field">
                        <span class="al-label">账单情况</span>
                        <button type="button" class="account-status-preview js-account-status-edit" title="点击查看完整账单情况" data-toggle="modal" data-target="#account-status-modal" data-account-number="{{ $account['account_number'] }}" data-account-name="{{ $account['account_name'] }}" data-account-status-note="{{ $account['account_status_note'] }}"><i class="fa fa-eye"></i> {{ $account['account_status_note'] ?: '未填写' }}</button>
                    </div>
                @endif
                <div class="al-field al-risk">
                    <span class="al-label">账户限额 / 风控等因素</span>
                    <div class="applovin-risk-readonly">{{ $account['risk_factors'] ?: '—' }}</div>
                </div>
            </div>
        @else
            <div class="al-details">
                <div class="al-field">
                    <span class="al-label">绑定店铺域名</span>
                    {{ $account['store_domain'] ?: '未绑定' }}
                </div>
                <div class="al-field">
                    <span class="al-label">下户时间</span>
                    {{ $account['closed_at']?->format('Y-m-d') ?: '—' }}
                </div>
                <div class="al-field">
                    <span class="al-label">有赠金时间</span>
                    {{ $account['gift_uploaded_at']?->format('Y-m-d') ?: '—' }}
                </div>
                <div class="al-field">
                    <span class="al-label">是否挂户</span>
                    @if($canUpload && trim((string)$account['account_number'])!=='')
                        <form method="post" action="{{ route($routePrefix.'.applovin-spends.attachment-status.save') }}" class="account-closed-form">
                            @csrf
                            <input type="hidden" name="account_key" value="{{ $account['account_key'] }}">
                            <select class="form-control input-sm" name="is_attached">
                                <option value="">未设置</option>
                                <option value="1" @selected($account['is_attached']===true)>是</option>
                                <option value="0" @selected($account['is_attached']===false)>否</option>
                            </select>
                            <button class="btn btn-primary btn-xs">保存</button>
                        </form>
                    @elseif($account['is_attached']===true)<span class="label label-success">是</span>
                    @elseif($account['is_attached']===false)<span class="label label-default">否</span>
                    @else<span class="text-muted">未设置</span>
                    @endif
                </div>
                <div class="al-field al-risk">
                    <span class="al-label">账户限额 / 风控等因素</span>
                    @if($canUpload && trim((string)$account['account_number'])!=='')
                        <form method="post" action="{{ route($routePrefix.'.applovin-spends.risk-note.save') }}" class="applovin-risk-form">
                            @csrf
                            <input type="hidden" name="account_key" value="{{ $account['account_key'] }}">
                            <textarea name="risk_factors" rows="2" maxlength="1000" placeholder="填写账户限额、风控等因素">{{ $account['risk_factors'] }}</textarea>
                            <button class="btn btn-primary btn-xs" type="submit">保存</button>
                        </form>
                    @else<div class="applovin-risk-readonly">{{ $account['risk_factors'] ?: '—' }}</div>
                    @endif
                </div>
            </div>
        @endif
    </article>
@empty
    <div class="al-empty"><i class="fa fa-inbox"></i>{{ $emptyMessage }}</div>
@endforelse
