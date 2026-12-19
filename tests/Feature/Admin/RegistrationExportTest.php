<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Exports\RegistrationRoster;
use App\Livewire\Admin\DataExportCentral;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\TicketType;
use App\Models\User;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

function reg_export_rows(StreamedResponse $response): array
{
    ob_start();
    $response->sendContent();
    $body = (string) ob_get_clean();
    $lines = explode("\n", str_replace("\r\n", "\n", trim(substr($body, 3))));
    return array_map(static fn(string $line): array => str_getcsv($line, ',', '"', ''), $lines);
}

test('registrations export can filter awaiting payment and includes status/amount/verification code', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $event = Event::factory()->create(['organization_id' => $org->id, 'slug' => 'summit']);
    $tier = TicketType::factory()->create(['event_id' => $event->id, 'name' => 'Standard', 'price' => 100]);
    $zone = Subdivision::factory()->create(['organization_id' => $org->id, 'name' => 'Accra']);

    $paid = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'gross_amount' => 100,
            'reference' => 'ORDPAID1',
            'verification_code' => null,
        ]);
    Attendee::factory()->create([
        'order_id' => $paid->id,
        'organization_id' => $org->id,
        'subdivision_id' => $zone->id,
        'ticket_type_id' => $tier->id,
    ]);

    $awaiting = Order::factory()->create([
        'organization_id' => $org->id,
        'subdivision_id' => $zone->id,
        'gross_amount' => 100,
        'payment_status' => OrderStatus::AwaitingPayment,
        'paid_at' => null,
        'reservation_id' => null,
        'reference' => 'ORDWAIT1',
        'verification_code' => 'ABC12345',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);

    $rows = reg_export_rows(
        Livewire::actingAs($admin)
            ->test(DataExportCentral::class, ['eventId' => $event->id])
            ->set('paymentStatus', 'awaiting_payment')
            ->instance()
            ->exportRegistrationsCsv(),
    );

    expect($rows)->toHaveCount(2);
    $row = array_combine($rows[0], $rows[1]);

    expect($row['Order Reference'])
        ->toBe('ORDWAIT1')
        ->and($row['Payment Status'])
        ->toBe('Awaiting Payment (Pay Later)')
        ->and($row['Amount Paid (GHS)'])
        ->toBe('0.00')
        ->and($row['Amount Due (GHS)'])
        ->toBe('100.00')
        ->and($row['Verification Code'])
        ->toBe('ABC12345')
        ->and($row['Zone'])
        ->toBe('Accra');
});

test('registrations export keeps paid rows accurate and excludes awaiting when filtered to paid', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $tier = TicketType::factory()->create(['event_id' => $event->id, 'price' => 50]);

    $paid = Order::factory()
        ->paid()
        ->create(['organization_id' => $org->id, 'gross_amount' => 50, 'reference' => 'PAIDONLY']);
    Attendee::factory()->create([
        'order_id' => $paid->id,
        'organization_id' => $org->id,
        'ticket_type_id' => $tier->id,
    ]);

    Order::factory()->create([
        'organization_id' => $org->id,
        'gross_amount' => 50,
        'payment_status' => OrderStatus::AwaitingPayment,
        'paid_at' => null,
        'reference' => 'WAITONLY',
        'verification_code' => 'CODE9999',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);

    $rows = reg_export_rows(
        Livewire::actingAs($admin)
            ->test(DataExportCentral::class, ['eventId' => $event->id])
            ->set('paymentStatus', 'paid')
            ->instance()
            ->exportRegistrationsCsv(),
    );

    expect($rows)->toHaveCount(2);
    $row = array_combine($rows[0], $rows[1]);
    expect($row['Order Reference'])
        ->toBe('PAIDONLY')
        ->and($row['Payment Status'])
        ->toBe('Paid')
        ->and($row['Amount Paid (GHS)'])
        ->toBe('50.00')
        ->and($row['Amount Due (GHS)'])
        ->toBe('0.00')
        ->and($row['Verification Code'])
        ->toBe('');
});

test('registrations export is tenant/zone scoped and rejects unauthorized context', function (): void {
    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();
    $zoneA = Subdivision::factory()->create(['organization_id' => $orgA->id, 'name' => 'Zone A']);
    $zoneB = Subdivision::factory()->create(['organization_id' => $orgA->id, 'name' => 'Zone B']);
    $event = Event::factory()->create(['organization_id' => $orgA->id]);
    $tier = TicketType::factory()->create(['event_id' => $event->id, 'price' => 20]);

    $inZone = Order::factory()->create([
        'organization_id' => $orgA->id,
        'subdivision_id' => $zoneA->id,
        'payment_status' => OrderStatus::AwaitingPayment,
        'gross_amount' => 20,
        'reference' => 'INZONE',
        'verification_code' => 'ZONEXXXX',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);
    $otherZone = Order::factory()->create([
        'organization_id' => $orgA->id,
        'subdivision_id' => $zoneB->id,
        'payment_status' => OrderStatus::AwaitingPayment,
        'gross_amount' => 20,
        'reference' => 'OUTZONE',
        'verification_code' => 'ZONEYYYY',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);
    $otherOrg = Order::factory()->create([
        'organization_id' => $orgB->id,
        'payment_status' => OrderStatus::AwaitingPayment,
        'gross_amount' => 20,
        'reference' => 'OTHERORG',
        'verification_code' => 'OTHERXXX',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);

    $zoneAdmin = User::factory()->create([
        'organization_id' => $orgA->id,
        'subdivision_id' => $zoneA->id,
        'role' => 'admin',
    ]);

    $rows = reg_export_rows(
        Livewire::actingAs($zoneAdmin)
            ->test(DataExportCentral::class, ['eventId' => $event->id])
            ->set('paymentStatus', 'awaiting_payment')
            ->instance()
            ->exportRegistrationsCsv(),
    );

    $refs = array_column(array_slice($rows, 1), 0);
    expect($refs)->toContain('INZONE')->not->toContain('OUTZONE')->not->toContain('OTHERORG');

    $outsider = User::factory()->create(['organization_id' => null, 'role' => 'user']);
    $component = Livewire::actingAs($outsider)->test(DataExportCentral::class);
    expect(fn() => $component->instance()->exportRegistrationsCsv())
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

function reg_export_xlsx_rows(BinaryFileResponse $response): array
{
    $file = $response->getFile()->getPathname();
    $spreadsheet = IOFactory::load($file);
    $sheet = $spreadsheet->getSheetByName('Registrations');
    expect($sheet)->not->toBeNull();
    $rows = $sheet?->toArray('', true, false, false) ?? [];

    // drop trailing empty rows
    while (
        $rows !== []
        && count(array_filter($rows[array_key_last($rows)], static fn($v) => $v !== null && $v !== '')) === 0
    ) {
        array_pop($rows);
    }

    return $rows;
}

test('registrations xlsx export is presentation-ready and separates paid from awaiting payment totals', function (): void {
    $org = Organization::factory()->create();
    $admin = User::factory()->create()->assignMembership('admin', $org->id);
    $event = Event::factory()->create(['organization_id' => $org->id, 'title' => 'Summit 2026']);
    $tier = TicketType::factory()->create(['event_id' => $event->id, 'name' => 'Standard', 'price' => 100]);
    $zone = Subdivision::factory()->create(['organization_id' => $org->id, 'name' => 'Accra']);

    $paid = Order::factory()
        ->paid()
        ->create([
            'organization_id' => $org->id,
            'subdivision_id' => $zone->id,
            'gross_amount' => 100,
            'reference' => 'XPAID1',
            'verification_code' => null,
        ]);
    Attendee::factory()->create([
        'order_id' => $paid->id,
        'organization_id' => $org->id,
        'subdivision_id' => $zone->id,
        'ticket_type_id' => $tier->id,
    ]);

    Order::factory()->create([
        'organization_id' => $org->id,
        'subdivision_id' => $zone->id,
        'gross_amount' => 100,
        'payment_status' => OrderStatus::AwaitingPayment,
        'paid_at' => null,
        'reference' => 'XWAIT1',
        'verification_code' => 'ZXCV1234',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);

    $response = Livewire::actingAs($admin)
        ->test(DataExportCentral::class, ['eventId' => $event->id])
        ->set('paymentStatus', 'all')
        ->instance()
        ->exportRegistrationsXlsx();

    expect($response)
        ->toBeInstanceOf(BinaryFileResponse::class)
        ->and($response->headers->get('content-type'))
        ->toContain('spreadsheetml.sheet');

    $spreadsheet = IOFactory::load($response->getFile()->getPathname());
    expect($spreadsheet->getSheetNames())->toBe(['Summary', 'Registrations']);

    $summary = $spreadsheet->getSheetByName('Summary');
    expect($summary?->getCell('A1')->getValue())
        ->toBe('Registrations Export')
        ->and($summary?->getCell('B2')->getValue())
        ->toBe('Summit 2026')
        ->and((string) $summary?->getCell('B11')->getValue())
        ->toBe("=SUMIF('Registrations'!C:C,\"Paid\",'Registrations'!D:D)")
        ->and((string) $summary?->getCell('B13')->getValue())
        ->toBe("=SUMIF('Registrations'!C:C,\"Awaiting Payment (Pay Later)\",'Registrations'!E:E)");

    $rows = reg_export_xlsx_rows($response);
    expect($rows[0][0])->toBe('Order Reference')->and($rows[0][2])->toBe('Payment Status');

    $byRef = [];
    foreach (array_slice($rows, 1) as $row) {
        if (($row[0] ?? '') === 'TOTALS' || ($row[0] ?? null) === null) {
            continue;
        }
        $byRef[(string) $row[0]] = $row;
    }

    expect($byRef)->toHaveKeys(['XPAID1', 'XWAIT1']);
    expect($byRef['XPAID1'][2])
        ->toBe('Paid')
        ->and((float) $byRef['XPAID1'][3])
        ->toBe(100.0)
        ->and((float) $byRef['XPAID1'][4])
        ->toBe(0.0)
        ->and($byRef['XPAID1'][1])
        ->toBe('');
    expect($byRef['XWAIT1'][2])
        ->toBe('Awaiting Payment (Pay Later)')
        ->and((float) $byRef['XWAIT1'][3])
        ->toBe(0.0)
        ->and((float) $byRef['XWAIT1'][4])
        ->toBe(100.0)
        ->and($byRef['XWAIT1'][1])
        ->toBe('ZXCV1234');
});

test('registrations xlsx export enforces zonal-admin scope and ignores tampered filters', function (): void {
    $org = Organization::factory()->create();
    $zoneA = Subdivision::factory()->create(['organization_id' => $org->id, 'name' => 'Zone A']);
    $zoneB = Subdivision::factory()->create(['organization_id' => $org->id, 'name' => 'Zone B']);
    $event = Event::factory()->create(['organization_id' => $org->id]);
    $tier = TicketType::factory()->create(['event_id' => $event->id, 'price' => 20]);

    Order::factory()->create([
        'organization_id' => $org->id,
        'subdivision_id' => $zoneA->id,
        'payment_status' => OrderStatus::AwaitingPayment,
        'gross_amount' => 20,
        'reference' => 'ZAX1',
        'verification_code' => 'AAAA1111',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);
    Order::factory()->create([
        'organization_id' => $org->id,
        'subdivision_id' => $zoneB->id,
        'payment_status' => OrderStatus::AwaitingPayment,
        'gross_amount' => 20,
        'reference' => 'ZBX1',
        'verification_code' => 'BBBB2222',
        'metadata' => ['ticket_type_id' => $tier->id, 'quantity' => 1],
    ]);

    $zoneAdmin = User::factory()->create([
        'organization_id' => $org->id,
        'subdivision_id' => $zoneA->id,
        'role' => 'admin',
    ]);

    $component = Livewire::actingAs($zoneAdmin)->test(DataExportCentral::class, ['eventId' => $event->id])->set(
        'paymentStatus',
        'awaiting_payment',
    );

    $response = $component->instance()->exportRegistrationsXlsx();
    $rows = reg_export_xlsx_rows($response);
    $refs = array_map(static fn(array $r): string => (string) ($r[0] ?? ''), array_slice($rows, 1));

    expect($refs)->toContain('ZAX1')->not->toContain('ZBX1');

    $spreadsheet = IOFactory::load($response->getFile()->getPathname());
    $summary = $spreadsheet->getSheetByName('Summary');
    expect($summary?->getCell('B3')->getValue())->toBe('Zone A');
});
