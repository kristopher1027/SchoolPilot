<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reset your SchoolPilot password</title></head>
<body style="margin:0;padding:28px;background:#f4f7fa;font-family:Arial,sans-serif;color:#172b43">
    <main style="max-width:560px;margin:0 auto;padding:32px;background:#fff;border:1px solid #e3ebf2;border-radius:14px">
        <h1 style="margin-top:0;color:#10243d">Reset your password</h1>
        <p>We received a request to reset the password for your SchoolPilot school administrator account.</p>
        <p style="margin:28px 0"><a href="{{ $resetUrl }}" style="display:inline-block;padding:13px 20px;border-radius:8px;background:#1768a8;color:#fff;text-decoration:none;font-weight:bold">Reset password</a></p>
        <p>This link expires in {{ $expiresInMinutes }} minutes and can only be used once.</p>
        <p>If you did not request this change, you can ignore this email. Your current password will remain unchanged.</p>
        <p style="margin-bottom:0;color:#64748b">SchoolPilot Security</p>
    </main>
</body>
</html>
