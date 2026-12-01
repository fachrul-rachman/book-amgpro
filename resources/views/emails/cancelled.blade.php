@extends('emails.layout')
@section('content')
<p>Halo {{ $booking->full_name }},</p>
<p>Tiket Anda untuk {{ $eventName }} telah dibatalkan. QR pada tiket tersebut tidak berlaku lagi.</p>
<p><strong>Alasan:</strong> {{ $booking->cancellation_reason }}</p>
<p>Untuk informasi lebih lanjut, silakan hubungi panitia.</p>
@endsection
