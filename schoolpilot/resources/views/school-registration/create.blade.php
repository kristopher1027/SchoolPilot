<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Register your school with SchoolPilot and get started with a connected school management workspace.">
    <title>Register Your School | SchoolPilot</title>
    <style>
        :root { color-scheme:light; --navy:#10243d; --blue:#1768a8; --teal:#12a89d; --ink:#172b43; --muted:#64748b; --line:#e5edf4; }
        * { box-sizing:border-box; }
        body { margin:0; background:#f4f8fb; color:var(--ink); font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif; }
        a { color:inherit; text-decoration:none; }
        .wrap { width:min(760px,calc(100% - 32px)); margin:auto; }
        header { background:#fff; border-bottom:1px solid var(--line); }
        .nav { min-height:72px; display:flex; align-items:center; justify-content:space-between; gap:16px; }
        .brand { display:flex; align-items:center; gap:10px; color:var(--navy); font-weight:850; font-size:1.15rem; }
        .mark { display:grid; place-items:center; width:36px; height:36px; border-radius:11px; color:white; background:linear-gradient(135deg,var(--blue),var(--teal)); }
        .muted { color:var(--muted); font-size:.92rem; }
        main { padding:48px 0 64px; }
        .intro { margin-bottom:25px; }
        .eyebrow { color:#087f78; font-size:.76rem; font-weight:800; letter-spacing:.09em; text-transform:uppercase; }
        h1 { margin:10px 0; color:var(--navy); font-size:clamp(2rem,5vw,2.8rem); letter-spacing:-.05em; }
        .intro p { max-width:620px; color:var(--muted); line-height:1.7; }
        .panel { padding:clamp(20px,4vw,34px); border:1px solid var(--line); border-radius:18px; background:white; box-shadow:0 18px 50px #183b5a0d; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
        label { display:block; margin-bottom:7px; color:var(--navy); font-size:.88rem; font-weight:700; }
        input,select,textarea { width:100%; border:1px solid #cbd8e3; border-radius:9px; padding:12px 13px; color:var(--ink); background:#fff; font:inherit; }
        textarea { min-height:94px; resize:vertical; }
        input:focus,select:focus,textarea:focus { outline:3px solid #1768a822; border-color:var(--blue); }
        .field { min-width:0; }
        .full { grid-column:1/-1; }
        .error { margin-top:6px; color:#b42318; font-size:.82rem; }
        .notice { margin-bottom:20px; padding:13px 15px; border-radius:10px; background:#e6f7f1; color:#086b58; line-height:1.5; }
        .alert { margin-bottom:20px; padding:13px 15px; border-radius:10px; background:#fff0ee; color:#a12a20; }
        .submit { width:100%; margin-top:22px; border:0; border-radius:10px; padding:14px 18px; color:white; background:var(--blue); font:inherit; font-weight:800; cursor:pointer; }
        .submit:hover { background:#12588f; }
        .footnote { margin-top:15px; color:var(--muted); font-size:.82rem; line-height:1.6; }
        .honeypot { position:absolute; left:-10000px; width:1px; height:1px; overflow:hidden; }
        @media(max-width:600px) { .grid { grid-template-columns:1fr; } .full { grid-column:auto; } main { padding-top:34px; } }
    </style>
</head>
<body>
<header>
    <div class="wrap nav">
        <a class="brand" href="/"><span class="mark">S</span>SchoolPilot</a>
        <a class="muted" href="/login">Already registered? School login</a>
    </div>
</header>
<main class="wrap">
    <div class="intro">
        <span class="eyebrow">Get started with SchoolPilot</span>
        <h1>Register your school</h1>
        <p>Tell us about your school and the person responsible for setting up its SchoolPilot workspace. Our team will contact you about the next step.</p>
    </div>

    @if (session('status'))
        <div class="notice" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert" role="alert">Please review the highlighted fields and submit the form again.</div>
    @endif

    <form class="panel" method="POST" action="{{ route('school-registration.store') }}">
        @csrf
        <div class="honeypot" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="grid">
            <div class="field">
                <label for="school_name">School name *</label>
                <input id="school_name" name="school_name" value="{{ old('school_name') }}" required maxlength="150" autocomplete="organization" placeholder="e.g. Bright Future Academy">
                @error('school_name')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="school_slug">Preferred school URL *</label>
                <input id="school_slug" name="school_slug" value="{{ old('school_slug') }}" required maxlength="80" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" placeholder="bright-future-academy">
                <div class="muted">Use lowercase letters, numbers and hyphens.</div>
                @error('school_slug')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field full">
                <label for="school_type">School type *</label>
                <select id="school_type" name="school_type" required>
                    <option value="">Select school type</option>
                    <option value="nursery_primary" @selected(old('school_type') === 'nursery_primary')>Nursery and Primary</option>
                    <option value="secondary" @selected(old('school_type') === 'secondary')>Secondary</option>
                    <option value="combined" @selected(old('school_type') === 'combined')>Nursery, Primary and Secondary</option>
                    <option value="other" @selected(old('school_type') === 'other')>Other</option>
                </select>
                @error('school_type')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="contact_name">Administrator / contact name *</label>
                <input id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required maxlength="150" autocomplete="name" placeholder="Full name">
                @error('contact_name')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="contact_email">Email address *</label>
                <input id="contact_email" type="email" name="contact_email" value="{{ old('contact_email') }}" required maxlength="180" autocomplete="email" placeholder="you@school.com">
                @error('contact_email')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="contact_phone">Phone number *</label>
                <input id="contact_phone" type="tel" name="contact_phone" value="{{ old('contact_phone') }}" required maxlength="40" autocomplete="tel" placeholder="+234...">
                @error('contact_phone')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="school_address">School address</label>
                <input id="school_address" name="school_address" value="{{ old('school_address') }}" maxlength="500" autocomplete="street-address" placeholder="Town, state">
                @error('school_address')<div class="error">{{ $message }}</div>@enderror
            </div>
        </div>

        <button class="submit" type="submit">Submit school registration</button>
        <p class="footnote">Submitting this form sends a registration request; it does not create a school account or charge a fee. Your school workspace and administrator login are created only after the registration process is completed.</p>
    </form>
</main>
</body>
</html>
