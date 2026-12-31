<?php

declare(strict_types=1);

use App\Livewire\Admin\AdminOverview;
use App\Livewire\Admin\AttendeeRoster;
use App\Livewire\Admin\BespokeStudio;
use App\Livewire\Admin\BroadcastHub;
use App\Livewire\Admin\DailySessionLedger;
use App\Livewire\Admin\DataExportCentral;
use App\Livewire\Admin\DonationManager;
use App\Livewire\Admin\EventCustomizer;
use App\Livewire\Admin\EventManager;
use App\Livewire\Admin\EventRefunds;
use App\Livewire\Admin\EventReset;
use App\Livewire\Admin\MarketingStudio;
use App\Livewire\Admin\OfferingRegister;
use App\Livewire\Admin\OfferManager;
use App\Livewire\Admin\PaidPeople;
use App\Livewire\Admin\QueueMonitor;
use App\Livewire\Admin\SubdivisionManager;
use App\Livewire\Admin\TicketManager;
use App\Livewire\Admin\UnpaidPeople;
use App\Livewire\Admin\UserDetails;
use App\Livewire\Admin\UserManagement;
use App\Livewire\Admin\ZonePayouts;
use App\Livewire\Admin\ZoneReassignments;
use App\Livewire\Admin\ZoneVenues;
use App\Livewire\Ops\CashDeskTerminal;
use App\Livewire\Ops\ScannerTerminal;
use App\Livewire\Platform\PlatformDashboard;
use Illuminate\Support\Facades\Route;

/*
 |--------------------------------------------------------------------------
 | Track 2: Ground Operations, Check-In & Financial Ledger Routes
 |--------------------------------------------------------------------------
 | Dedicated route file for Developer B.
 | Handles gate usher camera QR scanner, on-site walk-in cash desk,
 | daily session closure PDF statements, and scoped attendee rosters.
 */

Route::middleware(['auth', 'super_admin'])->get('platform', PlatformDashboard::class)->name('platform.dashboard');
Route::middleware(['auth', 'subdivision.access:ops'])
    ->prefix('ops')
    ->name('ops.')
    ->group(function () {
        // Mobile camera door scanner terminal
        Route::get('scanner', ScannerTerminal::class)->name('scanner');

        // On-site walk-in cash desk portal
        Route::get('cash-desk', CashDeskTerminal::class)->name('cash-desk');
        Route::redirect('pos', 'cash-desk')->name('pos');
    });

Route::middleware(['auth', 'subdivision.access'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Tenant admin command overview for the active event
        Route::get('/', AdminOverview::class)->name('index');

        // Event lifecycle CRUD & active event selection
        Route::get('events', EventManager::class)->name('events');
        // Paid orders of a cancelled event, per zone, to refund by hand (refunds are not automatic yet)
        Route::get('events/{event}/refunds', EventRefunds::class)->whereNumber('event')->name('events.refunds');
        Route::get('events/{event}/reset', EventReset::class)->whereNumber('event')->name('events.reset');

        // Staff & team management (RBAC)
        Route::get('users', UserManagement::class)->name('users');
        Route::get('users/{user}', UserDetails::class)->name('users.show');

        // Subdivision management (CRUD)
        Route::get('subdivisions', SubdivisionManager::class)->name('subdivisions');

        // Batched reminder emails & queue health
        Route::get('broadcasts', BroadcastHub::class)->name('broadcasts');
        Route::get('queue-monitor', QueueMonitor::class)->name('queue-monitor');

        // Daily session ledger declaration & lockdown
        Route::get('sessions', DailySessionLedger::class)->name('sessions');

        // Offerings & seeds collected offline per zone and event day
        Route::get('offerings', OfferingRegister::class)->name('offerings');

        // Offer / discount codes
        Route::get('offers', OfferManager::class)->name('offers');

        // Scoped attendee rosters & CSV export
        Route::get('attendees', AttendeeRoster::class)->name('attendees');

        // Paid buyers tracked for finance and follow-up
        Route::get('paid-people', PaidPeople::class)->name('paid-people');

        // Unpaid registrations tracked for follow-up
        Route::get('unpaid-people', UnpaidPeople::class)->name('unpaid-people');

        // Self-service ticket category & pricing manager
        Route::get('tickets', TicketManager::class)->name('tickets');

        // Non-coder visual event customizer studio
        Route::get('studio', EventCustomizer::class)->name('studio');

        // Bespoke portal CMS: sub-pages & navigation flow
        Route::get('studio/bespoke', BespokeStudio::class)->name('studio.bespoke');

        // Marketing studio: promotional flyers & vector QR studio
        Route::get('studio/marketing', MarketingStudio::class)->name('studio.marketing');

        // Anti-vendor-lock-in data export & sovereignty central
        Route::get('exports', DataExportCentral::class)->name('exports');

        // Where and when each zone of the working event meets
        Route::get('zone-venues', ZoneVenues::class)->name('zone-venues');

        // Passes given a zone after payment: per-zone amounts to settle by hand, and the audit trail
        Route::get('zone-reassignments', ZoneReassignments::class)->name('zone-reassignments');

        // Zone payout accounts (Paystack subaccounts) & per-zone settlement ledger
        Route::get('payouts', ZonePayouts::class)->name('payouts');

        // Standalone event donations ledger (organisation-wide only)
        Route::get('donations', DonationManager::class)->name('donations');
    });
