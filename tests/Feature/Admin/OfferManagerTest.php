<?php

use App\Livewire\Admin\OfferManager;
use App\Models\Event;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('unauthenticated users cannot access offer manager', function () {
    $this->get(route('admin.offers'))->assertRedirect(route('login'));
});

test('admin can create an offer', function () {
    $org = Organization::create([
        'name' => 'Offer Org ' . uniqid(),
        'slug' => 'offer-org-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
        'role' => 'admin',
        'subdivision_id' => null,
    ]);

    $event = Event::create([
        'organization_id' => $org->id,
        'title' => 'Offer Event',
        'slug' => 'offer-event-' . uniqid(),
        'venue' => 'Hall',
        'start_at' => now(),
        'end_at' => now()->addDay(),
        'status' => 'published',
    ]);

    Livewire::actingAs($user)
        ->test(OfferManager::class, ['eventId' => $event->id])
        ->call('openCreateModal')
        ->set('code', 'SAVE10')
        ->set('name', 'Save 10')
        ->set('type', 'percent')
        ->set('value', '10')
        ->call('saveOffer')
        ->assertHasNoErrors();

    expect(Offer::query()->where('organization_id', $org->id)->where('code', 'SAVE10')->exists())->toBeTrue();
});

test('admin can delete an offer', function () {
    $org = Organization::create([
        'name' => 'Offer Org2 ' . uniqid(),
        'slug' => 'offer-org2-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
        'role' => 'admin',
        'subdivision_id' => null,
    ]);

    $offer = Offer::create([
        'organization_id' => $org->id,
        'code' => 'DEL1',
        'name' => 'Delete me',
        'type' => 'percent',
        'value' => 5,
        'is_active' => true,
    ]);

    Livewire::actingAs($user)
        ->test(OfferManager::class)
        ->call('deleteOffer', $offer->id);

    expect(Offer::query()->whereKey($offer->id)->exists())->toBeFalse();
});

test('create offer requires code and name', function () {
    $org = Organization::create([
        'name' => 'Offer Org3 ' . uniqid(),
        'slug' => 'offer-org3-' . uniqid(),
    ]);

    $user = User::forceCreate([
        'name' => 'Admin',
        'email' => 'admin_' . uniqid() . '@ticketlab.test',
        'password' => Hash::make('password'),
        'organization_id' => $org->id,
        'role' => 'admin',
        'subdivision_id' => null,
    ]);

    Livewire::actingAs($user)
        ->test(OfferManager::class)
        ->call('openCreateModal')
        ->call('saveOffer')
        ->assertHasErrors(['code', 'name']);
});
