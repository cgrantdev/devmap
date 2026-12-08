{{-- One price drop card. $d is WeeklyDigest::presentDrop(). --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E3E8F0;border-radius:10px;margin:0 0 10px;">
  <tr>
    <td style="padding:12px 14px;">
      <a href="{{ $d['product_url'] }}" style="font-size:14px;font-weight:600;line-height:1.35;color:#0B1020;text-decoration:none;">{{ $d['name'] }}</a>
      <div style="font-size:12px;color:#6B7280;margin:2px 0 8px;">{{ $d['vendor'] }}</div>
      <div style="font-size:14px;color:#0B1020;">
        <span style="color:#9CA3AF;text-decoration:line-through;">{{ $d['symbol'] }}{{ number_format($d['old_price'], 2) }}</span>
        &nbsp;&rarr;&nbsp;
        <strong style="color:#047857;">{{ $d['symbol'] }}{{ number_format($d['new_price'], 2) }}</strong>
        &nbsp;
        <span style="display:inline-block;background:#ECFDF5;border:1px solid #A7F3D0;color:#047857;font-size:11px;font-weight:700;padding:1px 8px;border-radius:999px;">{{ $d['drop_label'] }}% lower</span>
      </div>
      <div style="margin-top:10px;font-size:12px;color:#4B5563;">
        <a href="{{ $d['go_url'] }}" style="display:inline-block;padding:8px 14px;background:#0369A1;color:#ffffff;font-size:13px;font-weight:600;text-decoration:none;border-radius:8px;">See it at {{ $d['vendor'] }}</a>
        @if (!empty($d['coupon_code']))
          &nbsp; Peptidemap code <strong style="color:#0B1020;">{{ $d['coupon_code'] }}</strong>{{ !empty($d['coupon_pct']) ? ' for '.$d['coupon_pct'].'% off' : '' }}
        @endif
      </div>
    </td>
  </tr>
</table>
