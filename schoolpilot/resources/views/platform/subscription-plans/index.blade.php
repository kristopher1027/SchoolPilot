<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subscription plans | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(1180px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer}.logout{background:#ffffff20;color:white}.content{padding:36px 0}.links{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0}.links a{padding:9px 13px;border-radius:8px;background:#e8eef4;text-decoration:none;color:#29445e;font-weight:700}h1{margin:0 0 8px;font-size:2rem}h2{font-size:1.2rem;margin:0 0 12px}.muted,p{color:#65758a}.panel,.table-wrap{background:white;border:1px solid #e1e8ef;border-radius:14px;padding:20px;margin:22px 0}.form-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;align-items:end}label{display:grid;gap:6px;font-size:.82rem;font-weight:750;color:#43566b}input,select{width:100%;min-width:0;padding:10px;border:1px solid #ccd7e2;border-radius:8px;font:inherit;background:white}.primary{background:#1768a8;color:white}.secondary{background:#e8eef4;color:#29445e}.notice{padding:13px 15px;border-radius:9px;background:#e3f5ed;color:#087253;margin:16px 0}.table-wrap{overflow-x:auto;padding:0}table{width:100%;border-collapse:collapse;min-width:980px}th,td{padding:13px;text-align:left;border-bottom:1px solid #edf1f5;vertical-align:top}th{font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f9fbfc}td{font-size:.9rem}.status{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:.78rem;font-weight:800}.active{background:#e3f5ed;color:#087253}.inactive{background:#fdeaea;color:#a83232}.actions{display:grid;gap:8px;min-width:220px}.actions form{margin:0}.actions input{margin-bottom:6px}.inline-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.empty{padding:30px;text-align:center;color:#64748b}.check{display:flex;align-items:center;gap:8px}.check input{width:auto}@media(max-width:900px){.form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.form-grid{grid-template-columns:1fr}.content{padding-top:24px}h1{font-size:1.6rem}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <h1>Subscription plans</h1>
    <p>Manage annual NGN prices, student capacity, database allowances and uploaded-file allowances. These settings define the catalogue; enforcement is introduced separately.</p>
    <nav class="links"><a href="{{ route('platform.subscriptions.index') }}">School subscriptions</a><a href="{{ route('platform.tenants.index') }}">School tenants</a><a href="{{ route('platform.storage.index') }}">Storage monitoring</a></nav>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif

    @if(auth('platform')->user()->role === 'developer')
    <section class="panel">
        <h2>Create a plan</h2>
        <form method="POST" action="{{ route('platform.subscription-plans.store') }}">
            @csrf
            <div class="form-grid">
                <label>Plan code<input name="code" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="starter-plus" required></label>
                <label>Display name<input name="name" maxlength="80" required></label>
                <label>Annual price (₦)<input type="number" name="amount" min="0" step="0.01"></label>
                <label>Student limit<input type="number" name="student_limit" min="1" placeholder="Leave blank for custom"></label>
                <label>Database quota (MB)<input type="number" name="database_quota_mb" min="1" placeholder="e.g. 250"></label>
                <label>File storage quota (MB)<input type="number" name="file_storage_quota_mb" min="1" placeholder="e.g. 1024"></label>
                <label>Sort order<input type="number" name="sort_order" min="0" value="10" required></label>
                <label class="check"><input type="checkbox" name="is_custom_pricing" value="1"> Custom pricing</label>
                <label class="check"><input type="checkbox" name="is_active" value="1" checked> Active plan</label>
            </div>
            <p><button class="primary" type="submit">Create plan</button></p>
        </form>
    </section>
    @else
        <div class="panel">You have read-only access to subscription plans.</div>
    @endif

    <section>
        <h2>Plan catalogue</h2>
        <div class="table-wrap">
            @if($plans->isNotEmpty())
            <table>
                <thead><tr><th>Plan</th><th>Annual price</th><th>Students</th><th>Database</th><th>File storage</th><th>Status</th><th>Manage</th></tr></thead>
                <tbody>
                @foreach($plans as $plan)
                    <tr>
                        <td><strong>{{ $plan->name }}</strong><div class="muted">{{ $plan->code }} · {{ ucfirst($plan->billing_cycle) }}</div></td>
                        <td>{{ $plan->is_custom_pricing ? 'Custom quote' : '₦' . number_format((float) $plan->amount, 2) }}</td>
                        <td>{{ $plan->student_limit ? number_format($plan->student_limit) : 'Custom' }}</td>
                        <td>{{ $plan->database_quota_mb ? number_format($plan->database_quota_mb) . ' MB' : 'Custom' }}</td>
                        <td>{{ $plan->file_storage_quota_mb ? number_format($plan->file_storage_quota_mb) . ' MB' : 'Custom' }}</td>
                        <td><span class="status {{ $plan->is_active ? 'active' : 'inactive' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            @if(auth('platform')->user()->role === 'developer')
                            <div class="actions">
                                <form method="POST" action="{{ route('platform.subscription-plans.update', $plan->id) }}">
                                    @csrf
                                    <div class="inline-grid">
                                        <label>Name<input name="name" value="{{ $plan->name }}" maxlength="80" required></label>
                                        <label>Annual price<input type="number" name="amount" min="0" step="0.01" value="{{ $plan->amount }}"></label>
                                        <label>Students<input type="number" name="student_limit" min="1" value="{{ $plan->student_limit }}"></label>
                                        <label>Database MB<input type="number" name="database_quota_mb" min="1" value="{{ $plan->database_quota_mb }}"></label>
                                        <label>Files MB<input type="number" name="file_storage_quota_mb" min="1" value="{{ $plan->file_storage_quota_mb }}"></label>
                                        <label>Sort<input type="number" name="sort_order" min="0" value="{{ $plan->sort_order }}" required></label>
                                    </div>
                                    <input type="hidden" name="code" value="{{ $plan->code }}">
                                    <input type="hidden" name="billing_cycle" value="annual">
                                    @if($plan->is_custom_pricing)<input type="hidden" name="is_custom_pricing" value="1">@endif
                                    @if($plan->is_active)<input type="hidden" name="is_active" value="1">@endif
                                    <button class="primary" type="submit">Save changes</button>
                                </form>
                                <form method="POST" action="{{ route('platform.subscription-plans.toggle', $plan->id) }}">
                                    @csrf<button class="secondary" type="submit">{{ $plan->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            </div>
                            @else
                                <span class="muted">Read only</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @else
                <div class="empty">No subscription plans are configured.</div>
            @endif
        </div>
    </section>
</main>
</body>
</html>
