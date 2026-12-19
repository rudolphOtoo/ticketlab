<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Concerns\StoresTextAsText;
use App\Exports\RegistrationRoster;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The registrations workbook sheet: one styled row per order with payment and check-in state.
 *
 * @implements WithMapping<Order>
 */
final class RegistrationsSheet implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithTitle,
    WithStyles,
    WithColumnFormatting,
    WithColumnWidths,
    WithCustomValueBinder,
    WithEvents
{
    use StoresTextAsText;

    public const string TITLE = 'Registrations';

    /** @var list<string> */
    private array $columns;

    public function __construct(
        public readonly RegistrationRoster $roster,
    ) {
        $this->columns = $this->roster->headings();
    }

    public function query(): Builder
    {
        return $this->roster->query();
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->columns;
    }

    /**
     * @param Order $row
     * @return list<string|int|float|null>
     */
    public function map($row): array
    {
        $values = array_values($this->roster->row($row));
        // Ensure column order matches headings exactly: A..Q
        // Headings: Order Ref, Verification Code, Payment Status, Amount Paid, Amount Due, Gross, Currency, Zone, Ticket Type, Qty, Name, Email, Phone, Registered At, Paid At, Check-in Status, Event
        return [
            self::safeText((string) ($values[0] ?? '')),
            self::safeText((string) ($values[1] ?? '')),
            self::safeText((string) ($values[2] ?? '')),
            (float) ($values[3] ?? 0),
            (float) ($values[4] ?? 0),
            (float) ($values[5] ?? 0),
            self::safeText((string) ($values[6] ?? '')),
            self::safeText((string) ($values[7] ?? '')),
            self::safeText((string) ($values[8] ?? '')),
            (int) ($values[9] ?? 0),
            self::safeText((string) ($values[10] ?? '')),
            self::safeText((string) ($values[11] ?? '')),
            self::safeText((string) ($values[12] ?? '')),
            self::safeText((string) ($values[13] ?? '')),
            self::safeText((string) ($values[14] ?? '')),
            self::safeText((string) ($values[15] ?? '')),
            self::safeText((string) ($values[16] ?? '')),
        ];
    }

    public static function safeText(string $value): string
    {
        if ($value !== '' && preg_match('/^[=\+\-@]/', $value) === 1) {
            return "'" . $value;
        }

        return $value;
    }

    public function title(): string
    {
        return self::TITLE;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E293B'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'D' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1, // Amount Paid
            'E' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1, // Amount Due
            'F' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1, // Gross
            'N' => 'yyyy-mm-dd hh:mm', // Registered At
            'O' => 'yyyy-mm-dd hh:mm', // Paid At
        ];
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 20, // Order Reference
            'B' => 16, // Verification Code
            'C' => 24, // Payment Status
            'D' => 14, // Amount Paid
            'E' => 14, // Amount Due
            'F' => 14, // Gross
            'G' => 10, // Currency
            'H' => 18, // Zone
            'I' => 20, // Ticket Type
            'J' => 8, // Qty
            'K' => 24, // Customer Name
            'L' => 28, // Email
            'M' => 16, // Phone
            'N' => 18, // Registered At
            'O' => 18, // Paid At
            'P' => 16, // Check-in
            'Q' => 28, // Event
        ];
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $highestRow = max(2, (int) $sheet->getHighestRow());
                $highestColumn = 'Q'; // 17 columns A-Q
                $range = "A1:{$highestColumn}{$highestRow}";

                $sheet->freezePane('A2');
                $sheet->setAutoFilter("A1:{$highestColumn}1");

                $sheet
                    ->getStyle($range)
                    ->getBorders()
                    ->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN)
                    ->getColor()
                    ->setRGB('E2E8F0');
                $sheet->getStyle("A1:{$highestColumn}1")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheet
                    ->getStyle("A2:{$highestColumn}{$highestRow}")
                    ->getAlignment()
                    ->setVertical(Alignment::VERTICAL_TOP);
                $sheet->getStyle("D2:F{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("J2:J{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                // Zebra striping (subtle) on data rows.
                for ($row = 2; $row <= $highestRow; $row++) {
                    if (($row % 2) === 0) {
                        $sheet
                            ->getStyle("A{$row}:{$highestColumn}{$row}")
                            ->getFill()
                            ->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()
                            ->setRGB('F8FAFC');
                    }
                }

                // Conditional formatting for Payment Status (column C).
                $statusRange = "C2:C{$highestRow}";
                $paid = new Conditional();
                $paid->setConditionType(Conditional::CONDITION_CELLIS);
                $paid->setOperatorType(Conditional::OPERATOR_EQUAL);
                $paid->addCondition('"Paid"');
                $paid->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCFCE7');
                $paid->getStyle()->getFont()->getColor()->setRGB('166534');

                $awaiting = new Conditional();
                $awaiting->setConditionType(Conditional::CONDITION_CELLIS);
                $awaiting->setOperatorType(Conditional::OPERATOR_EQUAL);
                $awaiting->addCondition('"Awaiting Payment (Pay Later)"');
                $awaiting->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
                $awaiting->getStyle()->getFont()->getColor()->setRGB('92400E');

                $pending = new Conditional();
                $pending->setConditionType(Conditional::CONDITION_CONTAINSTEXT);
                $pending->setOperatorType(Conditional::OPERATOR_CONTAINSTEXT);
                $pending->setText('Pending');
                $pending->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
                $pending->getStyle()->getFont()->getColor()->setRGB('991B1B');

                $cancelled = new Conditional();
                $cancelled->setConditionType(Conditional::CONDITION_CONTAINSTEXT);
                $cancelled->setOperatorType(Conditional::OPERATOR_CONTAINSTEXT);
                $cancelled->setText('Cancelled');
                $cancelled->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');
                $cancelled->getStyle()->getFont()->getColor()->setRGB('475569');

                $sheet->getStyle($statusRange)->setConditionalStyles([$paid, $awaiting, $pending, $cancelled]);

                // Totals row.
                $totalsRow = $highestRow + 1;
                $sheet->setCellValue("A{$totalsRow}", 'TOTALS');
                $sheet->setCellValue("D{$totalsRow}", "=SUBTOTAL(9,D2:D{$highestRow})");
                $sheet->setCellValue("E{$totalsRow}", "=SUBTOTAL(9,E2:E{$highestRow})");
                $sheet->setCellValue("F{$totalsRow}", "=SUBTOTAL(9,F2:F{$highestRow})");
                $sheet->setCellValue("J{$totalsRow}", "=SUBTOTAL(9,J2:J{$highestRow})");
                $sheet->getStyle("A{$totalsRow}:{$highestColumn}{$totalsRow}")->getFont()->setBold(true);
                $sheet
                    ->getStyle("A{$totalsRow}:{$highestColumn}{$totalsRow}")
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F1F5F9');
                $sheet
                    ->getStyle("A{$totalsRow}:{$highestColumn}{$totalsRow}")
                    ->getBorders()
                    ->getTop()
                    ->setBorderStyle(Border::BORDER_MEDIUM)
                    ->getColor()
                    ->setRGB('94A3B8');
                $sheet
                    ->getStyle("D{$totalsRow}:F{$totalsRow}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);

                // Print setup.
                $pageSetup = $sheet->getPageSetup();
                $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
                $pageSetup->setFitToWidth(1);
                $pageSetup->setFitToHeight(0);
                $pageSetup->setRowsToRepeatAtTopByStartAndEnd(1, 1);
                $sheet->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);

                $sheet->setSelectedCell('A1');
            },
        ];
    }
}
