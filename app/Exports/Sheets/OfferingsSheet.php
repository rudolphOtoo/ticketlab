<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Concerns\StoresTextAsText;
use App\Models\ZoneOffering;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet 3: every offering, seed and other collection in scope, one row each, with a total below.
 *
 * Offerings are offline money and never pass through Paystack, so this sheet is the audit trail for that bucket.
 */
final class OfferingsSheet implements FromArray, WithTitle, WithColumnWidths, WithCustomValueBinder, WithEvents
{
    use StoresTextAsText;

    public const string TITLE = 'Offerings';

    public function __construct(
        private readonly int $organizationId,
        private readonly ?int $eventId,
        private readonly ?int $zoneId,
    ) {}

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $eventId = $this->eventId;
        $zoneId = $this->zoneId;

        $offerings = ZoneOffering::query()
            ->where('organization_id', $this->organizationId)
            ->when($eventId !== null, static fn(Builder $query) => $query->where('event_id', $eventId))
            ->when($zoneId !== null, static fn(Builder $query) => $query->where('subdivision_id', $zoneId))
            ->with(['subdivision', 'recorder'])
            ->orderBy('collection_date')
            ->orderBy('id')
            ->get();

        $rows = [['Date', 'Zone', 'Category', 'Program day', 'Amount (GHS)', 'Recorded by', 'Notes']];
        $total = 0.0;

        foreach ($offerings as $offering) {
            $amount = round((float) $offering->amount, 2);
            $total += $amount;

            $rows[] = [
                (string) $offering->collection_date->format('Y-m-d'),
                $offering->subdivision === null ? 'No zone' : $offering->subdivision->name,
                $offering->category->label(),
                $offering->program_day_label ?? '',
                $amount,
                $offering->recorder === null ? '' : $offering->recorder->name,
                $offering->notes ?? '',
            ];
        }

        $rows[] = [null];
        $rows[] = ['Total', null, null, null, round($total, 2), null, null];

        return $rows;
    }

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 22, 'C' => 16, 'D' => 28, 'E' => 16, 'F' => 22, 'G' => 40];
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $last = $sheet->getHighestRow();

                self::header($sheet, 'A1:G1');
                $sheet
                    ->getStyle("E2:E{$last}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                $sheet->getStyle("A{$last}:G{$last}")->getFont()->setBold(true);
                $sheet->freezePane('A2');
            },
        ];
    }

    private static function header(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('18181B');
    }
}
