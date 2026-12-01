<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:16px;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;color:#171717;">
<div style="max-width:560px;margin:0 auto;background:#ffffff;padding:24px;border-radius:8px;line-height:1.5;">
<p style="margin:0 0 16px;font-size:18px;font-weight:bold;">{{ $eventName }}</p>
@yield('content')
@if (! empty($info['help_contact']))
<p style="margin:24px 0 0;font-size:14px;color:#525252;">{{ $info['help_contact'] }}</p>
@endif
</div>
</body>
</html>
