<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscription required · SchoolPilot</title>
    <style>
        body{font-family:Arial,sans-serif;background:#f4f7f8;color:#172b36;margin:0;min-height:100vh;display:grid;place-items:center;padding:24px}
        main{max-width:560px;background:#fff;border:1px solid #dce5e8;border-radius:16px;padding:32px;box-shadow:0 12px 40px rgba(20,45,55,.08)}
        h1{font-size:1.6rem;margin-top:0}p{line-height:1.6;color:#52636b}.status{display:inline-block;padding:6px 10px;border-radius:999px;background:#fff1d6;color:#805500;font-size:.85rem;font-weight:700;text-transform:capitalize}
    </style>
</head>
<body>
<main>
    <h1>School subscription needs attention</h1>
    <p class="status">{{ str_replace('_', ' ', $subscriptionStatus) }}</p>
    @if (!empty($subscriptionPlan))
        <p>Plan: <strong>{{ $subscriptionPlan }}</strong></p>
    @endif
    @if ($subscriptionEndsAt)
        <p>The subscription on this school account ended or is scheduled outside its active period (end date: {{ $subscriptionEndsAt }}).</p>
    @else
        <p>This school account does not currently have an active subscription.</p>
    @endif
    @if ($subscriptionStatus === 'trial expired')
        <p>Your 30-day free trial has ended. Choose a SchoolPilot subscription to continue using the school workspace. Your school data is preserved and will remain available when access is restored.</p>
    @else
        <p>Access to the school workspace is paused. Please contact your school administrator or SchoolPilot support to renew or reactivate the subscription.</p>
    @endif
</main>
</body>
</html>
