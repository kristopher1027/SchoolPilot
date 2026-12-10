<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Activate parent portal</title></head>
<body style="font-family:Arial,sans-serif;color:#1f2937;line-height:1.6">
    <h2>Welcome to {{ $schoolName }}</h2>
    <p>Hello {{ $parentName }},</p>
    <p>A parent portal account has been created for you. Use the secure link below to set your password and activate access to your child's school information.</p>
    <p><a href="{{ $activationUrl }}" style="display:inline-block;padding:12px 20px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:6px">Activate parent portal</a></p>
    <p>This link expires on {{ $expiresAt }} and can only be used once. If you were not expecting this email, you can ignore it.</p>
    <p>For your security, SchoolPilot never sends account passwords by email.</p>
</body>
</html>
