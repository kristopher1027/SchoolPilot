<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Platform Admin Login | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f7fb;color:#142b43;font-family:Inter,system-ui,sans-serif}.panel{width:min(430px,calc(100% - 32px));padding:32px;border:1px solid #e1e9f0;border-radius:18px;background:#fff;box-shadow:0 18px 55px #10243d12}.brand{font-weight:850;font-size:1.2rem;color:#10243d}.mark{display:inline-grid;place-items:center;width:34px;height:34px;margin-right:8px;border-radius:10px;background:#1768a8;color:white}h1{margin:28px 0 8px;font-size:1.8rem}p{color:#64748b;line-height:1.6}label{display:block;margin:18px 0 7px;font-weight:700;font-size:.9rem}input{width:100%;padding:12px;border:1px solid #cbd8e3;border-radius:9px;font:inherit}button{width:100%;margin-top:22px;padding:13px;border:0;border-radius:9px;background:#1768a8;color:white;font:inherit;font-weight:800;cursor:pointer}.error{color:#b42318;font-size:.85rem;margin-top:6px}
    </style>
</head>
<body>
<form class="panel" method="POST" action="{{ route('platform.login.store') }}">
    @csrf
    <div class="brand"><span class="mark">S</span>SchoolPilot</div>
    <h1>Platform administration</h1>
    <p>Sign in with your platform administrator account to manage school registration requests.</p>
    <label for="email">Email address</label>
    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
    @error('email')<div class="error">{{ $message }}</div>@enderror
    <label for="password">Password</label>
    <input id="password" type="password" name="password" required autocomplete="current-password">
    @error('password')<div class="error">{{ $message }}</div>@enderror
    <label><input type="checkbox" name="remember" value="1" style="width:auto"> Remember me</label>
    <button type="submit">Sign in securely</button>
</form>
</body>
</html>
