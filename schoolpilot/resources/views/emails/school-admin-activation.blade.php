<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Activate your SchoolPilot account</title></head>
<body style="margin:0;padding:28px;background:#f4f7fa;font-family:Arial,sans-serif;color:#172b43">
<main style="max-width:560px;margin:0 auto;padding:32px;background:#fff;border:1px solid #e3ebf2;border-radius:14px">
    <h1 style="margin-top:0;color:#10243d">Welcome to SchoolPilot</h1>
    <p>Hello {{ $adminName }},</p>
    <p>Your school, <strong>{{ $schoolName }}</strong>, is ready. Activate your administrator account by choosing a secure password.</p>
    <p style="margin:28px 0"><a href="{{ $activationUrl }}" style="display:inline-block;padding:13px 20px;border-radius:8px;background:#1768a8;color:#fff;text-decoration:none;font-weight:bold">Activate administrator account</a></p>
    <p>This link expires after 48 hours and can only be used once.</p>
    <p>If you were not expecting this invitation, you can ignore this email.</p>
    <p style="color:#64748b">SchoolPilot Security</p>
</main>
</body>
</html>
