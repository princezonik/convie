<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px 12px;background:#f6f5f2;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1c1b19;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">
<table role="presentation" width="100%" style="max-width:520px;background:#ffffff;border:1px solid #e4e1da;border-radius:12px;" cellspacing="0" cellpadding="0">
<tr><td style="padding:28px 28px 8px;font-size:15px;font-weight:700;letter-spacing:.02em;color:#0f5c4a;">Convie</td></tr>
<tr><td style="padding:0 28px;"><h1 style="font-size:21px;line-height:1.3;margin:8px 0 16px;">{{ $title }}</h1></td></tr>
@if ($code)
<tr><td style="padding:0 28px 16px;"><div style="font-size:32px;font-weight:700;letter-spacing:.3em;font-family:Menlo,Consolas,monospace;background:#f6f5f2;border-radius:8px;padding:14px;text-align:center;">{{ $code }}</div></td></tr>
@endif
@foreach ($lines as $line)
<tr><td style="padding:0 28px 12px;font-size:15px;line-height:1.55;">{{ $line }}</td></tr>
@endforeach
@if ($action)
<tr><td style="padding:8px 28px 24px;"><a href="{{ $action['url'] }}" style="display:inline-block;background:#0f5c4a;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 20px;border-radius:8px;">{{ $action['label'] }}</a></td></tr>
@endif
<tr><td style="padding:16px 28px 24px;font-size:12px;color:#6b6862;border-top:1px solid #e4e1da;">You are getting this because you have a Convie account.</td></tr>
</table>
</td></tr></table>
</body>
</html>
