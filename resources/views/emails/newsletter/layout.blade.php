<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $title ?? 'Peptidemap' }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F6FA;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0B1020;">
  @if (!empty($preheader))
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader }}</div>
  @endif
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F6FA;padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;">
          <tr>
            <td style="padding:0 4px 16px;">
              <a href="{{ url('/') }}" style="text-decoration:none;">
                <img src="{{ url('/images/logo.png?v=2') }}" alt="Peptidemap" width="132" style="display:block;height:auto;border:0;">
              </a>
            </td>
          </tr>
          <tr>
            <td style="background:#ffffff;border:1px solid #E3E8F0;border-radius:14px;padding:28px 28px 24px;">
              @yield('content')
            </td>
          </tr>
          <tr>
            <td style="padding:18px 8px 0;font-size:11.5px;line-height:1.6;color:#6B7280;">
              @yield('footer')
              <p style="margin:10px 0 0;">Peptidemap lists research peptides for laboratory research use only. Not for human consumption.</p>
              @if (!empty($postalAddress))
                <p style="margin:10px 0 0;">Peptidemap · {{ $postalAddress }}</p>
              @endif
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
