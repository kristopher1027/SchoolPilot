<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>School Registrations | SchoolPilot</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:white}.wrap{width:min(1180px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-weight:850}.nav form{margin:0}button,.btn{border:0;border-radius:8px;padding:10px 14px;font:inherit;font-weight:750;cursor:pointer;text-decoration:none}.logout{background:#ffffff20;color:white}.content{padding:36px 0}.heading{display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap}h1{margin:0 0 8px;font-size:2rem}p{color:#65758a}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:22px 0}.tabs a{padding:9px 13px;border-radius:8px;background:#e8eef4;text-decoration:none;color:#29445e;font-weight:700}.tabs a.active{background:#1768a8;color:white}.notice{padding:13px 15px;border-radius:9px;background:#e3f5ed;color:#087253;margin:16px 0}.table-wrap{overflow-x:auto;background:white;border:1px solid #e1e8ef;border-radius:14px}table{width:100%;border-collapse:collapse;min-width:900px}th,td{padding:14px 13px;text-align:left;border-bottom:1px solid #edf1f5;vertical-align:top}th{font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;background:#f9fbfc}td{font-size:.9rem}.muted{color:#64748b;font-size:.82rem}.status{display:inline-block;padding:4px 8px;border-radius:20px;background:#eef2f6;font-size:.78rem;font-weight:800}.actions{display:grid;gap:8px;min-width:190px}.actions textarea{width:100%;min-height:54px;padding:8px;border:1px solid #ccd7e2;border-radius:7px;font:inherit}.approve{background:#087f62;color:white}.reject{background:#a83232;color:white}.empty{padding:35px;text-align:center;color:#64748b}.pagination{padding:16px}.pagination nav{display:flex;justify-content:space-between}.pagination a{color:#1768a8}@media(max-width:600px){.content{padding-top:24px}h1{font-size:1.6rem}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="logout" type="submit">Sign out</button></form></div></header>
<main class="wrap content">
    <div class="heading"><div><h1>School registration requests</h1><p>Review applications submitted through the public SchoolPilot website.</p></div><div class="muted">Signed in as {{ auth('platform')->user()->name }}</div></div>
    <nav class="tabs"><a href="{{ route('platform.tenants.index') }}">Manage school tenants</a></nav>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if(session('provisioned_credentials'))
        <section style="margin:16px 0;padding:18px;border:1px solid #b7dfd0;border-radius:12px;background:#e8f7f0;color:#075b43">
            <h2 style="margin:0 0 8px;font-size:1.15rem">Temporary administrator credentials</h2>
            <p style="margin:0 0 12px;color:#075b43">These credentials are shown only in this response. Copy and deliver them to the school contact through a secure channel. Do not share them in public.</p>
            <div><strong>School:</strong> {{ session('provisioned_credentials.school_name') }}</div>
            <div><strong>School login:</strong> {{ session('provisioned_credentials.school_url') }}</div>
            <div><strong>Email:</strong> {{ session('provisioned_credentials.email') }}</div>
            <div><strong>Temporary password:</strong> <code>{{ session('provisioned_credentials.temporary_password') }}</code></div>
        </section>
    @endif

    <form method="GET" action="{{ route('platform.registrations.index') }}" style="display:flex;gap:10px;flex-wrap:wrap;margin:18px 0">
        <input type="hidden" name="status" value="{{ $status }}">
        <label style="flex:1;min-width:220px">
            <span class="muted">Search school, slug, contact name, email or phone</span>
            <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Enter school or contact details" style="display:block;width:100%;padding:11px;border:1px solid #ccd7e2;border-radius:8px;font:inherit">
        </label>
        <div style="display:flex;gap:8px;align-items:end">
            <button type="submit" style="background:#1768a8;color:white">Search</button>
            <a class="btn" href="{{ route('platform.registrations.index', ['status'=>$status]) }}" style="background:#e8eef4;color:#29445e">Reset</a>
        </div>
    </form>
    <div style="display:flex;justify-content:flex-end;margin:-8px 0 14px">
        <a class="btn" href="{{ route('platform.registrations.export', array_filter(['status'=>$status, 'q'=>$search])) }}" style="background:#087f62;color:white">Export matching CSV</a>
    </div>
    <nav class="tabs">
        @foreach(['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','all'=>'All requests'] as $key=>$label)
            <a class="{{ $status === $key ? 'active' : '' }}" href="{{ route('platform.registrations.index', array_filter(['status'=>$key, 'q'=>$search])) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="table-wrap">
        @if($registrations->count())
        <table>
            <thead><tr><th>School</th><th>Contact</th><th>School type</th><th>Submitted</th><th>Status</th><th>Review</th></tr></thead>
            <tbody>
            @foreach($registrations as $registration)
                <tr>
                    <td><strong><a href="{{ route('platform.registrations.show', $registration) }}" style="color:#1768a8;text-decoration:none">{{ $registration->school_name }}</a></strong><div class="muted">/school/{{ $registration->school_slug }}</div><div class="muted">{{ $registration->school_address ?: 'Address not provided' }}</div></td>
                    <td>{{ $registration->contact_name }}<div class="muted">{{ $registration->contact_email }}</div><div class="muted">{{ $registration->contact_phone }}</div></td>
                    <td>{{ str($registration->school_type)->replace('_',' ')->title() }}</td>
                    <td>{{ $registration->created_at?->format('d M Y, H:i') }}</td>
                    <td><span class="status">{{ ucfirst($registration->status) }}</span>@if($registration->review_notes)<div class="muted">{{ $registration->review_notes }}</div>@endif</td>
                    <td>
                        @if($registration->status === 'pending' && auth('platform')->user()->role === 'developer')
                        <div class="actions">
                            <form method="POST" action="{{ route('platform.registrations.approve',$registration) }}">@csrf<textarea name="review_notes" maxlength="1000" placeholder="Optional approval note"></textarea><button class="approve" type="submit">Approve & provision</button></form>
                            <form method="POST" action="{{ route('platform.registrations.reject',$registration) }}">@csrf<textarea name="review_notes" required minlength="3" maxlength="1000" placeholder="Reason for rejection"></textarea><button class="reject" type="submit">Reject request</button></form>
                        </div>
                        @elseif($registration->status === 'approved' && !$registration->provisioned_at && auth('platform')->user()->role === 'developer')
                            <form method="POST" action="{{ route('platform.registrations.provision',$registration) }}">@csrf<button class="approve" type="submit">Retry provisioning</button></form>
                            <div class="muted">Approved, awaiting provisioning</div>
                        @elseif($registration->provisioned_at)
                            <span class="status">Provisioned</span>
                            <div class="muted">School tenant ID: {{ $registration->tenant_id }}</div>
                            <div class="muted">Provisioned {{ $registration->provisioned_at->format('d M Y, H:i') }}</div>
                        @elseif($registration->reviewed_at)
                            <div class="muted">Reviewed {{ $registration->reviewed_at->format('d M Y') }}</div>
                        @else
                            <span class="muted">Read-only access</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="pagination">
            <div class="muted">Showing {{ $registrations->firstItem() ?? 0 }}–{{ $registrations->lastItem() ?? 0 }} of {{ $registrations->total() }} matching requests.</div>
            {{ $registrations->links() }}
        </div>
        @else
            <div class="empty">No {{ $status === 'all' ? '' : $status }} registration requests found.</div>
        @endif
    </div>
</main>
</body>
</html>
