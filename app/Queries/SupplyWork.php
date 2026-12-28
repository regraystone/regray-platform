<?php

namespace App\Queries;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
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
        where p.inquiry_id = inquiries.id and greatest(0, ps.quantity - ps.came_back) > (select '.StockLevels::RELEASED.' from stock_movements m where m.project_supply_id = ps.id))';

    /** A supply that is out but no longer needed, or not as much. */
    private const string SUPPLY_BACK = 'exists (select 1 from project_supplies ps join inquiry_projects p on p.id = ps.inquiry_project_id
        where p.inquiry_id = inquiries.id and greatest(0, ps.quantity - ps.came_back) < (select '.StockLevels::RELEASED.' from stock_movements m where m.project_supply_id = ps.id))';

    /** A stone released to the order. */
    private const string STONE_OUT = 'exists (select 1 from inquiry_items i join inquiry_projects p on p.id = i.inquiry_project_id
        where p.inquiry_id = inquiries.id and (select '.StockLevels::RELEASED.' from stock_movements m where m.inquiry_item_id = i.id) > 0)';

    /** A stone held for the order and not released. */
    private const string STONE_HELD = 'exists (select 1 from inquiry_items i join inquiry_projects p on p.id = i.inquiry_project_id
        where p.inquiry_id = inquiries.id and (select '.StockLevels::RESERVED.' from stock_movements m where m.inquiry_item_id = i.id) > 0)';

    /** A stone that broke after it was released to the order. */
    private const string STONE_BROKE = "exists (select 1 from stock_movements m join inquiry_items i on i.id = m.inquiry_item_id join inquiry_projects p on p.id = i.inquiry_project_id
        where p.inquiry_id = inquiries.id and m.type = 'damaged')";

    /** Where an order waits or ended, so nothing goes out. */
    private const array STOPPED = [InquiryStatus::OnHold, InquiryStatus::ForRefund, InquiryStatus::Cancelled];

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
        return $this->pastRelease()->whereRaw(self::SUPPLY_LEFT);
    }

    /**
     * Orders past material release with stone to go out: a replacement for one
     * that broke, a preorder that arrived after, or stone they need with none
     * held and none on its way.
     *
     * @return Builder<Inquiry>
     */
    public function stoneLeft(): Builder
    {
        // Only damage or a revision makes an order need stone again. shortcut: these are checked one by one, move it to SQL when many orders have them.
        $short = $this->pastRelease()
            ->where(fn (Builder $any) => $any->has('quotations', '>', 1)->orWhereRaw(self::STONE_BROKE))
            ->with(MaterialReleaseService::LOAD)->get()
            ->filter(fn (Inquiry $inquiry): bool => MaterialReleaseService::lines($inquiry)->contains(fn (array $row): bool => $row['kind'] !== 'furniture'
                && $row['waiting']->isEmpty() && $row['need'] - $row['released'] > 0.001))->pluck('id');

        return $this->pastRelease()->where(fn (Builder $any) => $any->whereRaw(self::STONE_HELD)->orWhereIn('id', $short));
    }

    /**
     * Orders with released materials they need no more, which come back to the inventory.
     *
     * @return Builder<Inquiry>
     */
    public function toTakeBack(): Builder
    {
        // Only a revision makes released stone extra. shortcut: these are checked one by one, move it to SQL when many orders have revisions.
        $stone = $this->pastRelease()->whereRaw(self::STONE_OUT)->has('quotations', '>', 1)->with(MaterialReleaseService::LOAD)->get()
            ->filter(fn (Inquiry $inquiry): bool => MaterialReleaseService::extraStone($inquiry) !== [])->pluck('id');

        return $this->pastRelease()->where(fn (Builder $any) => $any->whereRaw(self::SUPPLY_BACK)->orWhereIn('id', $stone));
    }

    /**
     * Open orders that went past material release.
     *
     * @return Builder<Inquiry>
     */
    private function pastRelease(): Builder
    {
        return $this->reached()->whereNotIn('status', [InquiryStatus::PreparingMaterials, InquiryStatus::Sourcing, InquiryStatus::Completed, ...self::STOPPED]);
    }

    /**
     * Orders with a preorder that has not arrived. One can arrive before its order reaches material release.
     *
     * @return Builder<Inquiry>
     */
    public function onPreorder(): Builder
    {
        return Inquiry::query()->whereHas('projects.items.preorders', fn (Builder $preorder) => $preorder->whereIn('id', $this->waitingPreorders()->select('id')));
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
     * Preorders of open orders that have not arrived. Furniture once could be one, and nothing of it arrives now.
     *
     * @return Builder<Preorder>
     */
    public function waitingPreorders(): Builder
    {
        return Preorder::query()->whereNull('arrived_at')
            ->whereHas('inquiryItem.product', fn (Builder $product) => $product->where('type', ProductType::Stone))
            ->whereHas('inquiryItem.project.inquiry', fn (Builder $inquiry) => $inquiry->whereNotIn('status', [InquiryStatus::Cancelled, InquiryStatus::ForRefund, InquiryStatus::Completed]));
    }

    /**
     * Every order with something for Supply Operations to do.
     *
     * @return Builder<Inquiry>
     */
    public function waiting(): Builder
    {
        return Inquiry::query()->where(fn (Builder $any) => $any
            ->whereIn('id', $this->toRelease()->select('id'))
            ->orWhereIn('id', $this->stoneLeft()->select('id'))
            ->orWhereIn('id', $this->suppliesLeft()->select('id'))
            ->orWhereIn('id', $this->toTakeBack()->select('id'))
            ->orWhereIn('id', $this->returns()->select('id'))
            ->orWhereIn('id', $this->onPreorder()->whereHas('statusHistory', fn (Builder $row) => $row->where('status', InquiryStatus::PreparingMaterials))->select('id')));
    }

    /** @return array{release: int, inbox: int} */
    public function counts(User $user): array
    {
        return [
            'release' => $this->waiting()->count(),
            'inbox' => $this->unread->total($user),
        ];
    }
}
