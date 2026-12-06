<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Concerns\StoresTextAsText;
use App\Reports\EventFinancials;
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
 * Sheet 4: one row per event day so a finance officer can trace each headline total to a date.
 */
final class DailyBreakdownSheet implements FromArray, WithTitle, WithColumnWidths, WithCustomValueBinder, WithEvents
{
    use StoresTextAsText;

    public const string TITLE = 'Daily Breakdown';

    public function __construct(
        private readonly EventFinancials $financials,
    ) {}

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $rows = [
            [
                'Date',
                'Online (GHS)',
                'Cash (GHS)',
                'Offerings (GHS)',
                'Seeds (GHS)',
                'Other (GHS)',
                'Total (GHS)',
                'Passes',
                'Checked in',
            ],
        ];

        $total = [
            'online' => 0.0,
            'cash' => 0.0,
            'offerings' => 0.0,
            'seeds' => 0.0,
            'other' => 0.0,
            'total' => 0.0,
            'passes' => 0,
            'checked_in' => 0,
        ];

        foreach ($this->financials->dailyRows as $day) {
            foreach (['online', 'cash', 'offerings', 'seeds', 'other', 'total'] as $bucket) {
                $total[$bucket] += $day[$bucket];
            }

            $total['passes'] += $day['passes'];
            $total['checked_in'] += $day['checked_in'];

            $rows[] = [
                $day['date'],
                $day['online'],
                $day['cash'],
                $day['offerings'],
                $day['seeds'],
                $day['other'],
                $day['total'],
                $day['passes'],
                $day['checked_in'],
            ];
        }

        $rows[] = [null];
        $rows[] = [
            'Total',
            round($total['online'], 2),
            round($total['cash'], 2),
            round($total['offerings'], 2),
            round($total['seeds'], 2),
            round($total['other'], 2),
            round($total['total'], 2),
            $total['passes'],
            $total['checked_in'],
        ];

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
        return [
            'A' => 14,
            'B' => 16,
            'C' => 16,
            'D' => 18,
            'E' => 16,
            'F' => 16,
            'G' => 16,
            'H' => 12,
            'I' => 14,
        ];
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

                self::header($sheet, 'A1:I1');
                $sheet
                    ->getStyle("B2:G{$last}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                $sheet->getStyle("A{$last}:I{$last}")->getFont()->setBold(true);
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
