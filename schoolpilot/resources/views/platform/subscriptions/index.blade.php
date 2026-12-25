<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscriptions | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(1180px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer}.logout{background:#ffffff20;color:white}.content{padding:36px 0}.links{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}.links a{padding:9px 13px;border-radius:8px;background:#e8eef4;text-decoration:none;color:#29445e;font-weight:700}h1{margin:0 0 8px;font-size:2rem}h2{font-size:1.2rem;margin:0 0 12px}p,.muted{color:#65758a}.panel,.table-wrap{background:white;border:1px solid #e1e8ef;border-radius:14px;padding:20px;margin:22px 0}.form-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;align-items:end}label{display:grid;gap:6px;font-size:.82rem;font-weight:750;color:#43566b}input,select{width:100%;min-width:0;padding:10px;border:1px solid #ccd7e2;border-radius:8px;font:inherit;background:white}.primary{background:#1768a8;color:white}.cancel{background:#a83232;color:white}.notice{padding:13px 15px;border-radius:9px;background:#e3f5ed;color:#087253;margin:16px 0}.table-wrap{overflow-x:auto;padding:0}table{width:100%;border-collapse:collapse;min-width:760px}th,td{padding:13px;text-align:left;border-bottom:1px solid #edf1f5;vertical-align:middle}th{font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f9fbfc}td{font-size:.9rem}.status{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:.78rem;font-weight:800}.active{background:#e3f5ed;color:#087253}.expired{background:#fff3d9;color:#8a5b00}.cancelled{background:#fdeaea;color:#a83232}.actions form{margin:0}.empty{padding:30px;text-align:center;color:#64748b}.pagination{padding:14px}.pagination a{color:#1768a8}@media(max-width:900px){.form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.form-grid{grid-template-columns:1fr}.content{padding-top:24px}h1{font-size:1.6rem}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <h1>School subscriptions</h1>
    <p>Assign and monitor manually managed school subscriptions. Payment collection is not included in this workflow.</p>
    <nav class="links"><a href="{{ route('platform.tenants.index') }}">School tenants</a><a href="{{ route('platform.registrations.index') }}">Registration requests</a><a href="{{ route('platform.subscription-plans.index') }}">Subscription plans</a><a href="{{ route('platform.storage.index') }}">Storage monitoring</a></nav>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif

    <section class="panel">
        <h2>Find subscriptions</h2>
        <form method="GET" action="{{ route('platform.subscriptions.index') }}" class="form-grid" style="grid-template-columns:2fr 1fr auto">
            <label>Search school, tenant ID, or plan
                <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="e.g. Greenfield or Standard">
            </label>
            <label>Status
                <select name="status">
                    @foreach(['all'=>'All statuses','active'=>'Active','expired'=>'Expired','cancelled'=>'Cancelled'] as $value=>$label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div style="display:flex;gap:8px;align-items:end">
                <button class="primary" type="submit">Apply filters</button>
                <a class="btn" href="{{ route('platform.subscriptions.index') }}" style="background:#e8eef4;color:#29445e">Reset</a>
            </div>
        </form>
    </section>

    @if(auth('platform')->user()->role === 'developer')
    <section class="panel">
        <h2>Assign a subscription</h2>
        @if($tenants->isNotEmpty())
        <form method="POST" action="{{ route('platform.subscriptions.store') }}">
            @csrf
            <div class="form-grid">
                <label>School<select name="school_id" required><option value="">Select school</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected(old('school_id') === $tenant->id)>{{ $tenant->name }}</option>@endforeach</select></label>
                <label>Plan name<input name="plan" maxlength="80" value="{{ old('plan') }}" placeholder="e.g. Standard" required></label>
                <label>Amount<input type="number" name="amount" min="0" max="9999999999.99" step="0.01" value="{{ old('amount') }}" required></label>
                <label>Starts on<input type="date" name="starts_at" value="{{ old('starts_at', now()->toDateString()) }}" required></label>
                <label>Ends on<input type="date" name="ends_at" value="{{ old('ends_at') }}" required></label>
            </div>
            @error('school_id')<p>{{ $message }}</p>@enderror
            @error('plan')<p>{{ $message }}</p>@enderror
            @error('amount')<p>{{ $message }}</p>@enderror
            @error('starts_at')<p>{{ $message }}</p>@enderror
            @error('ends_at')<p>{{ $message }}</p>@enderror
            <p><button class="primary" type="submit">Assign subscription</button></p>
        </form>
        @else
            <div class="empty">Provision a school tenant before assigning a subscription.</div>
        @endif
    </section>
    @else
        <div class="panel">You have read-only access to subscription records.</div>
    @endif

    <section>
        <h2>Subscription history</h2>
        <p class="muted">Showing {{ $subscriptions->firstItem() ?? 0 }}–{{ $subscriptions->lastItem() ?? 0 }} of {{ $subscriptions->total() }} matching subscriptions.</p>
        <div class="table-wrap">
            @if($subscriptions->isNotEmpty())
            <table>
                <thead><tr><th>School</th><th>Plan</th><th>Amount</th><th>Period</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                @foreach($subscriptions as $subscription)
                    <tr>
                        <td>{{ $subscription->school_name }}<div class="muted">{{ $subscription->school_id }}</div></td>
                        <td>{{ $subscription->plan }}</td>
                        <td>{{ number_format((float) $subscription->amount, 2) }}</td>
                        <td>{{ $subscription->starts_at }} – {{ $subscription->ends_at }}</td>
                        <td><span class="status {{ $subscription->status }}">{{ ucfirst($subscription->status) }}</span></td>
                        <td>@if(auth('platform')->user()->role === 'developer' && $subscription->status === 'active')<form class="actions" method="POST" action="{{ route('platform.subscriptions.cancel', $subscription->id) }}">@csrf<button class="cancel" type="submit">Cancel</button></form>@else<span class="muted">—</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="pagination">{{ $subscriptions->links() }}</div>
            @else
                <div class="empty">No subscriptions have been assigned yet.</div>
            @endif
        </div>
    </section>
</main>
</body>
</html>
