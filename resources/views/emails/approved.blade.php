@extends('emails.layout')
@section('content')
<p>Halo {{ $booking->full_name }},</p>
@if ($kind === 'resend')
<p>Berikut tiket Anda untuk {{ $eventName }}, dikirim ulang atas permintaan panitia. QR yang sama tetap berlaku.</p>
@else
<p>Pendaftaran Anda untuk {{ $eventName }} telah disetujui.</p>
@endif
@include('emails.ticket-details')
<p>QR tiket ada di lampiran email ini (<strong>{{ $attachmentName }}</strong>). Tunjukkan QR tersebut kepada petugas saat masuk. QR hanya berlaku satu kali, jangan dibagikan kepada orang lain.</p>
@if ($checkedIn)
<p><strong>Catatan:</strong> tiket ini sudah digunakan untuk check-in.</p>
@endif
@endsection
