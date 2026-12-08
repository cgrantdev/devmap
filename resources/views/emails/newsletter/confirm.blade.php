@extends('emails.newsletter.layout', [
    'title' => 'Confirm your email',
    'preheader' => 'One click to confirm, and you are set.',
])

@section('content')
  <h1 style="margin:0 0 10px;font-size:22px;line-height:1.3;color:#0B1020;">Confirm your email</h1>
  <p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#374151;">
    Click the button to confirm you want email from Peptidemap:
  </p>
  <ul style="margin:0 0 20px;padding-left:20px;font-size:14px;line-height:1.6;color:#374151;">
    @if ($weekly)
      <li>The weekly email: the biggest peptide price drops, sales and new vendor codes.</li>
    @endif
    @foreach ($alertNames as $name)
      <li>An email when {{ $name }} prices drop.</li>
    @endforeach
  </ul>
  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;">
    <tr>
      <td style="border-radius:10px;background:#0369A1;">
        <a href="{{ $confirmUrl }}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px;">Confirm my email</a>
      </td>
    </tr>
  </table>
  <p style="margin:0 0 6px;font-size:13px;line-height:1.55;color:#6B7280;">
    Or paste this link into your browser:<br>
    <a href="{{ $confirmUrl }}" style="color:#0369A1;word-break:break-all;">{{ $confirmUrl }}</a>
  </p>
  <p style="margin:14px 0 0;font-size:13px;line-height:1.55;color:#6B7280;">
    The link works for {{ $days }} days. If you did not sign up, ignore this email and you will not hear from us again.
  </p>
@endsection

@section('footer')
  <p style="margin:0;">Someone entered this address at peptidemap.com.</p>
@endsection
