<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>School Tenants | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(1180px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer;text-decoration:none}.logout{background:#ffffff20;color:white}.content{padding:36px 0}.heading{display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap}h1{margin:0 0 8px;font-size:2rem}p{color:#65758a}.links{display:flex;gap:8px;flex-wrap:wrap;margin:20px 0}.links a{padding:9px 13px;border-radius:8px;background:#e8eef4;text-decoration:none;color:#29445e;font-weight:700}.notice{padding:13px 15px;border-radius:9px;background:#e3f5ed;color:#087253;margin:16px 0}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:24px 0}.stat{background:white;border:1px solid #e1e8ef;border-radius:13px;padding:18px}.stat strong{display:block;font-size:1.8rem;line-height:1.2;margin-top:7px}.stat span{color:#64748b;font-size:.84rem;font-weight:700}.stat.active-stat strong{color:#087253}.stat.suspended-stat strong{color:#a83232}.table-wrap{overflow-x:auto;background:white;border:1px solid #e1e8ef;border-radius:14px}table{width:100%;border-collapse:collapse;min-width:700px}th,td{padding:14px 13px;text-align:left;border-bottom:1px solid #edf1f5;vertical-align:middle}th{font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f9fbfc}td{font-size:.9rem}.muted{color:#64748b;font-size:.82rem}.status{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:.78rem;font-weight:800}.active{background:#e3f5ed;color:#087253}.suspended{background:#fdeaea;color:#a83232}.actions form{display:inline-block;margin:3px}.suspend{background:#a83232;color:white}.reactivate{background:#087f62;color:white}.readonly{color:#64748b;font-size:.82rem}.empty{padding:35px;text-align:center;color:#64748b}.filters{display:flex;gap:10px;flex-wrap:wrap;align-items:end;padding:16px;background:#fff;border:1px solid #e1e8ef;border-radius:12px;margin:26px 0 12px}.filters label{display:grid;gap:6px;color:#52657b;font-size:.82rem;font-weight:750;flex:1;min-width:170px}.filters input,.filters select{width:100%;min-height:42px;padding:9px 11px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#172b43;font:inherit}.filters button{background:#1768a8;color:white;min-height:42px}.filters a{padding:11px 12px;color:#1768a8;font-weight:700;text-decoration:none}.pagination{padding:16px}.pagination nav{display:flex;justify-content:space-between}.pagination a{color:#1768a8}@media(max-width:760px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.content{padding-top:24px}h1{font-size:1.6rem}.stat{padding:14px}.stat strong{font-size:1.5rem}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <div class="heading"><div><h1>School tenants</h1><p>View provisioned schools and manage their platform access.</p></div><div class="muted">Signed in as {{ auth('platform')->user()->name }}</div></div>
    <nav class="links"><a href="{{ route('platform.registrations.index') }}">Registration requests</a><a href="{{ route('platform.subscriptions.index') }}">Manage subscriptions</a><a href="{{ route('platform.subscription-plans.index') }}">Subscription plans</a><a href="{{ route('platform.storage.index') }}">Storage monitoring</a></nav>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    <section class="stats" aria-label="School tenant summary">
        <article class="stat"><span>Total schools</span><strong>{{ $tenantStats['total'] }}</strong></article>
        <article class="stat active-stat"><span>Active schools</span><strong>{{ $tenantStats['active'] }}</strong></article>
        <article class="stat suspended-stat"><span>Suspended schools</span><strong>{{ $tenantStats['suspended'] }}</strong></article>
        <article class="stat"><span>Other / needs review</span><strong>{{ $tenantStats['other'] }}</strong></article>
    </section>
    <section style="margin-top:28px">
        <h2>Recent tenant activity</h2>
        <p>Search and review recent school suspension and reactivation events.</p>
        <form class="filters" method="GET" action="{{ route('platform.tenants.index') }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="status" value="{{ $statusFilter }}">
            <label for="activity-search">School ID or administrator
                <input id="activity-search" type="search" name="activity_q" value="{{ $activitySearch }}" maxlength="100" placeholder="Search school ID or admin name">
            </label>
            <label for="activity-action">Activity
                <select id="activity-action" name="activity_action">
                    <option value="all" @selected($activityAction === 'all')>All lifecycle actions</option>
                    <option value="suspend" @selected($activityAction === 'suspend')>Suspensions</option>
                    <option value="activate" @selected($activityAction === 'activate')>Reactivations</option>
                </select>
            </label>
            <button type="submit">Filter activity</button>
            <a href="{{ route('platform.tenants.activity.export', request()->only('activity_q', 'activity_action')) }}">Export CSV</a>
            <a href="{{ route('platform.tenants.index', ['q' => $search, 'status' => $statusFilter]) }}">Clear</a>
        </form>
        <div class="table-wrap">
            @if($auditLogs->isNotEmpty())
                <table>
                    <thead><tr><th>When</th><th>School ID</th><th>Action</th><th>Performed by</th><th>Result</th><th>Notes</th></tr></thead>
                    <tbody>
                    @foreach($auditLogs as $log)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d M Y, H:i') }}</td>
                            <td>{{ $log->school_id }}</td>
                            <td>{{ ucfirst($log->action) }}</td>
                            <td>{{ $log->performed_by_name ?? 'Unknown administrator' }}</td>
                            <td>{{ ucfirst($log->status) }}</td>
                            <td>{{ $log->notes ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="pagination">{{ $auditLogs->links() }}</div>
            @else
                <div class="empty">No tenant activity matches these filters.</div>
            @endif
        </div>
    </section>
    <form class="filters" method="GET" action="{{ route('platform.tenants.index') }}">
        <label for="tenant-search">Search schools
            <input id="tenant-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="School name, slug or tenant ID">
        </label>
        <label for="tenant-status">Status
            <select id="tenant-status" name="status">
                <option value="all" @selected($statusFilter === 'all')>All statuses</option>
                <option value="active" @selected($statusFilter === 'active')>Active</option>
                <option value="suspended" @selected($statusFilter === 'suspended')>Suspended</option>
                <option value="unknown" @selected($statusFilter === 'unknown')>Unknown / needs review</option>
            </select>
        </label>
        <button type="submit">Apply filters</button>
        <a href="{{ route('platform.tenants.index') }}">Clear</a>
    </form>
    <p class="muted">Showing {{ $tenants->total() }} matching school(s).</p>
    <div class="table-wrap">
        @if($tenants->count())
        <table>
            <thead><tr><th>School</th><th>Portal</th><th>Status</th><th>Lifecycle</th><th>Action</th></tr></thead>
            <tbody>
            @foreach($tenants as $tenant)
                <tr>
                    <td><strong><a href="{{ route('platform.tenants.show', $tenant->id) }}" style="color:#1768a8;text-decoration:none">{{ $tenant->name }}</a></strong><div class="muted">Tenant ID: {{ $tenant->id }}</div><div class="muted">View school details</div></td>
                    <td>/school/{{ $tenant->slug }}</td>
                    <td><span class="status {{ $tenant->status }}">{{ ucfirst($tenant->status) }}</span></td>
                    <td class="muted">{{ $tenant->suspended_at ? \Illuminate\Support\Carbon::parse($tenant->suspended_at)->format('d M Y, H:i') : '—' }}</td>
                    <td>
                        @if(auth('platform')->user()->role === 'developer' && $tenant->status === 'active')
                            <form class="actions" method="POST" action="{{ route('platform.tenants.suspend', $tenant->id) }}" onsubmit="return confirm('Suspend this school? Its users will lose portal access until it is reactivated.');">@csrf<button class="suspend" type="submit">Suspend school</button></form>
                        @elseif(auth('platform')->user()->role === 'developer' && $tenant->status === 'suspended')
                            <form class="actions" method="POST" action="{{ route('platform.tenants.reactivate', $tenant->id) }}">@csrf<button class="reactivate" type="submit">Reactivate school</button></form>
                        @else
                            <span class="readonly">Read-only access</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="pagination">{{ $tenants->links() }}</div>
        @else
            <div class="empty">No schools match these search filters.</div>
        @endif
    </div>
</main>
</body>
</html>
