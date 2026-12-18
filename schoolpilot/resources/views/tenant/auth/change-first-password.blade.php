<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Change your password | SchoolPilot</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font-family: Inter, ui-sans-serif, system-ui, sans-serif; color: #172b43; background: linear-gradient(135deg, #f7fafc, #edf4fa); }
        main { width: min(100%, 460px); padding: 32px; border: 1px solid #e3ebf2; border-radius: 18px; background: white; box-shadow: 0 24px 65px #183b5a18; }
        h1 { margin: 0; font-size: 1.65rem; }
        p { color: #64748b; line-height: 1.6; }
        label { display: block; margin: 18px 0 7px; font-size: .9rem; font-weight: 700; }
        input { width: 100%; padding: 12px; border: 1px solid #d6e0e9; border-radius: 9px; font: inherit; }
        button { width: 100%; margin-top: 24px; padding: 13px; border: 0; border-radius: 9px; color: white; background: #1768a8; font: inherit; font-weight: 700; cursor: pointer; }
        .error { color: #a12727; font-size: .9rem; }
    </style>
</head>
<body>
<main>
    <h1>Secure your school account</h1>
    <p>Before continuing to your school workspace, create a new password. Use at least 12 characters and do not reuse your temporary password.</p>
    @if($errors->any())
        <div class="error" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="/school/{{ request()->route('school') }}/password/change">
        @csrf
        @method('PUT')
        <label for="password">New password</label>
        <input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required>
        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
        <button type="submit">Save new password</button>
    </form>
</main>
</body>
</html>
