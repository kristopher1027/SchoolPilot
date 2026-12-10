<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Activate Parent Portal | SchoolPilot</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-gray-100 flex items-center justify-center px-4 py-10">
<main class="w-full max-w-md rounded-lg bg-white p-7 shadow">
    <p class="text-sm font-semibold text-blue-700">SchoolPilot · {{ ucfirst($school) }}</p>
    <h1 class="mt-2 text-2xl font-bold text-gray-900">Activate your parent portal</h1>
    <p class="mt-2 text-sm text-gray-600">Hello {{ $parentName }}. Choose a password to activate your parent account. Use at least 12 characters.</p>
    @if($errors->any())<div class="mt-4 rounded bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6 space-y-4">
        @csrf
        <div><label for="password" class="mb-1 block text-sm font-medium">New password</label><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password" class="w-full rounded border-gray-300"></div>
        <div><label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="w-full rounded border-gray-300"></div>
        <button class="w-full rounded bg-blue-700 px-4 py-2.5 font-semibold text-white">Activate account</button>
    </form>
    <p class="mt-5 text-xs text-gray-500">This secure invitation can only be used once and expires after 48 hours.</p>
</main>
</body>
</html>
