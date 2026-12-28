<?php

namespace App\Http\Controllers\Supply;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Services\MaterialReleaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** What comes back from a cancelled order once its refund is paid. */
class ReturnController extends Controller
{
    /** Notifications sent before the returns moved to the order's own page still link here. */
    public function show(Inquiry $inquiry): RedirectResponse
    {
        return to_route('supply.releases.show', $inquiry);
    }

    public function store(Request $request, Inquiry $inquiry, MaterialReleaseService $release): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        $data = $request->validate([
            'stone' => ['array'],
            'stone.*.inquiry_item_id' => ['required', 'integer'],
            'stone.*.stock_item_id' => ['required', 'integer'],
            'stone.*.back' => ['required', 'numeric', 'min:0'],
            'stone.*.damaged' => ['required', 'numeric', 'min:0'],
            'supplies' => ['array'],
            'supplies.*' => ['numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['stone.*.back.*' => 'Enter how much came back.', 'stone.*.damaged.*' => 'Enter how much is damaged.', 'supplies.*' => 'Enter how many came back.']);

        $stone = array_map(fn (array $row): array => [
            'inquiry_item_id' => (int) $row['inquiry_item_id'],
            'stock_item_id' => (int) $row['stock_item_id'],
            'back' => (float) $row['back'],
            'damaged' => (float) $row['damaged'],
        ], array_values($data['stone'] ?? []));
        $supplies = [];

        foreach ($data['supplies'] ?? [] as $id => $quantity) {
            $supplies[(int) $id] = (float) $quantity;
        }

        $note = trim((string) ($data['note'] ?? ''));
        $release->confirmReturns($inquiry, $request->user(), $stone, $supplies, $note === '' ? null : $note);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Returns saved. {$inquiry->reference} moved to Cancelled."]);

        return to_route('supply.releases');
    }
}
