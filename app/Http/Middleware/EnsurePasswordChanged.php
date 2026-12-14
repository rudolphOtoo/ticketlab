<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (
            $user instanceof User
            && (bool) ($user->must_change_password ?? false)
            && !$request->routeIs('password.change')
            && !$request->hasHeader('X-Livewire')
        ) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
