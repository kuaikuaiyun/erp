<dialog class="account-review" id="account-review-{{ $account->id }}" aria-labelledby="review-title-{{ $account->id }}">
    <h4 id="review-title-{{ $account->id }}">{{ __('advertising.review_open') }} · {{ $account->account_number }}</h4>
    <p class="review-summary-line">{{ __('advertising.review_account') }} · {{ $account->agency }} / {{ $account->account_name }} / <b>{{ $account->media }}</b></p>
    <p class="text-danger"><i class="fa fa-exclamation-circle"></i> {{ __('advertising.review_'.$review['reason']) }}</p>
    @foreach($review['variants'] ?? [] as $number => $media)
        <p>{{ __('advertising.similar') }} · {{ $number }} · {{ implode(' / ', $media) }}</p>
    @endforeach
    @if($review['history'])
        <p>{{ __('advertising.review_evidence') }}</p>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead><tr>
                    @foreach(['project','name','medium','count','dates'] as $column)
                        <th>{{ __('advertising.review_'.$column) }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach(collect($review['history']['details'])->sortByDesc('latest') as $entry)
                        <tr>
                            <td>{{ $entry['project'] === 'shopify' ? 'Shopify' : \App\Portals\Fashion\OperationProjectCatalog::shortName($entry['project']) }}</td>
                            <td>{{ $entry['agency'] ?: '—' }}<br>{{ $entry['name'] ?: '—' }}</td>
                            <td><b>{{ $entry['media'] ?: '—' }}</b></td>
                            <td>{{ $entry['count'] }}</td>
                            <td>
                                <a target="_blank" rel="noopener" href="{{ route('assistant.advertising-spend-summary.index', [
                                    'project' => $entry['project'], 'date_from' => $entry['first'], 'date_to' => $entry['latest'],
                                    'account_number' => trim($account->account_number), 'exact_account' => 1,
                                    'media' => $entry['media'], 'agency' => $entry['agency'], 'account_name' => $entry['name'],
                                ]) }}">
                                    {{ $entry['first'] }}{{ $entry['first'] !== $entry['latest'] ? ' ~ '.$entry['latest'] : '' }}
                                    <i class="fa fa-external-link"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <small class="text-muted">{{ __('advertising.review_hint') }}</small>
    <form method="dialog" class="review-buttons">
        <button class="btn btn-default" type="submit">{{ __('advertising.review_close') }}</button>
        <button class="btn btn-primary" type="button" data-edit-id="account-edit-{{ $account->id }}">{{ __('advertising.review_edit') }}</button>
    </form>
</dialog>
