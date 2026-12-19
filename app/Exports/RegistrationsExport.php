<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\RegistrationsSheet;
use App\Exports\Sheets\RegistrationsSummarySheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

final readonly class RegistrationsExport implements Export, WithMultipleSheets, WithProperties
{
    public const string CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        private RegistrationRoster $roster,
        private string $eventTitle,
        private string $zoneScope,
        private string $filterLabel,
    ) {}

    /**
     * @return list<Export>
     */
    public function sheets(): array
    {
        $registrations = new RegistrationsSheet($this->roster);
        $summary = new RegistrationsSummarySheet(
            $this->roster,
            $registrations,
            $this->eventTitle,
            $this->zoneScope,
            $this->filterLabel,
        );

        return [$summary, $registrations];
    }

    /**
     * @return array<string, string>
     */
    public function properties(): array
    {
        return [
            'creator' => (string) config('app.name'),
            'title' => 'Registrations Export',
            'description' => $this->eventTitle . ' · ' . $this->zoneScope . ' · ' . $this->filterLabel,
        ];
    }
}
