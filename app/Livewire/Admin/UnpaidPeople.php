<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Exports\UnpaidPeopleExport;
use App\Exports\UnpaidPeopleRoster;
use App\Models\Order;
use App\Models\User;
use App\Support\CsvWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.admin')]
#[Title('Unpaid People')]
class UnpaidPeople extends Component
{
    use WithPagination;

    public string $search = '';

    #[Locked]
    public int $perPage = 15;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    private function actor(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Order>
     */
    private function buildQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $actor = $this->actor();

        $query = Order::query()
            ->where('organization_id', $actor?->organization_id)
            ->where('payment_status', OrderStatus::AwaitingPayment->value)
            ->with('subdivision')
            ->withCount('attendees');

        $subdivisionId = $actor?->subdivision_id;

        if ($subdivisionId !== null) {
            $query->where('subdivision_id', $subdivisionId);
        }

        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(static function ($q) use ($term): void {
                $q
                    ->where('customer_name', 'like', $term)
                    ->orWhere('customer_email', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)
                    ->orWhere('reference', 'like', $term);
            });
        }

        // Newest first, with the unique id as tie-break so export chunks never repeat or skip a row.
        return $query->latest('created_at')->orderByDesc('id');
    }

    private function roster(): UnpaidPeopleRoster
    {
        $user = auth()->user();
        $zoneColumn = $user instanceof User ? $user->zoneLabel() : 'Zone';

        return new UnpaidPeopleRoster($this->buildQuery(), $zoneColumn);
    }

    public function exportCsv(): StreamedResponse
    {
        $roster = $this->roster();
        $fileName = 'unpaid_people_' . now()->format('Y_m_d_His') . '.csv';

        return response()->streamDownload(
            static function () use ($roster): void {
                $writer = CsvWriter::toOutput();

                $roster->query()->chunk(500, static function ($orders) use ($writer, $roster): void {
                    foreach ($orders as $order) {
                        $writer->addRow($roster->row($order));
                    }
                });

                $writer->close();
            },
            $fileName,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ],
        );
    }

    public function exportExcel(): BinaryFileResponse
    {
        $fileName = 'unpaid_people_' . now()->format('Y_m_d_His') . '.xlsx';

        return Excel::download(new UnpaidPeopleExport($this->roster()), $fileName, \Maatwebsite\Excel\Excel::XLSX, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function render(): View
    {
        $orders = $this->buildQuery()->paginate($this->perPage);
        $subdivisionId = $this->actor()?->subdivision_id;

        $totalUnpaid = (float) Order::query()
            ->where('organization_id', $this->actor()?->organization_id)
            ->where('payment_status', OrderStatus::AwaitingPayment->value)
            ->when($subdivisionId !== null, static fn($q) => $q->where('subdivision_id', $subdivisionId))
            ->sum('gross_amount');

        $unpaidCount = (int) Order::query()
            ->where('organization_id', $this->actor()?->organization_id)
            ->where('payment_status', OrderStatus::AwaitingPayment->value)
            ->when($subdivisionId !== null, static fn($q) => $q->where('subdivision_id', $subdivisionId))
            ->count();

        return view('livewire.admin.unpaid-people', [
            'orders' => $orders,
            'totalUnpaid' => $totalUnpaid,
            'unpaidCount' => $unpaidCount,
            'zoneLabel' => $this->actor()?->zoneLabel() ?? 'Zone',
        ]);
    }
}
