<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Preorder;
use App\Models\User;
use App\Services\MaterialReleaseService;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;

/** What Supply Operations works on: materials to release, supplies the installers added later, preorders and returns. */
class SupplyWork
{
    /** When the order reached material release. */
    public const string READY_AT = "(select max(h.changed_at) from inquiry_status_history h where h.inquiry_id = inquiries.id and h.status = 'preparing_materials')";

    /** A supply on the installers' list that is not all released. */
    private const string SUPPLY_LEFT = 'exists (select 1 from project_supplies ps join inquiry_projects p on p.id = ps.inquiry_project_id
        where p.inquiry_id = inquiries.id and ps.quantity > (select '.StockLevels::RELEASED.' from stock_movements m where m.project_supply_id = ps.id))';

    public function __construct(private readonly UnreadChats $unread) {}

    /**
     * Orders at material release, the longest waiting first.
     *
     * @return Builder<Inquiry>
     */
    public function toRelease(): Builder
    {
        return Inquiry::query()->whereIn('status', [InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing]);
    }

    /**
     * Orders past material release whose installers asked for more supplies.
     *
     * @return Builder<Inquiry>
     */
    public function suppliesLeft(): Builder
    {
        return Inquiry::query()
            ->whereNotIn('status', [InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing, InquiryStatus::Completed, InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::OnHold])
            ->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::PreparingMaterials))
            ->whereRaw(self::SUPPLY_LEFT);
    }

    /**
     * Cancelled orders whose refund is paid and whose released materials wait to be checked.
     *
     * @return Builder<Inquiry>
     */
    public function returns(): Builder
    {
        $ids = Inquiry::query()->where('status', InquiryStatus::ForRefund)->get()
            ->filter(fn (Inquiry $inquiry): bool => MaterialReleaseService::returnsWaiting($inquiry))
            ->pluck('id');

        return Inquiry::query()->whereKey($ids);
    }

    /**
     * Every order that reached material release.
     *
     * @return Builder<Inquiry>
     */
    public function reached(): Builder
    {
        return Inquiry::query()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::PreparingMaterials));
    }

    /**
     * Preorders of open orders that have not arrived.
     *
     * @return Builder<Preorder>
     */
    public function waitingPreorders(): Builder
    {
        return Preorder::query()->whereNull('arrived_at')
            ->whereHas('inquiryItem.project.inquiry', fn (Builder $inquiry) => $inquiry->whereNotIn('status', [InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::Completed]));
    }

    /** @return array{release: int, preorders: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'release' => $this->toRelease()->count() + $this->suppliesLeft()->count() + $this->returns()->count(),
            'preorders' => $this->waitingPreorders()->where(fn (Builder $query) => $query->whereNull('ordered_at')->orWhere('expected_at', '<', today()->toDateString()))->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
