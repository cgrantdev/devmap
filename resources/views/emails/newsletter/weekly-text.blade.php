{{-- Plain-text part: values print raw ({!! !!}), since HTML escaping would show &amp; for &. --}}
This week on Peptidemap: price drops, sales and codes
Prices are what vendors listed on {!! $date !!}. They change often, so check the vendor's page before you order.
@if (count($drops))

BIGGEST PRICE DROPS THIS WEEK
@foreach ($drops as $d)

{!! $d['name'] !!} at {!! $d['vendor'] !!}
{!! $d['symbol'] !!}{{ number_format($d['old_price'], 2) }} -> {!! $d['symbol'] !!}{{ number_format($d['new_price'], 2) }} ({{ $d['drop_label'] }}% lower)
@if (!empty($d['coupon_code']))
Peptidemap code {!! $d['coupon_code'] !!}{!! !empty($d['coupon_pct']) ? ' for '.$d['coupon_pct'].'% off' : '' !!}
@endif
{!! $d['go_url'] !!}
@endforeach
@endif
@if (count($sales))

SALES RUNNING NOW
@foreach ($sales as $s)

{!! $s['vendor'] !!}: {!! $s['title'] !!}{!! !empty($s['code']) ? ' with code '.$s['code'] : '' !!}{!! !empty($s['ends']) ? ' until '.$s['ends'] : '' !!}.
{!! $s['url'] !!}
@endforeach
@endif
@if (count($newVendors))

NEW ON PEPTIDEMAP
@foreach ($newVendors as $v)
{!! $v['vendor'] !!}{!! !empty($v['code']) ? ' (Peptidemap code '.$v['code'].')' : '' !!}: {!! $v['url'] !!}
@endforeach
@endif

Compare prices: {!! $compareUrl !!}

---
You get this because you signed up for the weekly Peptidemap email.
Unsubscribe: {!! $unsubscribeUrl !!}
Stop all Peptidemap email: {!! $unsubscribeAllUrl !!}

Peptidemap lists research peptides for laboratory research use only. Not for human consumption.
@if (!empty($postalAddress))
Peptidemap · {!! $postalAddress !!}
@endif
