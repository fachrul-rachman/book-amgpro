@extends('emails.layout')
@section('content')
<p>Halo {{ $booking->full_name }},</p>
<p>Mohon maaf, pendaftaran Anda untuk {{ $eventName }} tidak dapat disetujui.</p>
<p><strong>Alasan:</strong> {{ $booking->rejection_reason }}</p>
<p>Anda dapat mendaftar kembali selama masa pendaftaran masih dibuka. Jika ada pertanyaan, silakan hubungi panitia.</p>
@endsection
