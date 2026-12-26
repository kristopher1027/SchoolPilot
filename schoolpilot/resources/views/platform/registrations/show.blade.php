<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $registration->school_name }} | School Registration | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(900px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer;text-decoration:none}.logout{background:#ffffff20;color:white}.content{padding:34px 0}.back{color:#1768a8;text-decoration:none;font-weight:750}.panel{margin-top:20px;background:white;border:1px solid #e1e8ef;border-radius:14px;padding:22px}.eyebrow{color:#64748b;font-size:.78rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em}h1{margin:8px 0;font-size:1.8rem}.muted{color:#64748b;font-size:.88rem}.status{display:inline-block;padding:5px 10px;border-radius:20px;background:#e8eef4;font-size:.8rem;font-weight:800}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-top:22px}.field{padding-bottom:13px;border-bottom:1px solid #edf1f5;min-width:0}.field strong{display:block;margin-top:5px;overflow-wrap:anywhere}.notes{white-space:pre-wrap;overflow-wrap:anywhere;background:#f7f9fb;padding:13px;border-radius:9px;margin-top:8px}@media(max-width:600px){.grid{grid-template-columns:1fr}.content{padding-top:22px}h1{font-size:1.5rem}.panel{padding:17px}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <a class="back" href="{{ route('platform.registrations.index') }}">← Back to registrations</a>
    <section class="panel">
        <div class="eyebrow">School registration #{{ $registration->id }}</div>
        <h1>{{ $registration->school_name }}</h1>
        <span class="status">{{ ucfirst($registration->status) }}</span>
        <div class="grid">
            <div class="field"><span class="muted">School slug</span><strong>{{ $registration->school_slug }}</strong></div>
            <div class="field"><span class="muted">School type</span><strong>{{ str($registration->school_type)->replace('_',' ')->title() }}</strong></div>
            <div class="field"><span class="muted">Contact person</span><strong>{{ $registration->contact_name }}</strong></div>
            <div class="field"><span class="muted">Contact email</span><strong>{{ $registration->contact_email }}</strong></div>
            <div class="field"><span class="muted">Contact phone</span><strong>{{ $registration->contact_phone }}</strong></div>
            <div class="field"><span class="muted">School address</span><strong>{{ $registration->school_address ?: 'Not provided' }}</strong></div>
            <div class="field"><span class="muted">Submitted</span><strong>{{ $registration->created_at?->format('d M Y, H:i') ?? '—' }}</strong></div>
            <div class="field"><span class="muted">Reviewed</span><strong>{{ $registration->reviewed_at?->format('d M Y, H:i') ?? 'Not yet reviewed' }}</strong></div>
            <div class="field"><span class="muted">Tenant ID</span><strong>{{ $registration->tenant_id ?: 'Not provisioned' }}</strong></div>
            <div class="field"><span class="muted">Provisioned</span><strong>{{ $registration->provisioned_at?->format('d M Y, H:i') ?? 'Not yet provisioned' }}</strong></div>
        </div>
        <div style="margin-top:20px">
            <div class="eyebrow">Review notes</div>
            <div class="notes">{{ $registration->review_notes ?: 'No review notes recorded.' }}</div>
        </div>
    </section>
</main>
</body>
</html>
