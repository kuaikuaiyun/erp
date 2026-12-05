@extends('portal.layout')

@section('page_title', __('logistics.manual_delivery.preview_title'))

@section('content')
    <section class="content-header"><h1>{{ __('logistics.manual_delivery.preview_title') }}</h1></section>
    <section class="content">
        <div class="box">
            <div class="box-header with-border">
                <p>{{ __('logistics.manual_delivery.preview_hint') }}</p>
                @foreach($counts as $status => $count)
                    <span class="label {{ $status === 'ready' ? 'label-success' : 'label-default' }}">{{ __('logistics.manual_delivery.statuses.'.$status) }} {{ $count }}</span>
                @endforeach
            </div>
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr>
                        <th scope="col">{{ __('logistics.manual_delivery.row') }}</th>
                        <th scope="col">{{ __('logistics.manual_delivery.tracking_number') }}</th>
                        <th scope="col">{{ __('logistics.manual_delivery.order') }}</th>
                        <th scope="col">{{ __('logistics.manual_delivery.result') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($entries as $entry)
                            <tr>
                                <td>{{ $entry['row'] }}</td>
                                <td>{{ $entry['number'] }}</td>
                                <td>{{ $entry['order_id'] ?? __('logistics.common.not_available') }}</td>
                                <td>{{ __('logistics.manual_delivery.statuses.'.$entry['status']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form class="box-footer" method="post" action="{{ route('logistics.orders.manual-delivery.confirm', $token) }}" data-loading="button">
                @csrf
                <input type="hidden" name="return_to" value="{{ $returnUrl }}">
                <a class="btn btn-default" href="{{ $returnUrl }}">{{ __('logistics.manual_delivery.back') }}</a>
                <button class="btn btn-primary" type="submit" @disabled(!$counts->get('ready'))>{{ __('logistics.manual_delivery.confirm') }}</button>
            </form>
        </div>
    </section>
@endsection
