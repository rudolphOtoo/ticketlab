<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null && (bool) ($user->must_change_password ?? false)
            && !$request->routeIs('password.change')
            && !$request->routeIs('livewire.update')
            && !$request->expectsJson()) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}