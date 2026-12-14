<?php

declare(strict_types=1);

use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\User;
use SensitiveParameter;

/*
 * End-to-end user stories in a real browser:
 * 1. A seller registers an organisation; it is created pending.
 * 2. A pending admin signs in and sees the pending-review banner.
 * 3. A super admin approves from /platform/organizations; the audit trail records who approved.
 * 4. A super admin rejects from the same list; the organisation is archived and the audit trail records it.
 */

function sign_in(object $page, string $email, #[SensitiveParameter] string $password): object
{
    return $page->type('#email', $email)->type('#password', $password)->click('[data-test=login-button]')->wait(2);
}

test('a seller registers an organisation and it starts pending', function (): void {
    $page = visit('/organizations/register')->assertNoJavaScriptErrors();

    $page
        ->type('#name', 'Browser Events')
        ->type('#slug', 'browser-events')
        ->type('#adminName', 'Browser Admin')
        ->type('#adminEmail', 'browser-admin@example.test')
        ->type('#password', 'Password123!')
        ->type('#password_confirmation', 'Password123!')
        ->click('Register organisation')
        ->wait(3);

    $organization = Organization::query()->where('slug', 'browser-events')->sole();

    expect($organization->status)
        ->toBe(OrganizationStatus::Pending)
        ->and($organization->name)
        ->toBe('Browser Events')
        ->and(User::query()->where('email', 'browser-admin@example.test')->sole()->organization_id)
        ->toBe($organization->id);
});

test('a pending admin signs in and sees the pending-review banner', function (): void {
    $organization = Organization::factory()->create([
        'status' => OrganizationStatus::Pending,
        'name' => 'Browser Pending Org',
    ]);
    User::factory()
        ->create([
            'email' => 'pending-admin@example.test',
            'password' => 'Password123!',
            'email_verified_at' => now(),
        ])
        ->assignMembership('admin', $organization->id);

    $page = sign_in(visit('/login'), 'pending-admin@example.test', 'Password123!');

    $page->assertSee('pending review')->assertSee('Browser Pending Org');
});

test('a super admin approves the organisation and the audit log names them', function (): void {
    $superAdmin = User::factory()
        ->create([
            'email' => 'super@ticketlab.test',
            'password' => 'Password123!',
            'email_verified_at' => now(),
        ])
        ->assignMembership('super_admin', null);
    $organization = Organization::factory()->create([
        'status' => OrganizationStatus::Pending,
        'slug' => 'browser-approve',
        'name' => 'Browser Approve Org',
    ]);

    $page = sign_in(visit('/login'), 'super@ticketlab.test', 'Password123!');
    $page = visit('/platform/organizations');
    $page->click('Approve')->wait(2);

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Active);

    $log = PlatformAuditLog::query()->where('organization_id', $organization->id)->sole();
    expect($log->action)->toBe('organization.approved')->and($log->user_id)->toBe($superAdmin->id);
});

test('a super admin rejects the organisation and the audit log names them', function (): void {
    $superAdmin = User::factory()
        ->create([
            'email' => 'rejector@ticketlab.test',
            'password' => 'Password123!',
            'email_verified_at' => now(),
        ])
        ->assignMembership('super_admin', null);
    $organization = Organization::factory()->create([
        'status' => OrganizationStatus::Pending,
        'slug' => 'browser-reject',
        'name' => 'Browser Reject Org',
    ]);

    sign_in(visit('/login'), 'rejector@ticketlab.test', 'Password123!');
    visit('/platform/organizations')
        ->click('[data-reject]')
        ->wait(1)
        ->assertSee('Reject and archive?')
        ->click('[data-reject-confirm]')
        ->wait(2)
        ->assertSee('was rejected');

    expect($organization->fresh()->status)->toBe(OrganizationStatus::Archived);

    $log = PlatformAuditLog::query()->where('organization_id', $organization->id)->sole();
    expect($log->action)->toBe('organization.rejected')->and($log->user_id)->toBe($superAdmin->id);
});
