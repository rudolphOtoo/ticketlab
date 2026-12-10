<?php

declare(strict_types=1);

use App\Enums\OrganizationStatus;
use App\Livewire\Admin\AdminOverview;
use App\Livewire\Auth\RegisterOrganization;
use App\Livewire\Platform\Organizations;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\OrganizationLifecycle;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * User stories for self-service organisation registration:
 * 1. A seller registers an organisation and admin account; the organisation is pending and email verification is sent.
 * 2. The admin can sign in, but sees a pending-review banner on the dashboard.
 * 3. A super admin approves the organisation; the audit trail records who approved it.
 * 4. A super admin rejects the organisation; it is archived and the audit trail records who rejected it.
 * 5. A new organisation can register the web address of a deleted one.
 * 6. Public buyer registration never creates an organisation.
 */

it('creates a pending organisation and admin, and sends a verification email', function (): void {
    Notification::fake();

    Livewire::test(RegisterOrganization::class)
        ->set('name', 'Grace Events')
        ->set('slug', 'grace-events')
        ->set('adminName', 'Grace Admin')
        ->set('adminEmail', 'grace@example.test')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->call('register')
        ->assertRedirect(route('login'));

    $organization = Organization::query()->where('slug', 'grace-events')->sole();
    $admin = User::query()->where('email', 'grace@example.test')->sole();

    expect($organization->status)
        ->toBe(OrganizationStatus::Pending)
        ->and($admin->organization_id)
        ->toBe($organization->id)
        ->and($admin->role)
        ->toBe('admin')
        ->and($admin->hasVerifiedEmail())
        ->toBeFalse();

    Notification::assertSentTo($admin, VerifyEmail::class);
});

it('shows the pending-review banner to a pending organisation admin', function (): void {
    $organization = Organization::factory()->create(['status' => OrganizationStatus::Pending]);
    $admin = User::factory()->create(['email_verified_at' => now()])->assignMembership('admin', $organization->id);

    Livewire::actingAs($admin)->test(AdminOverview::class)->assertSee('pending review')->assertSee($organization->name);
});

it('lets a super admin approve and records who approved in the audit log', function (): void {
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    $organization = Organization::factory()->create([
        'slug' => 'pending-org',
        'name' => 'Pending Org',
        'status' => OrganizationStatus::Pending,
    ]);

    Livewire::actingAs($superAdmin)
        ->test(Organizations::class)
        ->call('approve', $organization->id)
        ->assertSee('is now active');

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Active);

    $log = PlatformAuditLog::query()->sole();

    expect($log->action)
        ->toBe('organization.approved')
        ->and($log->user_id)
        ->toBe($superAdmin->id)
        ->and($log->organization_id)
        ->toBe($organization->id)
        ->and($log->details)
        ->toBe(['from' => 'pending', 'to' => 'active']);
});

it('lets a super admin reject and records who rejected in the audit log', function (): void {
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    $organization = Organization::factory()->create([
        'slug' => 'bad-org',
        'name' => 'Bad Org',
        'status' => OrganizationStatus::Pending,
    ]);

    $page = Livewire::actingAs($superAdmin)->test(Organizations::class);
    $page->set('rejectingId', $organization->id)->assertSee('Reject and archive?');
    $page->call('reject', $organization->id)->assertSee('was rejected');

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Archived);

    $log = PlatformAuditLog::query()->sole();

    expect($log->action)
        ->toBe('organization.rejected')
        ->and($log->user_id)
        ->toBe($superAdmin->id)
        ->and($log->organization_id)
        ->toBe($organization->id)
        ->and($log->details)
        ->toBe(['from' => 'pending', 'to' => 'archived'])
        ->and($page->get('rejectingId'))
        ->toBeNull();
});

it('rejects nobody except a pending organisation', function (): void {
    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    $organization = Organization::factory()->create([
        'slug' => 'active-org',
        'name' => 'Active Org',
        'status' => OrganizationStatus::Active,
    ]);

    Livewire::actingAs($superAdmin)
        ->test(Organizations::class)
        ->call('reject', $organization->id)
        ->assertSee('not pending review');

    expect($organization->fresh()->status)
        ->toBe(OrganizationStatus::Active)
        ->and(PlatformAuditLog::query()->exists())
        ->toBeFalse();
});

it('registers the web address of a deleted organisation', function (): void {
    Notification::fake();

    $superAdmin = User::factory()->create()->assignMembership('super_admin', null);
    $deleted = Organization::factory()->create(['slug' => 'grace-events', 'name' => 'Grace Events']);

    app(OrganizationLifecycle::class)->delete($deleted, $superAdmin, 'Created by mistake.');

    Livewire::test(RegisterOrganization::class)
        ->set('name', 'Grace Events')
        ->set('slug', 'grace-events')
        ->set('adminName', 'Grace Admin')
        ->set('adminEmail', 'grace@example.test')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('login'));

    expect(Organization::query()->where('slug', 'grace-events')->sole()->status)->toBe(OrganizationStatus::Pending);
});

it('refuses a reserved or taken web address, as the onboard form does', function (): void {
    Organization::factory()->create(['slug' => 'taken-church']);

    foreach (['admin', 'taken-church'] as $slug) {
        Livewire::test(RegisterOrganization::class)
            ->set('name', 'Grace Events')
            ->set('slug', $slug)
            ->set('adminName', 'Grace Admin')
            ->set('adminEmail', "grace-{$slug}@example.test")
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('register')
            ->assertHasErrors('slug');
    }

    expect(Organization::query()->count())->toBe(1);
});

it('never creates an organisation when a buyer registers', function (): void {
    $before = Organization::query()->count();

    $this->post(route('register.store'), [
        'name' => 'Buyer Person',
        'email' => 'buyer@example.test',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    expect(Organization::query()->count())->toBe($before);
});
