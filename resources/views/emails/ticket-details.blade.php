<table role="presentation" cellpadding="0" cellspacing="0" style="margin:16px 0;font-size:15px;">
<tr><td style="padding:2px 16px 2px 0;color:#525252;">Nama</td><td>{{ $booking->full_name }}</td></tr>
<tr><td style="padding:2px 16px 2px 0;color:#525252;">Kode agency</td><td>{{ $booking->agency_code }}</td></tr>
<tr><td style="padding:2px 16px 2px 0;color:#525252;">Jenis tiket</td><td>{{ $booking->ticketType->code->label() }}</td></tr>
@if (! empty($info['date']))<tr><td style="padding:2px 16px 2px 0;color:#525252;">Tanggal</td><td>{{ $info['date'] }}</td></tr>@endif
@if (! empty($info['location']))<tr><td style="padding:2px 16px 2px 0;color:#525252;">Lokasi</td><td>{{ $info['location'] }}</td></tr>@endif
</table>
