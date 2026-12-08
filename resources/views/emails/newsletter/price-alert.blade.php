@extends('emails.newsletter.layout', [
    'title' => $subjectLine,
    'preheader' => $preheader,
    'postalAddress' => $postalAddress,
])

@section('content')
  <div style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:#0369A1;font-weight:700;margin:0 0 8px;">Peptidemap price alert</div>

  @foreach ($items as $item)
    <div style="{{ $loop->first ? '' : 'margin-top:26px;padding-top:22px;border-top:1px solid #E3E8F0;' }}">
      @if ($item['kind'] === 'compound')
        <h1 style="margin:0 0 8px;font-size:20px;line-height:1.3;color:#0B1020;">{{ $item['name'] }} is cheaper</h1>
        <p style="margin:0 0 14px;font-size:14.5px;line-height:1.55;color:#374151;">
          The lowest price per mg on Peptidemap is now
          <strong style="color:#047857;">${{ number_format($item['new_per_mg'], 2) }}/mg</strong>,
          down {{ $item['drop_label'] }}% from ${{ number_format($item['old_per_mg'], 2) }}/mg when your alert {{ $item['since_label'] }}.
        </p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E3E8F0;border-radius:10px;margin:0 0 14px;">
          <tr>
            <td style="padding:12px 14px;">
              <a href="{{ $item['product_url'] }}" style="font-size:14px;font-weight:600;color:#0B1020;text-decoration:none;">{{ $item['listing'] }}</a>
              <div style="font-size:12.5px;color:#6B7280;margin-top:2px;">{{ $item['vendor'] }} · {{ $item['size_mg'] }} mg for ${{ number_format($item['listed_usd'], 2) }}</div>
            </td>
          </tr>
        </table>
        <a href="{{ $item['page_url'] }}" style="display:inline-block;padding:10px 18px;background:#0369A1;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;border-radius:9px;">Compare every {{ $item['name'] }} listing</a>
      @else
        <h1 style="margin:0 0 8px;font-size:20px;line-height:1.3;color:#0B1020;">{{ $item['headline'] }}</h1>
        @if (count($item['sales']))
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;">
            @foreach ($item['sales'] as $s)
              @include('emails.newsletter.partials.sale', ['s' => $s, 'showVendor' => false])
            @endforeach
          </table>
        @endif
        @if (count($item['drops']))
          <p style="margin:0 0 10px;font-size:14px;line-height:1.55;color:#374151;">Listings priced lower than when your alert {{ $item['since_label'] }}:</p>
          @foreach ($item['drops'] as $d)
            @include('emails.newsletter.partials.drop', ['d' => $d])
          @endforeach
        @endif
        <a href="{{ $item['page_url'] }}" style="display:inline-block;margin-top:4px;padding:10px 18px;background:#0369A1;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;border-radius:9px;">See {{ $item['name'] }} on Peptidemap</a>
      @endif
      <p style="margin:12px 0 0;font-size:12px;color:#6B7280;">
        <a href="{{ $item['stop_url'] }}" style="color:#6B7280;text-decoration:underline;">Stop alerts for {{ $item['name'] }}</a>
      </p>
    </div>
  @endforeach
@endsection

@section('footer')
  <p style="margin:0;">
    You get this because you asked Peptidemap to email you when prices drop. Prices are what vendors list and change often.
    <a href="{{ $unsubscribeAlertsUrl }}" style="color:#4B5563;text-decoration:underline;">Stop all price alerts</a>
    · <a href="{{ $unsubscribeAllUrl }}" style="color:#4B5563;text-decoration:underline;">Stop all Peptidemap email</a>
  </p>
@endsection
