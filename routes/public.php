<?php

declare(strict_types=1);

use App\Http\Controllers\Payment\PaystackWebhookController;
use App\Http\Controllers\Sms\ArkeselWebhookController;
use App\Http\Controllers\TenantHomeController;
use App\Http\Controllers\TenantPageController;
use App\Http\Controllers\TicketPassPdfController;
use App\Livewire\Public\EventDirectory;
use App\Livewire\Public\EventShow;
use App\Livewire\Public\TicketShow;
use App\Models\Organization;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | Track 1: Public Buyer & Paystack Checkout Routes
 |--------------------------------------------------------------------------
 | Dedicated route file for Developer A.
 | Handles public event landing, ticket selection, Paystack InlineJS checkout,
 | and digital QR pass issuance.
 */

Route::post('api/paystack/webhook', [PaystackWebhookController::class, 'handle'])
    ->name('public.paystack.webhook')
    ->middleware('throttle:300,1')
    ->withoutMiddleware([ValidateCsrfToken::class]);

// Organisations using their own Paystack account configure this URL in their dashboard.
Route::post('api/paystack/webhook/{organization:slug}', [
    PaystackWebhookController::class,
    'handleForOrganization',
])
    ->name('public.paystack.webhook.organization')
    ->middleware('throttle:300,1')
    ->withoutMiddleware([ValidateCsrfToken::class]);

Route::match(['get', 'post'], 'api/sms/arkesel/callback', [ArkeselWebhookController::class, 'handle'])
    ->name('public.sms.arkesel.callback')
    ->middleware('throttle:300,1')
    ->withoutMiddleware([ValidateCsrfToken::class]);

// Organisations using their own Arkesel account use this org-scoped callback URL.
Route::match(
    ['get', 'post'],
    'api/sms/arkesel/callback/{organization:slug}',
    [
        ArkeselWebhookController::class,
        'handleForOrganization',
    ],
)
    ->name('public.sms.arkesel.callback.organization')
    ->middleware('throttle:300,1')
    ->withoutMiddleware([ValidateCsrfToken::class]);

Route::get('events', EventDirectory::class)->name('public.events.index');

Route::get('tickets/{order:reference}', TicketShow::class)->name('public.tickets.show')->middleware('throttle:60,1');

Route::get('tickets/{order:reference}/pdf', TicketPassPdfController::class)->name('public.tickets.pdf')->middleware(
    'throttle:20,1',
);

Route::prefix('{org_slug}')
    ->name('public.')
    ->where([
        'org_slug' =>
            '(?!(?:'
                . implode('|', array_map(preg_quote(...), Organization::RESERVED_SLUGS))
                . ')(?:/|$))[A-Za-z0-9][A-Za-z0-9-]*',
    ])
    ->group(function () {
        // Multi-tenant bespoke organization showcase landing page
        Route::get('/', TenantHomeController::class)->name('tenant.home');

        // Multi-tenant bespoke organization sub-pages
        Route::get('page/{page}', TenantPageController::class)->name('tenant.page');

        // Event landing, ticket tier selection & Paystack checkout drawer
        Route::get('{event_slug}', EventShow::class)->name('event.show');
    });
