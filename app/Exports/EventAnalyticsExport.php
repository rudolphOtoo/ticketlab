<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\DailyBreakdownSheet;
use App\Exports\Sheets\DashboardSheet;
use App\Exports\Sheets\OfferingsSheet;
use App\Exports\Sheets\RosterSheet;
use App\Reports\EventFinancials;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * The Excel analytics report: the styled attendee roster, a dashboard of headline figures and native charts, the
 * offerings audit trail and a day-by-day breakdown. Every sheet shares one scope, so a zone admin's report only ever
 * describes their own zone.
 */
final readonly class EventAnalyticsExport implements Export, WithMultipleSheets, WithProperties
{
    public const string CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private AttendeeRoster $roster,
        private string $scope,
    ) {}

    /**
     * @return list<Export>
     */
    public function sheets(): array
    {
        $financials = EventFinancials::for(
            $this->roster->organizationId,
            $this->roster->eventId,
            $this->roster->zoneId,
        );

        return [
            new RosterSheet($this->roster),
            new DashboardSheet($financials, $this->scope),
            new OfferingsSheet($this->roster->organizationId, $this->roster->eventId, $this->roster->zoneId),
            new DailyBreakdownSheet($financials),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function properties(): array
    {
        return [
            'creator' => (string) config('app.name'),
            'title' => 'Event Analytics Report',
            'description' => $this->scope,
        ];
    }
}
