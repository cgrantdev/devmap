{{-- Plain-text part: values print raw ({!! !!}), since HTML escaping would show &amp; for &. --}}
Confirm your email

Open this link to confirm you want email from Peptidemap:
{!! $confirmUrl !!}

@if ($weekly)
- The weekly email: the biggest peptide price drops, sales and new vendor codes.
@endif
@foreach ($alertNames as $name)
- An email when {!! $name !!} prices drop.
@endforeach

The link works for {{ $days }} days. If you did not sign up, ignore this email and you will not hear from us again.

Peptidemap lists research peptides for laboratory research use only. Not for human consumption.
