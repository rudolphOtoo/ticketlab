<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Concerns\StoresTextAsText;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The unpaid people workbook: one styled sheet with a frozen, filterable header and banded rows, matching the
 * attendee roster workbook. Text cells are stored as text so buyer-typed values cannot run as formulas.
 *
 * @implements WithMapping<Order>
 */
final class UnpaidPeopleExport implements
    Export,
    FromQuery,
    WithMapping,
    WithHeadings,
    WithTitle,
    WithStyles,
    WithColumnFormatting,
    ShouldAutoSize,
    WithCustomChunkSize,
    WithCustomValueBinder,
    WithEvents,
    WithProperties
{
    use StoresTextAsText;

    public const string TITLE = 'Unpaid People';

    private const int AMOUNT_COLUMN = 6;

    public function __construct(
        private readonly UnpaidPeopleRoster $roster,
    ) {}

    public function query(): Builder
    {
        // Chunks are paged with LIMIT/OFFSET, so the page's order (newest first) ends with the unique id.
        return $this->roster->query();
    }

    public function chunkSize(): int
    {
        return 500;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->roster->headings();
    }

    /**
     * @param Order $row
     *
     * @return list<string|int|float|null>
     */
    public function map($row): array
    {
        return array_values($this->roster->row($row));
    }

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return array<string, string>
     */
    public function properties(): array
    {
        return [
            'creator' => (string) config('app.name'),
            'title' => 'Unpaid People',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '18181B']],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $amount = Coordinate::stringFromColumnIndex(self::AMOUNT_COLUMN);

        return [$amount => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1];
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $lastRow = max(2, $sheet->getHighestRow());
                $lastColumnIndex = Coordinate::columnIndexFromString($lastColumn);

                $sheet->freezePane('A2');
                $sheet->setAutoFilter("A1:{$lastColumn}{$lastRow}");
                $sheet->getDefaultRowDimension()->setRowHeight(18);
                $sheet->getRowDimension(1)->setRowHeight(22);
                $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->getAlignment()->setVertical('top');
                $sheet->getStyle("A1:{$lastColumn}1")->getAlignment()->setWrapText(true);

                for ($column = 1; $column <= $lastColumnIndex; $column++) {
                    $letter = Coordinate::stringFromColumnIndex($column);
                    $dimension = $sheet->getColumnDimension($letter);
                    $dimension->setAutoSize(false);

                    $width = match ($column) {
                        1, 4 => 22,
                        2 => 28,
                        3, 8, 9 => 16,
                        5, 6 => 14,
                        default => 20,
                    };

                    $dimension->setWidth($width);
                }

                // One banding rule for the whole table instead of a style per row, so large lists stay light.
                $band = new Conditional()
                    ->setConditionType(Conditional::CONDITION_EXPRESSION)
                    ->addCondition('MOD(ROW(),2)=0');
                // Excel reads a conditional fill from its end colour; set both so every viewer agrees.
                $fill = $band->getStyle()->getFill()->setFillType(Fill::FILL_SOLID);
                $fill->getStartColor()->setRGB('F4F4F5');
                $fill->getEndColor()->setRGB('F4F4F5');
                $sheet->getStyle("A2:{$lastColumn}{$lastRow}")->setConditionalStyles([$band]);
            },
        ];
    }
}
