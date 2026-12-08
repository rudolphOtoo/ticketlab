<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a staff account is redirected to the ops scanner after login', function () {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'slug' => 'accra',
        'name' => 'Accra',
    ]);

    $user = User::factory()->create();
    $user->assignMembership('staff', $organization->id, $zone->id);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);

    $this->get(route('dashboard'))->assertRedirect(route('ops.scanner', absolute: false));
});

test('a staff account can open the ops scanner', function () {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'slug' => 'accra',
        'name' => 'Accra',
    ]);

    $user = User::factory()->create();
    $user->assignMembership('staff', $organization->id, $zone->id);

    $this->actingAs($user)->get(route('ops.scanner'))->assertOk();
});

test('a staff account gets a 403 on the admin dashboard', function () {
    $organization = Organization::factory()->create();
    $zone = Subdivision::factory()->create([
        'organization_id' => $organization->id,
        'slug' => 'accra',
        'name' => 'Accra',
    ]);

    $user = User::factory()->create();
    $user->assignMembership('staff', $organization->id, $zone->id);

    $this->actingAs($user)->get('/admin')->assertForbidden();
});
