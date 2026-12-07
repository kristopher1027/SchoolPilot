@extends('tenant.layouts.app')

@section('content')
@php($schoolBase = '/school/' . request()->route('school'))
<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Computer-Based Tests</h1>
        <p class="text-sm text-gray-600 mt-1">Build a reusable question bank and prepare timed class assessments.</p>
    </div>
    @if(session('success'))
        <div class="rounded border border-green-200 bg-green-50 p-3 text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded border border-red-200 bg-red-50 p-3 text-red-800"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <div class="rounded-lg bg-white shadow p-5">
            <h2 class="text-lg font-semibold mb-4">Add question to bank</h2>
            <form method="POST" action="{{ $schoolBase }}/cbt/questions" class="space-y-3">@csrf
                <label class="block text-sm">Section<select name="section_id" required class="mt-1 w-full rounded border-gray-300">@foreach($sections as $section)<option value="{{ $section->id }}">{{ $section->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Subject (optional)<select name="subject_id" class="mt-1 w-full rounded border-gray-300"><option value="">All subjects in section</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }} — {{ $subject->section?->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Question type<select name="question_type" required class="mt-1 w-full rounded border-gray-300"><option value="multiple_choice">Multiple choice</option><option value="true_false">True / False</option><option value="short_answer">Short answer</option></select></label>
                <label class="block text-sm">Question<textarea name="prompt" required maxlength="10000" rows="3" class="mt-1 w-full rounded border-gray-300"></textarea></label>
                <p class="text-xs text-gray-500">For multiple choice, enter each option in its own field. True/false uses fixed options. Short answer stores a reference answer for future manual marking.</p>
                @for($i=1;$i<=4;$i++)<label class="block text-sm">Option {{ $i }}<input name="options[]" maxlength="500" class="mt-1 w-full rounded border-gray-300"></label>@endfor
                <label class="block text-sm">Correct / reference answer<input name="correct_answer" required maxlength="2000" class="mt-1 w-full rounded border-gray-300"></label>
                <label class="block text-sm">Explanation (optional)<textarea name="explanation" rows="2" class="mt-1 w-full rounded border-gray-300"></textarea></label>
                <label class="block text-sm">Default marks<input type="number" name="default_marks" min="0.01" step="0.01" value="1" required class="mt-1 w-full rounded border-gray-300"></label>
                <button class="rounded bg-blue-700 px-4 py-2 text-white">Save question</button>
            </form>
        </div>

        <div class="rounded-lg bg-white shadow p-5">
            <h2 class="text-lg font-semibold mb-4">Create timed assessment</h2>
            <form method="POST" action="{{ $schoolBase }}/cbt/assessments" class="space-y-3">@csrf
                <label class="block text-sm">Assessment title<input name="title" required maxlength="180" class="mt-1 w-full rounded border-gray-300"></label>
                <label class="block text-sm">Instructions<textarea name="instructions" rows="2" class="mt-1 w-full rounded border-gray-300"></textarea></label>
                <label class="block text-sm">Class<select name="class_id" required class="mt-1 w-full rounded border-gray-300">@foreach($classes as $class)<option value="{{ $class->id }}">{{ $class->name }} — {{ $class->section?->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Subject<select name="subject_id" required class="mt-1 w-full rounded border-gray-300">@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }} — {{ $subject->section?->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Academic session<select name="session_id" required class="mt-1 w-full rounded border-gray-300">@foreach($sessions as $session)<option value="{{ $session->id }}">{{ $session->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Term<select name="term_id" required class="mt-1 w-full rounded border-gray-300">@foreach($terms as $term)<option value="{{ $term->id }}">{{ $term->name }} — {{ $term->academicSession?->name }}</option>@endforeach</select></label>
                <label class="block text-sm">Duration (minutes)<input type="number" name="duration_minutes" min="1" max="300" value="30" required class="mt-1 w-full rounded border-gray-300"></label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"><label class="block text-sm">Opens at<input type="datetime-local" name="starts_at" class="mt-1 w-full rounded border-gray-300"></label><label class="block text-sm">Closes at<input type="datetime-local" name="ends_at" class="mt-1 w-full rounded border-gray-300"></label></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="shuffle_questions" value="1"> Shuffle questions</label>
                <input type="hidden" name="show_results" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_results" value="1" checked> Show results after submission</label>
                <button class="rounded bg-blue-700 px-4 py-2 text-white">Save draft assessment</button>
            </form>
        </div>
    </section>

    <section class="rounded-lg bg-white shadow p-5">
        <h2 class="text-lg font-semibold mb-4">Question bank</h2>
        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead><tr class="border-b text-left"><th class="p-2">Question</th><th class="p-2">Section / Subject</th><th class="p-2">Type</th><th class="p-2">Marks</th></tr></thead><tbody>
        @forelse($questions as $question)<tr class="border-b"><td class="p-2">{{ $question->prompt }}</td><td class="p-2">{{ $question->section?->name }} / {{ $question->subject?->name ?? 'All subjects' }}</td><td class="p-2">{{ str_replace('_',' ',ucfirst($question->question_type)) }}</td><td class="p-2">{{ $question->default_marks }}</td></tr>
        @empty<tr><td colspan="4" class="p-4 text-center text-gray-500">No questions yet.</td></tr>@endforelse
        </tbody></table></div>{{ $questions->links() }}
    </section>

    <section class="rounded-lg bg-white shadow p-5">
        <h2 class="text-lg font-semibold mb-4">Assessments</h2>
        <div class="space-y-5">
        @forelse($assessments as $assessment)
            <article class="rounded border p-4">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-semibold">{{ $assessment->title }}</h3><p class="text-sm text-gray-600">{{ $assessment->schoolClass?->name }} · {{ $assessment->subject?->name }} · {{ $assessment->academicSession?->name }} / {{ $assessment->term?->name }} · {{ $assessment->duration_minutes }} minutes</p></div><span class="rounded bg-gray-100 px-3 py-1 text-xs uppercase">{{ $assessment->status }}</span></div>
                @if($assessment->status === 'draft')
                    <form method="POST" action="{{ $schoolBase }}/cbt/assessments/{{ $assessment->id }}/questions" class="mt-4 flex flex-wrap gap-2">@csrf
                        <select name="question_id" required class="min-w-0 flex-1 rounded border-gray-300">@foreach($questions->getCollection() as $question)<option value="{{ $question->id }}">{{ \Illuminate\Support\Str::limit($question->prompt, 90) }}</option>@endforeach</select>
                        <input type="number" name="marks" min="0.01" step="0.01" value="1" required class="w-24 rounded border-gray-300" aria-label="Marks">
                        <button class="rounded border border-blue-700 px-3 py-2 text-sm text-blue-700">Add question</button>
                    </form>
                    <form method="POST" action="{{ $schoolBase }}/cbt/assessments/{{ $assessment->id }}/publish" class="mt-3">@csrf<button class="rounded bg-green-700 px-3 py-2 text-sm text-white">Publish assessment</button></form>
                @endif
                <div class="mt-3 text-sm text-gray-600">Questions: {{ $assessment->questions_count }}</div>
            </article>
        @empty<p class="text-sm text-gray-500">No assessments yet.</p>@endforelse
        </div>{{ $assessments->links() }}
    </section>
</div>
@endsection
