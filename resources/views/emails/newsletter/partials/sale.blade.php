{{-- One running sale. $s: title, code, ends, detail; vendor and url when $showVendor. --}}
<tr>
  <td style="padding:10px 0;border-top:1px solid #EEF1F6;font-size:14px;line-height:1.5;color:#374151;">
    @if (!empty($showVendor))
      <a href="{{ $s['url'] }}" style="font-weight:600;color:#0B1020;text-decoration:none;">{{ $s['vendor'] }}</a><br>
    @endif
    {{ $s['title'] }}{{ !empty($s['code']) ? ' with code ' : '' }}@if (!empty($s['code']))<strong style="color:#0B1020;">{{ $s['code'] }}</strong>@endif{{ !empty($s['ends']) ? ' until '.$s['ends'] : '' }}.
    @if (!empty($s['detail']))
      <div style="font-size:12px;color:#6B7280;margin-top:2px;">{{ $s['detail'] }}</div>
    @endif
  </td>
</tr>
