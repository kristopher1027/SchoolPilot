<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activate School Administrator | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:Inter,system-ui,sans-serif;color:#172b43;background:linear-gradient(135deg,#f7fafc,#edf4fa)}.shell{width:min(100%,440px)}.brand{display:block;margin-bottom:24px;color:#10243d;text-align:center;font-size:1.35rem;font-weight:850;text-decoration:none}.card{padding:34px;border:1px solid #e3ebf2;border-radius:18px;background:white;box-shadow:0 24px 65px #183b5a18}h1{margin:0;text-align:center;font-size:1.7rem}.intro{margin:12px 0 24px;color:#64748b;text-align:center;line-height:1.6}label{display:block;margin:16px 0 7px;font-size:.9rem;font-weight:700}input{width:100%;padding:13px;border:1px solid #d6e0e9;border-radius:9px;font:inherit}button{width:100%;margin-top:20px;padding:14px;border:0;border-radius:9px;background:#1768a8;color:white;font:inherit;font-weight:750}.error{color:#a12727;font-size:.9rem}
    </style>
</head>
<body>
<main class="shell">
    <a class="brand" href="/">SchoolPilot</a>
    <section class="card">
        <h1>Activate your account</h1>
        <p class="intro">Hello {{ $adminName }}. Your {{ $school }} school administrator account is ready. Choose a password of at least 12 characters.</p>
        @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <label for="password">New password</label>
            <input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required autofocus>
            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
            <button type="submit">Activate account</button>
        </form>
        <p class="intro">This secure link expires after 48 hours and can only be used once.</p>
    </section>
</main>
</body>
</html>
