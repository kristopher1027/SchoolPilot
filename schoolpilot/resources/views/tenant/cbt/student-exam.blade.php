<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $assessment->title }} · Examination</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 p-4 sm:p-8">
<main class="mx-auto max-w-4xl">
    <header class="sticky top-0 z-10 rounded-xl bg-white p-4 shadow">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm text-slate-500">{{ $student->first_name }} {{ $student->last_name }} · {{ $student->admission_no }}</p>
                <h1 class="text-xl font-bold text-slate-900">{{ $assessment->title }}</h1>
            </div>
            <div class="text-right">
                <p class="text-xs text-slate-500">Time remaining</p>
                <p id="exam-countdown" class="font-mono text-xl font-bold text-red-700" data-expires="{{ \Illuminate\Support\Carbon::parse($attempt->expires_at)->timestamp }}">--:--</p>
            </div>
        </div>
        @if($assessment->instructions)<p class="mt-3 text-sm text-slate-600">{{ $assessment->instructions }}</p>@endif
    </header>

    <p id="save-status" class="mt-3 text-sm text-slate-500" aria-live="polite">Answers save automatically as you work.</p>
    <form id="exam-form" method="POST" action="{{ url('/school/' . $school . '/cbt/student/' . $assessment->id . '/submit') }}" class="mt-5 space-y-4">
        @csrf
        @foreach($questions as $index => $question)
            @php($options = json_decode($question->options ?? '[]', true) ?: [])
            <section class="rounded-xl bg-white p-5 shadow">
                <div class="flex justify-between gap-3">
                    <h2 class="font-semibold text-slate-900">Question {{ $index + 1 }}</h2>
                    <span class="text-xs text-slate-500">{{ rtrim(rtrim(number_format((float) $question->marks, 2), '0'), '.') }} marks</span>
                </div>
                <p class="mt-3 whitespace-pre-line text-slate-800">{{ $question->prompt }}</p>
                @if($question->question_type === 'multiple_choice' || $question->question_type === 'true_false')
                    <div class="mt-4 space-y-2">
                        @foreach($options as $option)
                            <label class="flex items-center gap-3 rounded border p-3">
                                <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option }}" @checked(($answers[$question->id] ?? null) === $option)>
                                <span>{{ $option }}</span>
                            </label>
                        @endforeach
                    </div>
                @else
                    <textarea name="answers[{{ $question->id }}]" rows="4" maxlength="10000" class="mt-4 w-full rounded border-slate-300" placeholder="Type your answer here...">{{ $answers[$question->id] ?? '' }}</textarea>
                @endif
            </section>
        @endforeach
        <div class="rounded-xl bg-white p-5 shadow">
            <p class="mb-3 text-sm text-slate-600">Your answers are submitted when you finish or when the timer reaches zero. You cannot restart after submission.</p>
            <button class="rounded bg-blue-700 px-5 py-3 font-semibold text-white" type="submit" onclick="return confirm('Submit your examination now? You cannot change your answers after submission.')">Submit examination</button>
        </div>
    </form>
</main>
<script>
(() => {
    const timer = document.getElementById('exam-countdown');
    const form = document.getElementById('exam-form');
    const expiry = Number(timer.dataset.expires) * 1000;
    const status = document.getElementById('save-status');
    const csrf = document.querySelector('input[name="_token"]').value;
    const pending = new Map();
    const save = (field) => {
        const match = field.name.match(/^answers\\[(\\d+)\\]$/);
        if (!match || submitted) return;
        const questionId = match[1];
        status.textContent = 'Saving answer…';
        const body = new URLSearchParams();
        body.set('answer', field.value);
        fetch('{{ url('/school/' . $school . '/cbt/student/' . $assessment->id . '/questions') }}/' + questionId + '/answer', {
            method: 'POST', credentials: 'same-origin',
            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded'},
            body: body.toString()
        }).then(response => {
            if (!response.ok) throw new Error('Save failed');
            status.textContent = 'All changes saved.';
        }).catch(() => { status.textContent = 'Could not save automatically. Keep this page open and try again.'; });
    };
    form.querySelectorAll('[name^="answers["]').forEach(field => {
        field.addEventListener('change', () => save(field));
        if (field.tagName === 'TEXTAREA') field.addEventListener('input', () => {
            clearTimeout(pending.get(field.name));
            pending.set(field.name, setTimeout(() => save(field), 700));
        });
    });
    let submitted = false;
    const tick = () => {
        const seconds = Math.max(0, Math.floor((expiry - Date.now()) / 1000));
        timer.textContent = String(Math.floor(seconds / 60)).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
        if (seconds === 0 && !submitted) {
            submitted = true;
            form.submit();
        }
    };
    tick();
    window.setInterval(tick, 1000);
})();
</script>
</body>
</html>
