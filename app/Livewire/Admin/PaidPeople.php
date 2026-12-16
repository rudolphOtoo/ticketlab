<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Paid People')]
class PaidPeople extends Component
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
            ->where('payment_status', OrderStatus::Paid->value)
            ->with('subdivision')
            ->withCount('attendees');

        if ($actor?->subdivision_id !== null) {
            $query->where('subdivision_id', $actor->subdivision_id);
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

        return $query->latest('paid_at');
    }

    public function render(): View
    {
        $orders = $this->buildQuery()->paginate($this->perPage);

        $totalPaid = (float) Order::query()
            ->where('organization_id', $this->actor()?->organization_id)
            ->where('payment_status', OrderStatus::Paid->value)
            ->when($this->actor()?->subdivision_id !== null, static fn($q, $subId) => $q->where(
                'subdivision_id',
                $subId,
            ))
            ->sum('gross_amount');

        $paidCount = (int) Order::query()
            ->where('organization_id', $this->actor()?->organization_id)
            ->where('payment_status', OrderStatus::Paid->value)
            ->when($this->actor()?->subdivision_id !== null, static fn($q, $subId) => $q->where(
                'subdivision_id',
                $subId,
            ))
            ->count();

        return view('livewire.admin.paid-people', [
            'orders' => $orders,
            'totalPaid' => $totalPaid,
            'paidCount' => $paidCount,
            'zoneLabel' => $this->actor()?->zoneLabel() ?? 'Zone',
        ]);
    }
}
