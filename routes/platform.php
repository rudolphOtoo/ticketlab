<?php

declare(strict_types=1);

use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Platform\EditOrganization;
use App\Livewire\Platform\OnboardOrganization;
use App\Livewire\Platform\Organizations;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | Platform super admin: organisation onboarding
 |--------------------------------------------------------------------------
 | The platform owners onboard each church or organisation: its zones, their Paystack payout subaccounts,
 | and its first admin, who accepts a signed, single-use invitation to set a password.
 */

Route::middleware(['auth', 'super_admin'])
    ->prefix('platform')
    ->name('platform.')
    ->group(function () {
        Route::get('organizations', Organizations::class)->name('organizations');
        Route::get('organizations/create', OnboardOrganization::class)->name('organizations.create');
        Route::get('organizations/{organization}/edit', EditOrganization::class)->name('organizations.edit');

        // TEMPORARY: read-only log tail for debugging with APP_DEBUG off. Delete after debugging.
        Route::get('debug-logs', function () {
            $path = storage_path('logs/laravel.log');
            $tail = '';
            if (is_file($path) && is_readable($path)) {
                $lines = @file($path, FILE_IGNORE_NEW_LINES);
                if (is_array($lines)) {
                    $tail = implode("\n", array_slice($lines, -200));
                }
            }
            if ($tail === '') {
                $tail = '(no log entries found)';
            }

            return view('platform.debug-logs', ['tail' => $tail]);
        })->name('debug-logs');
    });

Route::get('invitations/{user}/accept', AcceptInvitation::class)->middleware([
    'guest',
    'signed',
    'throttle:20,1',
])->name('invitations.accept');
