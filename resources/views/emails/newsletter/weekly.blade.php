@extends('emails.newsletter.layout', [
    'title' => $subjectLine,
    'preheader' => $preheader,
    'postalAddress' => $postalAddress,
])

@section('content')
  <div style="font-size:11px;letter-spacing:0.1em;text-transform:uppercase;color:#0369A1;font-weight:700;margin:0 0 8px;">This week on Peptidemap</div>
  <h1 style="margin:0 0 6px;font-size:22px;line-height:1.3;color:#0B1020;">Price drops, sales and codes</h1>
  <p style="margin:0 0 22px;font-size:13.5px;line-height:1.55;color:#4B5563;">
    Prices are what vendors listed on {{ $date }}. They change often, so check the vendor's page before you order.
  </p>

  @if (count($drops))
    <h2 style="margin:0 0 12px;font-size:16px;line-height:1.35;color:#0B1020;">Biggest price drops this week</h2>
    @foreach ($drops as $d)
      @include('emails.newsletter.partials.drop', ['d' => $d])
    @endforeach
  @endif

  @if (count($sales))
    <h2 style="margin:22px 0 4px;font-size:16px;line-height:1.35;color:#0B1020;">Sales running now</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
      @foreach ($sales as $s)
        @include('emails.newsletter.partials.sale', ['s' => $s, 'showVendor' => true])
      @endforeach
    </table>
  @endif

  @if (count($newVendors))
    <h2 style="margin:22px 0 4px;font-size:16px;line-height:1.35;color:#0B1020;">New on Peptidemap</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
      @foreach ($newVendors as $v)
        <tr>
          <td style="padding:10px 0;border-top:1px solid #EEF1F6;font-size:14px;line-height:1.5;color:#374151;">
            <a href="{{ $v['url'] }}" style="font-weight:600;color:#0B1020;text-decoration:none;">{{ $v['vendor'] }}</a>
            @if (!empty($v['code']))
              <span style="color:#4B5563;"> · Peptidemap code <strong style="color:#0B1020;">{{ $v['code'] }}</strong>{{ !empty($v['code_pct']) ? ' for '.$v['code_pct'].'% off' : '' }}</span>
            @endif
          </td>
        </tr>
      @endforeach
    </table>
  @endif

  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 0;">
    <tr>
      <td style="border-radius:10px;background:#0B1020;">
        <a href="{{ $compareUrl }}" style="display:inline-block;padding:11px 20px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px;">Compare prices on Peptidemap</a>
      </td>
    </tr>
  </table>
@endsection

@section('footer')
  <p style="margin:0;">
    You get this because you signed up for the weekly Peptidemap email.
    <a href="{{ $unsubscribeUrl }}" style="color:#4B5563;text-decoration:underline;">Unsubscribe</a>
    · <a href="{{ $unsubscribeAllUrl }}" style="color:#4B5563;text-decoration:underline;">Stop all Peptidemap email</a>
  </p>
@endsection
