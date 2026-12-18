<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('school');

        if ($user && (bool) ($user->must_change_password ?? false)
            && ! $request->routeIs('school.password.change', 'school.password.update')) {
            return redirect('/school/' . $request->route('school') . '/password/change');
        }

        return $next($request);
    }
}
