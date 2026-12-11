@extends('tenant.layouts.app')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <a href="{{ url('/school/' . request()->route('school') . '/cbt/manual-marking') }}" class="text-sm text-blue-700">← Back to marking queue</a>
    <header class="rounded-lg bg-white p-5 shadow">
        <h1 class="text-2xl font-bold">{{ $attempt->assessment_title }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ $attempt->first_name }} {{ $attempt->last_name }} · Admission no. {{ $attempt->admission_no }}</p>
        <p class="mt-2 text-sm text-gray-600">Objective score: {{ $attempt->score }} / {{ $attempt->total_marks }} (written-question marks are pending)</p>
    </header>
    @if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-3 text-red-800">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ url('/school/' . request()->route('school') . '/cbt/manual-marking/' . $attempt->id . '/grade') }}" class="space-y-4">
        @csrf
        @forelse($answers as $answer)
            <section class="rounded-lg bg-white p-5 shadow">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-semibold">{{ $answer->prompt }}</h2>
                    <span class="text-xs text-gray-500">Maximum {{ $answer->max_marks }} marks</span>
                </div>
                <div class="mt-3 rounded bg-slate-50 p-3">
                    <p class="text-xs font-semibold text-gray-500">Student response</p>
                    <p class="mt-1 whitespace-pre-line">{{ $answer->answer_text ?: 'No response' }}</p>
                </div>
                <div class="mt-3 rounded bg-blue-50 p-3">
                    <p class="text-xs font-semibold text-blue-700">Reference answer</p>
                    <p class="mt-1 whitespace-pre-line">{{ $answer->reference_answer }}</p>
                </div>
                <label class="mt-4 block text-sm font-medium">Marks awarded (0–{{ $answer->max_marks }})
                    <input type="number" name="marks[{{ $answer->answer_id }}]" min="0" max="{{ $answer->max_marks }}" step="0.01" value="{{ old('marks.' . $answer->answer_id, $answer->marks_awarded) }}" required class="mt-1 w-full rounded border-gray-300">
                </label>
            </section>
        @empty
            <p class="rounded bg-white p-5 shadow text-sm text-gray-500">No pending written answers found.</p>
        @endforelse
        @if($answers->isNotEmpty())
            <div class="rounded-lg bg-white p-5 shadow">
                <p class="mb-3 text-sm text-gray-600">Once you submit marks, the final score is recorded and this attempt leaves the pending queue.</p>
                <button type="submit" onclick="return confirm('Save marks and finalize this result?')" class="rounded bg-green-700 px-5 py-3 font-semibold text-white">Save marks and finalize</button>
            </div>
        @endif
    </form>
</div>
@endsection
