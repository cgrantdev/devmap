{{-- Plain-text part: values print raw ({!! !!}), since HTML escaping would show &amp; for &. --}}
Peptidemap price alert
@foreach ($items as $item)

@if ($item['kind'] === 'compound')
{!! $item['name'] !!} is cheaper
The lowest price per mg on Peptidemap is now ${{ number_format($item['new_per_mg'], 2) }}/mg, down {{ $item['drop_label'] }}% from ${{ number_format($item['old_per_mg'], 2) }}/mg when your alert {!! $item['since_label'] !!}.
{!! $item['listing'] !!} at {!! $item['vendor'] !!}: {{ $item['size_mg'] }} mg for ${{ number_format($item['listed_usd'], 2) }}
{!! $item['product_url'] !!}
Compare every listing: {!! $item['page_url'] !!}
@else
{!! $item['headline'] !!}
@foreach ($item['sales'] as $s)
- {!! $s['title'] !!}{!! !empty($s['code']) ? ' with code '.$s['code'] : '' !!}{!! !empty($s['ends']) ? ' until '.$s['ends'] : '' !!}.
@endforeach
@foreach ($item['drops'] as $d)
- {!! $d['name'] !!}: {!! $d['symbol'] !!}{{ number_format($d['old_price'], 2) }} -> {!! $d['symbol'] !!}{{ number_format($d['new_price'], 2) }} ({{ $d['drop_label'] }}% lower) {!! $d['go_url'] !!}
@endforeach
{!! $item['page_url'] !!}
@endif
Stop alerts for {!! $item['name'] !!}: {!! $item['stop_url'] !!}
@endforeach

---
You get this because you asked Peptidemap to email you when prices drop. Prices are what vendors list and change often.
Stop all price alerts: {!! $unsubscribeAlertsUrl !!}
Stop all Peptidemap email: {!! $unsubscribeAllUrl !!}

Peptidemap lists research peptides for laboratory research use only. Not for human consumption.
@if (!empty($postalAddress))
Peptidemap · {!! $postalAddress !!}
@endif
