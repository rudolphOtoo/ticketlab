<?php

declare(strict_types=1);

use App\Livewire\Admin\PaidPeople;
use App\Livewire\Admin\UnpaidPeople;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->zoneA = Subdivision::factory()->create(['organization_id' => $this->org->id]);
    $this->zoneB = Subdivision::factory()->create(['organization_id' => $this->org->id]);

    Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneA->id,
            'customer_name' => 'Alpha Paid',
        ]);
    Order::factory()
        ->paid()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'customer_name' => 'Beta Paid',
        ]);
    Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneA->id,
            'customer_name' => 'Alpha Unpaid',
        ]);
    Order::factory()
        ->awaitingPayment()
        ->create([
            'organization_id' => $this->org->id,
            'subdivision_id' => $this->zoneB->id,
            'customer_name' => 'Beta Unpaid',
        ]);
});

test('an organisation admin sees both zones on the paid and unpaid people pages', function (): void {
    $admin = User::factory()->create(['role' => 'admin'])->assignMembership('admin', $this->org->id);

    Livewire::actingAs($admin)->test(PaidPeople::class)->assertOk()->assertSee('Alpha Paid')->assertSee('Beta Paid');

    Livewire::actingAs($admin)
        ->test(UnpaidPeople::class)
        ->assertOk()
        ->assertSee('Alpha Unpaid')
        ->assertSee('Beta Unpaid');
});

test('a zone admin sees only their own zone on the paid and unpaid people pages', function (): void {
    $zoneAdmin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zoneB->id,
    ]);

    Livewire::actingAs($zoneAdmin)
        ->test(PaidPeople::class)
        ->assertOk()
        ->assertSee('Beta Paid')
        ->assertDontSee('Alpha Paid');

    Livewire::actingAs($zoneAdmin)
        ->test(UnpaidPeople::class)
        ->assertOk()
        ->assertSee('Beta Unpaid')
        ->assertDontSee('Alpha Unpaid');
});

function unpaid_people_csv(User $user): string
{
    $response = Livewire::actingAs($user)->test(UnpaidPeople::class)->instance()->exportCsv();

    expect($response->headers->get('content-type'))->toBe('text/csv; charset=UTF-8');

    ob_start();
    $response->sendContent();

    return (string) ob_get_clean();
}

test('an organisation admin can export every unpaid person to CSV and paid people are left out', function (): void {
    $admin = User::factory()->create(['role' => 'admin'])->assignMembership('admin', $this->org->id);
    $csv = unpaid_people_csv($admin);

    expect($csv)
        ->toContain(
            'Name,Email,Phone,' . $admin->zoneLabel() . ',Qty,"Amount Due (GHS)","Registered At",Method,Reference',
        )
        ->toContain('Alpha Unpaid')
        ->toContain('Beta Unpaid')
        ->toContain('Amount Due (GHS)')
        ->toContain('100.00')
        ->toContain('Mobile money')
        ->not->toContain('Alpha Paid')
        ->not->toContain('Beta Paid');
});

test('a zone admin exports only their own zone and the search filter carries into the CSV', function (): void {
    $zoneAdmin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zoneB->id,
    ]);

    $csv = unpaid_people_csv($zoneAdmin);

    expect($csv)->toContain('Beta Unpaid')->not->toContain('Alpha Unpaid');

    $searched = Livewire::actingAs($zoneAdmin)
        ->test(UnpaidPeople::class)
        ->set('search', 'no-such-person')
        ->instance()
        ->exportCsv();

    ob_start();
    $searched->sendContent();
    $searchedCsv = (string) ob_get_clean();

    expect($searchedCsv)->not->toContain('Beta Unpaid');
});

function unpaid_people_xlsx(User $user): \PhpOffice\PhpSpreadsheet\Spreadsheet
{
    $response = Livewire::actingAs($user)->test(UnpaidPeople::class)->instance()->exportExcel();

    expect($response->headers->get('content-type'))->toContain('spreadsheetml');

    return IOFactory::load($response->getFile()->getPathname());
}

test('the site admin can export unpaid people to an Excel workbook with the same rows and columns', function (): void {
    $admin = User::factory()->create(['role' => 'admin'])->assignMembership('admin', $this->org->id);
    $rows = unpaid_people_xlsx($admin)->getActiveSheet()->toArray();

    expect($rows[0])->toBe([
        'Name',
        'Email',
        'Phone',
        $admin->zoneLabel(),
        'Qty',
        'Amount Due (GHS)',
        'Registered At',
        'Method',
        'Reference',
    ]);

    $names = array_column(array_slice($rows, 1), 0);

    expect($names)
        ->toContain('Alpha Unpaid')
        ->toContain('Beta Unpaid')
        ->not->toContain('Alpha Paid')
        ->not->toContain('Beta Paid');

    $alphaRow = collect(array_slice($rows, 1))->firstWhere(0, 'Alpha Unpaid');

    expect((float) $alphaRow[5])->toBe(100.0);
});

test('a zone admin only gets their own zone in the Excel workbook', function (): void {
    $zoneAdmin = User::factory()->create([
        'role' => 'admin',
        'organization_id' => $this->org->id,
        'subdivision_id' => $this->zoneB->id,
    ]);

    $names = array_column(array_slice(unpaid_people_xlsx($zoneAdmin)->getActiveSheet()->toArray(), 1), 0);

    expect($names)->toContain('Beta Unpaid')->not->toContain('Alpha Unpaid');
});
