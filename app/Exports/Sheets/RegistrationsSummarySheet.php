<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Enums\OrderStatus;
use App\Exports\RegistrationRoster;
use App\Models\Order;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class RegistrationsSummarySheet implements FromArray, WithTitle, WithColumnWidths, WithEvents
{
    public const string TITLE = 'Summary';

    /** @var list<array{label:string,orders:int,delegates:int,gross:float,paid:float,due:float}> */
    private array $breakdownRows = [];

    private string $breakdownTitle = 'Zone breakdown';

    public function __construct(
        private readonly RegistrationRoster $roster,
        RegistrationsSheet $registrationsSheet,
        private readonly string $eventTitle,
        private readonly string $zoneScope,
        private readonly string $filterLabel,
    ) {
        unset($registrationsSheet);
        $this->breakdownRows = $this->buildBreakdown();
        $this->breakdownTitle = $this->roster->zoneId !== null ? 'Ticket tier breakdown' : 'Zone breakdown';
    }

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $rows = [];
        $rows[] = ['Registrations Export'];
        $rows[] = ['Event', $this->safe($this->eventTitle)];
        $rows[] = ['Zone scope', $this->safe($this->zoneScope)];
        $rows[] = ['Payment status filter', $this->safe($this->filterLabel)];
        $rows[] = ['Exported at', (string) now()->format('Y-m-d H:i:s')];
        $rows[] = [null];
        $rows[] = ['KPI', 'Value', 'Notes'];
        $rows[] = ['Total Registrations (orders)', null, 'Count of order rows in Registrations sheet'];
        $rows[] = ['Total Delegates (qty)', null, 'Sum of Qty column'];
        $rows[] = ['Paid Count', null, 'Orders with Payment Status = Paid'];
        $rows[] = ['Collected Revenue (GHS)', null, 'Paid only (SUMIF on Amount Paid)'];
        $rows[] = ['Awaiting Payment Count', null, 'Pay-later orders not yet paid'];
        $rows[] = ['Expected / Unpaid Balance (GHS)', null, 'Awaiting Payment amount due only'];
        $rows[] = ['Pending Gateway / Other Count', null, 'Non-paid, non-awaiting statuses in export'];
        $rows[] = [null];
        $rows[] = [$this->breakdownTitle, 'Orders', 'Delegates', 'Gross (GHS)', 'Collected (GHS)', 'Amount Due (GHS)'];

        foreach ($this->breakdownRows as $row) {
            $rows[] = [
                $this->safe($row['label']),
                $row['orders'],
                $row['delegates'],
                $row['gross'],
                $row['paid'],
                $row['due'],
            ];
        }

        $rows[] = ['TOTAL', null, null, null, null, null];

        return $rows;
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 34,
            'B' => 18,
            'C' => 18,
            'D' => 18,
            'E' => 18,
            'F' => 18,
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
                $this->styleSheet($sheet);
            },
        ];
    }

    private function styleSheet(Worksheet $sheet): void
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('0F172A');
        $sheet->mergeCells('A1:F1');

        foreach ([2, 3, 4, 5] as $r) {
            $sheet->getStyle("A{$r}")->getFont()->setBold(true)->getColor()->setRGB('334155');
            $sheet->getStyle("B{$r}")->getFont()->getColor()->setRGB('0F172A');
        }

        $this->styleHeader($sheet, 'A7:C7');
        $reg = "'" . RegistrationsSheet::TITLE . "'!";
        // Exclude header + TOTALS row; SUBTOTAL ignores other SUBTOTAL totals rows.
        $sheet->setCellValue(
            'B8',
            '=SUMPRODUCT(--(' . $reg . 'A2:A1048576<>""),--(' . $reg . 'A2:A1048576<>"TOTALS"))',
        );
        $sheet->setCellValue('B9', '=SUBTOTAL(9,' . $reg . 'J:J)');
        $sheet->setCellValue('B10', '=COUNTIF(' . $reg . 'C:C,"Paid")');
        $sheet->setCellValue('B11', '=SUMIF(' . $reg . 'C:C,"Paid",' . $reg . 'D:D)');
        $sheet->setCellValue('B12', '=COUNTIF(' . $reg . 'C:C,"Awaiting Payment (Pay Later)")');
        $sheet->setCellValue('B13', '=SUMIF(' . $reg . 'C:C,"Awaiting Payment (Pay Later)",' . $reg . 'E:E)');
        $sheet->setCellValue('B14', '=MAX(0,B8-B10-B12)');

        foreach ([8, 9, 10, 12, 14] as $r) {
            $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER);
        }
        $sheet->getStyle('B11')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet->getStyle('B13')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet->getStyle('A8:A14')->getFont()->setBold(true);
        $sheet->getStyle('C8:C14')->getFont()->setItalic(true)->getColor()->setRGB('64748B');

        $breakdownHeaderRow = 16;
        $this->styleHeader($sheet, "A{$breakdownHeaderRow}:F{$breakdownHeaderRow}");

        $firstDataRow = $breakdownHeaderRow + 1;
        $lastDataRow = $firstDataRow + max(0, count($this->breakdownRows) - 1);
        $actualTotalsRow = $breakdownHeaderRow + count($this->breakdownRows) + 1;
        if (count($this->breakdownRows) === 0) {
            $sheet->setCellValue("A{$firstDataRow}", 'No rows');
            $lastDataRow = $firstDataRow;
            $actualTotalsRow = $firstDataRow + 1;
        }

        $sheet->setCellValue("B{$actualTotalsRow}", "=SUM(B{$firstDataRow}:B{$lastDataRow})");
        $sheet->setCellValue("C{$actualTotalsRow}", "=SUM(C{$firstDataRow}:C{$lastDataRow})");
        $sheet->setCellValue("D{$actualTotalsRow}", "=SUM(D{$firstDataRow}:D{$lastDataRow})");
        $sheet->setCellValue("E{$actualTotalsRow}", "=SUM(E{$firstDataRow}:E{$lastDataRow})");
        $sheet->setCellValue("F{$actualTotalsRow}", "=SUM(F{$firstDataRow}:F{$lastDataRow})");
        $sheet->getStyle("A{$actualTotalsRow}:F{$actualTotalsRow}")->getFont()->setBold(true);
        $sheet
            ->getStyle("A{$actualTotalsRow}:F{$actualTotalsRow}")
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('F1F5F9');
        $sheet
            ->getStyle("A{$actualTotalsRow}:F{$actualTotalsRow}")
            ->getBorders()
            ->getTop()
            ->setBorderStyle(Border::BORDER_MEDIUM)
            ->getColor()
            ->setRGB('94A3B8');

        $endRow = $actualTotalsRow;
        $sheet
            ->getStyle("A{$breakdownHeaderRow}:F{$endRow}")
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()
            ->setRGB('E2E8F0');
        $sheet->getStyle("B{$firstDataRow}:C{$endRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER);
        $sheet
            ->getStyle("D{$firstDataRow}:F{$endRow}")
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        $sheet
            ->getStyle("B{$breakdownHeaderRow}:F{$endRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $sheet->setSelectedCell('A1');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /**
     * @return list<array{label:string,orders:int,delegates:int,gross:float,paid:float,due:float}>
     */
    private function buildBreakdown(): array
    {
        /** @var Collection<int, Order> $rows */
        $rows = $this->roster->query()->get();

        /** @var Collection<string, Collection<int, Order>> $grouped */
        $grouped = $rows->groupBy(function (Order $order): string {
            if ($this->roster->zoneId !== null) {
                $attendee = $order->attendees->first();
                $name = $attendee?->ticketType?->name;

                return is_string($name) && $name !== '' ? $name : 'Unspecified ticket type';
            }

            $name = $order->subdivision?->name;

            return is_string($name) && $name !== '' ? $name : 'No zone';
        });

        $list = [];
        foreach ($grouped->sortKeys() as $label => $group) {
            $gross = 0.0;
            $paidAmount = 0.0;
            $due = 0.0;
            $delegates = 0;

            foreach ($group as $order) {
                $amount = round((float) $order->gross_amount, 2);
                $gross += $amount;
                $delegates += (int) $order->attendees->count();
                if ($order->payment_status === OrderStatus::Paid) {
                    $paidAmount += $amount;
                } else {
                    $due += $amount;
                }
            }

            $list[] = [
                'label' => $label,
                'orders' => $group->count(),
                'delegates' => $delegates,
                'gross' => round($gross, 2),
                'paid' => round($paidAmount, 2),
                'due' => round($due, 2),
            ];
        }

        return $list;
    }

    private function safe(string $value): string
    {
        return RegistrationsSheet::safeText($value);
    }
}
