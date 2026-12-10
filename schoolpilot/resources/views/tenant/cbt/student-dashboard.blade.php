<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Available exams</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 p-4 sm:p-8">
    <main class="mx-auto max-w-4xl">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-5 shadow">
            <div>
                <p class="text-sm text-slate-500">Student exam portal</p>
                <h1 class="text-xl font-bold text-slate-900">{{ $student->first_name }} {{ $student->last_name }}</h1>
                <p class="text-sm text-slate-600">Admission number: {{ $student->admission_no }}</p>
            </div>
            <form method="POST" action="{{ url('/school/' . $school . '/cbt/student-logout') }}">@csrf
                <button class="rounded border px-4 py-2 text-sm">Sign out</button>
            </form>
        </header>
        <section class="mt-6">
            <h2 class="text-lg font-semibold text-slate-900">Available examinations</h2>
            <p class="mt-1 text-sm text-slate-600">Only published assessments scheduled for your class appear here.</p>
            <div class="mt-4 space-y-3">
                @forelse($assessments as $assessment)
                    <article class="rounded-xl bg-white p-5 shadow">
                        <h3 class="font-semibold text-slate-900">{{ $assessment->title }}</h3>
                        <p class="mt-1 text-sm text-slate-600">{{ $assessment->subject?->name }} · {{ $assessment->academicSession?->name }} / {{ $assessment->term?->name }}</p>
                        <p class="mt-2 text-sm text-slate-700">{{ $assessment->duration_minutes }} minutes</p>
                        @if($assessment->instructions)<p class="mt-2 text-sm text-slate-600">{{ $assessment->instructions }}</p>@endif
                        <p class="mt-2 text-xs text-slate-500">
                            @if($assessment->starts_at) Opens {{ $assessment->starts_at->format('d M Y, h:i A') }} @else Available now @endif
                            @if($assessment->ends_at) · Closes {{ $assessment->ends_at->format('d M Y, h:i A') }} @endif
                        </p>
                        <a href="{{ url('/school/' . $school . '/cbt/student/' . $assessment->id) }}" class="mt-4 inline-flex rounded bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Start / resume examination</a>
                    </article>
                @empty
                    <div class="rounded-xl bg-white p-6 text-center text-sm text-slate-500 shadow">There are no examinations available for your class right now.</div>
                @endforelse
            </div>
        </section>
    </main>
</body>
</html>
