<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student CBT Login</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
    <main class="w-full max-w-md rounded-xl bg-white p-6 shadow">
        <h1 class="text-2xl font-bold text-slate-900">Student exam access</h1>
        <p class="mt-2 text-sm text-slate-600">Enter your admission number and six-digit exam PIN supplied by your school.</p>
        @if($errors->any())
            <div class="mt-4 rounded bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ url('/school/' . $school . '/cbt/student-login') }}" class="mt-6 space-y-4">
            @csrf
            <label class="block text-sm font-medium text-slate-700">Admission number
                <input name="admission_no" value="{{ old('admission_no') }}" required maxlength="255" autocomplete="username" class="mt-1 w-full rounded border-slate-300">
            </label>
            <label class="block text-sm font-medium text-slate-700">Exam PIN
                <input name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" required autocomplete="one-time-code" class="mt-1 w-full rounded border-slate-300">
            </label>
            <button class="w-full rounded bg-blue-700 px-4 py-3 font-semibold text-white">Continue to exams</button>
        </form>
        <p class="mt-5 text-xs text-slate-500">If you have not received your PIN or it no longer works, contact your school administrator.</p>
    </main>
</body>
</html>
