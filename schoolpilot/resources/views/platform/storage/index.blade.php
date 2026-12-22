<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Storage Monitoring | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(1240px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer}.logout{background:#ffffff20;color:white}.content{padding:34px 0}h1{margin:0 0 8px;font-size:2rem}h2{font-size:1.15rem;margin:0 0 14px}p{color:#65758a}.links{display:flex;gap:8px;flex-wrap:wrap;margin:20px 0}.links a{padding:9px 13px;border-radius:8px;background:#e8eef4;text-decoration:none;color:#29445e;font-weight:700}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:22px 0}.card,.table-wrap{background:white;border:1px solid #e1e8ef;border-radius:14px}.card{padding:18px}.label{font-size:.8rem;font-weight:750;color:#64748b}.value{font-size:1.65rem;font-weight:850;margin-top:8px}.muted{font-size:.8rem;color:#64748b}.table-wrap{overflow-x:auto}.filters{display:flex;gap:10px;flex-wrap:wrap;margin:14px 0 16px}.filters input,.filters select{min-height:42px;padding:9px 12px;border:1px solid #d5dee8;border-radius:8px;font:inherit;background:white}.filters button{background:#1768a8;color:white}.filters a{padding:10px 12px;color:#29445e;font-weight:700}.pagination-links{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px;background:white;border-top:1px solid #edf1f5}.pagination-links a{color:#1768a8;font-weight:700;text-decoration:none}.pagination-links span{color:#64748b;font-size:.85rem}table{width:100%;border-collapse:collapse;min-width:920px}th,td{padding:13px;text-align:left;border-bottom:1px solid #edf1f5;vertical-align:middle}th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f9fbfc}td{font-size:.88rem}.status{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:.75rem;font-weight:800}.active{background:#e3f5ed;color:#087253}.suspended{background:#fdeaea;color:#a83232}.bar{height:7px;width:130px;max-width:100%;overflow:hidden;background:#edf1f5;border-radius:20px;margin-top:6px}.fill{height:100%;background:#1768a8}.warning{color:#a83232;font-weight:800}.pagination{padding:14px}.empty{padding:30px;text-align:center;color:#64748b}.footnote{font-size:.8rem;margin-top:16px}@media(max-width:900px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.cards{grid-template-columns:1fr}h1{font-size:1.6rem}.content{padding-top:24px}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <h1>Storage monitoring</h1>
    <p>Read-only platform overview of tenant database footprints and school-specific logo file usage.</p>
    <nav class="links">
        <a href="{{ route('platform.tenants.index') }}">School tenants</a>
        <a href="{{ route('platform.subscriptions.index') }}">Manage subscriptions</a>
        <a href="{{ route('platform.subscription-plans.index') }}">Subscription plans</a>
        <a href="{{ route('platform.registrations.index') }}">Registration requests</a>
    </nav>
    <section class="cards">
        <div class="card"><div class="label">Registered schools</div><div class="value">{{ number_format($totals['schools']) }}</div><div class="muted">{{ number_format($totals['active_schools']) }} active · {{ number_format($totals['suspended_schools']) }} suspended · {{ number_format($totals['unknown_schools']) }} unknown / needs review</div></div>
        <div class="card"><div class="label">Database footprint</div><div class="value">{{ number_format($totals['database_bytes'] / 1073741824, 3) }} GB</div><div class="muted">Plan allowances: {{ number_format($totals['database_quota_bytes'] / 1073741824, 3) }} GB</div></div>
        <div class="card"><div class="label">School file footprint</div><div class="value">{{ number_format($totals['file_bytes'] / 1073741824, 3) }} GB</div><div class="muted">Plan allowances: {{ number_format($totals['file_quota_bytes'] / 1073741824, 3) }} GB</div></div>
        <div class="card"><div class="label">Active subscriptions</div><div class="value">{{ number_format($totals['active_subscriptions']) }}</div><div class="muted">Effective on today's date</div><div class="muted">{{ number_format($totals['schools_with_custom_or_unconfigured_quotas']) }} schools have custom or unconfigured quotas</div></div>
    </section>
    <section>
        <h2>Per-school storage usage</h2>
        <form class="filters" method="GET" action="{{ route('platform.storage.index') }}">
            <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search school, slug or ID" aria-label="Search schools">
            <select name="status" aria-label="Filter by school status">
                <option value="all" @selected($statusFilter === 'all')>All statuses</option>
                <option value="active" @selected($statusFilter === 'active')>Active</option>
                <option value="suspended" @selected($statusFilter === 'suspended')>Suspended</option>
                <option value="unknown" @selected($statusFilter === 'unknown')>Unknown / needs review</option>
            </select>
            <button type="submit">Apply filters</button>
            @if($search !== '' || $statusFilter !== 'all')<a href="{{ route('platform.storage.index') }}">Clear</a>@endif
        </form>
        <div class="table-wrap">
            @if($visibleRows->isNotEmpty())
            <table>
                <thead><tr><th>School</th><th>Status</th><th>Subscription</th><th>Database usage / quota</th><th>File usage / quota</th></tr></thead>
                <tbody>
                @foreach($visibleRows as $row)
                    <tr>
                        <td><strong>{{ $row->name }}</strong><div class="muted">{{ $row->slug }} · ID {{ $row->id }}</div></td>
                        <td><span class="status {{ $row->status }}">{{ ucfirst($row->status) }}</span></td>
                        <td>{{ $row->plan }}</td>
                        <td>
                            {{ number_format($row->database_bytes / 1048576, 2) }} MB / {{ $row->database_quota_bytes === null ? 'Not configured' : number_format($row->database_quota_bytes / 1048576, 2) . ' MB' }}
                            @if($row->database_percent !== null)<div class="bar"><div class="fill" style="width:{{ $row->database_percent }}%;background:{{ $row->database_percent >= 80 ? '#d97706' : '#1768a8' }}"></div></div><div class="muted {{ $row->database_percent >= 80 ? 'warning' : '' }}">{{ $row->database_percent }}% used</div>@endif
                        </td>
                        <td>
                            {{ number_format($row->file_bytes / 1048576, 2) }} MB / {{ $row->file_quota_bytes === null ? 'Not configured' : number_format($row->file_quota_bytes / 1048576, 2) . ' MB' }}
                            @if($row->file_percent !== null)<div class="bar"><div class="fill" style="width:{{ $row->file_percent }}%;background:{{ $row->file_percent >= 80 ? '#d97706' : '#1768a8' }}"></div></div><div class="muted {{ $row->file_percent >= 80 ? 'warning' : '' }}">{{ $row->file_percent }}% used</div>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @else
                <div class="empty">{{ $search !== '' || $statusFilter !== 'all' ? 'No schools match these filters.' : 'No tenant records are available.' }}</div>
            @endif
            @if($visibleRows->hasPages())
                <div class="pagination-links">
                    <span>Showing {{ $visibleRows->firstItem() }}–{{ $visibleRows->lastItem() }} of {{ $visibleRows->total() }} matching schools</span>
                    <div>
                        @if($visibleRows->onFirstPage())<span>Previous</span>@else<a href="{{ $visibleRows->previousPageUrl() }}">Previous</a>@endif
                        &nbsp;·&nbsp;
                        @if($visibleRows->hasMorePages())<a href="{{ $visibleRows->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
                    </div>
                </div>
            @elseif($visibleRows->total() > 0)
                <div class="pagination-links"><span>Showing {{ $visibleRows->firstItem() }}–{{ $visibleRows->lastItem() }} of {{ $visibleRows->total() }} matching schools</span></div>
            @endif
        </div>
    </section>
    <p class="footnote">Current measurements include SQLite database, WAL and SHM sidecars, plus school logos stored under schools/{slug}. This report excludes backups, temporary files, other shared storage, and physical host overhead. Quotas are logical plan allowances, not provisioned disk capacity.</p>
</main>
</body>
</html>
