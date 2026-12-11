@extends('tenant.layouts.app')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">CBT manual marking</h1>
        <p class="mt-1 text-sm text-gray-600">Submitted assessments with written answers waiting for teacher review.</p>
    </div>
    @if(session('success'))<div class="rounded border border-green-200 bg-green-50 p-3 text-green-800">{{ session('success') }}</div>@endif
    <section class="rounded-lg bg-white p-5 shadow">
        <div class="space-y-3">
            @forelse($attempts as $attempt)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded border p-4">
                    <div>
                        <h2 class="font-semibold">{{ $attempt->assessment_title }}</h2>
                        <p class="text-sm text-gray-600">{{ $attempt->first_name }} {{ $attempt->last_name }} · {{ $attempt->admission_no }}</p>
                        <p class="text-xs text-gray-500">Submitted {{ \Illuminate\Support\Carbon::parse($attempt->submitted_at)->format('d M Y, h:i A') }} · Objective marks {{ $attempt->score }}/{{ $attempt->total_marks }}</p>
                    </div>
                    <a class="rounded bg-blue-700 px-4 py-2 text-sm font-semibold text-white" href="{{ url('/school/' . request()->route('school') . '/cbt/manual-marking/' . $attempt->id) }}">Mark written answers</a>
                </article>
            @empty
                <p class="text-sm text-gray-500">There are no submitted written answers awaiting marking.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
