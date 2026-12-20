<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $school->name }} | SchoolPilot Platform</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f4f7fa;color:#172b43;font-family:Inter,system-ui,sans-serif}.top{background:#10243d;color:#fff}.wrap{width:min(1050px,calc(100% - 32px));margin:auto}.nav{min-height:68px;display:flex;align-items:center;justify-content:space-between;gap:12px}.brand{font-weight:850}.content{padding:32px 0}.back{color:#1768a8;text-decoration:none;font-weight:750}.heading{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin:18px 0 24px}h1{margin:0;font-size:1.9rem}h2{font-size:1.15rem;margin:0 0 16px}.muted{color:#64748b;font-size:.88rem}.pill{display:inline-block;padding:5px 10px;border-radius:20px;background:#e8eef4;font-size:.8rem;font-weight:800}.active{background:#e3f5ed;color:#087253}.suspended{background:#fdeaea;color:#a83232}.warning{padding:14px 16px;border-radius:10px;background:#fff4df;color:#80520a;margin:16px 0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.panel{background:#fff;border:1px solid #e1e8ef;border-radius:14px;padding:20px;margin-bottom:18px}.field{padding:12px 0;border-bottom:1px solid #edf1f5}.field:last-child{border-bottom:0}.field label{display:block;color:#64748b;font-size:.78rem;font-weight:750;margin-bottom:5px}.field div{overflow-wrap:anywhere}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:550px}th,td{text-align:left;padding:12px;border-bottom:1px solid #edf1f5;font-size:.88rem}th{color:#64748b;font-size:.76rem;text-transform:uppercase}.empty{color:#64748b;padding:18px 0}@media(max-width:650px){.grid{grid-template-columns:1fr}h1{font-size:1.55rem}.panel{padding:16px}}
    </style>
</head>
<body>
<header class="top"><div class="wrap nav"><div class="brand">SchoolPilot · Platform Admin</div><span class="muted" style="color:#d8e2ee">School details</span></div></header>
<main class="wrap content">
    <a class="back" href="{{ route('platform.tenants.index') }}">← Back to school tenants</a>
    <div class="heading">
        <div><h1>{{ $school->name }}</h1><div class="muted">Tenant ID: {{ $school->id }}</div></div>
        <span class="pill {{ $school->status }}">{{ ucfirst($school->status) }}</span>
    </div>

    @if(!$school->metadata_is_valid)
        <div class="warning" role="alert">This tenant's metadata is invalid. Review the central tenant record before attempting any lifecycle change.</div>
    @endif

    <div class="grid">
        <section class="panel">
            <h2>School information</h2>
            <div class="field"><label>School name</label><div>{{ $school->name }}</div></div>
            <div class="field"><label>Portal slug</label><div>{{ $school->slug ?? 'Not available' }}</div></div>
            <div class="field"><label>Tenant status</label><div>{{ ucfirst($school->status) }}</div></div>
            <div class="field"><label>Registered in platform</label><div>{{ $school->created_at ? \Illuminate\Support\Carbon::parse($school->created_at)->format('d M Y, H:i') : 'Not available' }}</div></div>
            <div class="field"><label>Last tenant record update</label><div>{{ $school->updated_at ? \Illuminate\Support\Carbon::parse($school->updated_at)->format('d M Y, H:i') : 'Not available' }}</div></div>
        </section>

        <section class="panel">
            <h2>Registration contact</h2>
            @if($registration)
                <div class="field"><label>Contact person</label><div>{{ $registration->contact_name }}</div></div>
                <div class="field"><label>Email address</label><div>{{ $registration->contact_email }}</div></div>
                <div class="field"><label>Phone number</label><div>{{ $registration->contact_phone }}</div></div>
                <div class="field"><label>School type</label><div>{{ $registration->school_type }}</div></div>
                <div class="field"><label>School address</label><div>{{ $registration->school_address ?: 'Not provided' }}</div></div>
                <div class="field"><label>Registration status</label><div>{{ ucfirst($registration->status) }}</div></div>
            @else
                <div class="empty">No linked school registration request was found.</div>
            @endif
        </section>
    </div>

    <section class="panel">
        <h2>Subscription history</h2>
        @if($subscriptions->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Plan</th><th>Amount (NGN)</th><th>Start date</th><th>End date</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($subscriptions as $subscription)
                        <tr>
                            <td>{{ $subscription->plan }}</td>
                            <td>{{ number_format((float) $subscription->amount, 2) }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($subscription->starts_at)->format('d M Y') }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($subscription->ends_at)->format('d M Y') }}</td>
                            <td><span class="pill {{ $subscription->status }}">{{ ucfirst($subscription->status) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty">No subscription records found for this school.</div>
        @endif
    </section>

    <section class="panel">
        <h2>School activity history</h2>
        <p class="muted">Recent platform actions recorded for this school. This history is read-only.</p>
        @if($auditLogs->isNotEmpty())
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date and time</th><th>Action</th><th>Performed by</th><th>Result</th><th>Notes</th></tr></thead>
                    <tbody>
                    @foreach($auditLogs as $log)
                        <tr>
                            <td>{{ $log->created_at ? \\Illuminate\\Support\\Carbon::parse($log->created_at)->format('d M Y, H:i') : 'Not available' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</td>
                            <td>{{ $log->performed_by_name ?? 'System / unknown administrator' }}</td>
                            <td>{{ ucfirst($log->status) }}</td>
                            <td>{{ $log->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty">No platform activity has been recorded for this school yet.</div>
        @endif
    </section>
</main>
</body>
</html>
