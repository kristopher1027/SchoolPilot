<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Secure Platform Setup | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f7fb;color:#142b43;font-family:Inter,system-ui,sans-serif}.panel{width:min(460px,calc(100% - 32px));padding:30px;border:1px solid #e1e9f0;border-radius:18px;background:#fff;box-shadow:0 18px 55px #10243d12}.brand{font-weight:850;font-size:1.2rem;color:#10243d}.mark{display:inline-grid;place-items:center;width:34px;height:34px;margin-right:8px;border-radius:10px;background:#1768a8;color:white}h1{margin:26px 0 8px;font-size:1.7rem}p{color:#64748b;line-height:1.6}label{display:block;margin:16px 0 7px;font-weight:700;font-size:.9rem}input{width:100%;padding:12px;border:1px solid #cbd8e3;border-radius:9px;font:inherit}button{width:100%;margin-top:22px;padding:13px;border:0;border-radius:9px;background:#1768a8;color:white;font:inherit;font-weight:800;cursor:pointer}.error{color:#b42318;font-size:.85rem;margin-top:6px}.notice{padding:12px;border-radius:9px;background:#fff7e6;color:#805400;font-size:.9rem;line-height:1.5}.errors{color:#b42318;margin:12px 0;font-size:.9rem}
    </style>
</head>
<body>
<form class="panel" method="POST" action="{{ route('platform.bootstrap.store') }}">
    @csrf
    <div class="brand"><span class="mark">S</span>SchoolPilot</div>
    <h1>Create Platform Admin</h1>
    <p>This one-time setup creates the first administrator for the SchoolPilot platform. It will close automatically after the account is created.</p>
    <div class="notice">Enter the setup key you saved in the Render environment settings. Do not share it with anyone.</div>

    @if ($errors->any())
        <div class="errors">Please check the fields below and try again.</div>
    @endif

    <label for="bootstrap_token">One-time setup key</label>
    <input id="bootstrap_token" type="password" name="bootstrap_token" required autocomplete="off">
    @error('bootstrap_token')<div class="error">{{ $message }}</div>@enderror

    <label for="name">Full name</label>
    <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="150" required autocomplete="name">
    @error('name')<div class="error">{{ $message }}</div>@enderror

    <label for="email">Administrator email</label>
    <input id="email" type="email" name="email" value="{{ old('email', 'xtopher1027@gmail.com') }}" maxlength="255" required autocomplete="username">
    @error('email')<div class="error">{{ $message }}</div>@enderror

    <label for="password">Password (at least 14 characters)</label>
    <input id="password" type="password" name="password" minlength="14" required autocomplete="new-password">
    @error('password')<div class="error">{{ $message }}</div>@enderror

    <label for="password_confirmation">Confirm password</label>
    <input id="password_confirmation" type="password" name="password_confirmation" minlength="14" required autocomplete="new-password">

    <button type="submit">Create Platform Admin</button>
</form>
</body>
</html>
