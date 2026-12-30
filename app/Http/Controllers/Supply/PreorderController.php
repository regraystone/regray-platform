<?php

namespace App\Http\Controllers\Supply;

use App\Http\Controllers\Controller;
use App\Models\Preorder;
use App\Services\MaterialReleaseService;
use App\Support\SlabSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Stone ordered outside the system. Their arrival is recorded on their order in Material release. */
class PreorderController extends Controller
{
    public function date(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $data = $request->validate([
            'expected_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'expected_at.required' => 'Pick the new date.',
            'expected_at.after_or_equal' => 'Pick today or a later date.',
            'reason.required' => 'Say why the date changed. Sales and the client read it.',
        ]);

        $release->changeDate($preorder, $request->user(), $data['expected_at'], trim($data['reason']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'New date saved. Sales and the client were told.']);

        return ReleaseController::stay($preorder->inquiryItem->project->inquiry);
    }

    public function arrived(Request $request, Preorder $preorder, MaterialReleaseService $release): RedirectResponse
    {
        $data = $request->validate([
            'width' => ['nullable', 'numeric', 'gt:0', 'max:99'],
            'length' => ['nullable', 'numeric', 'gt:0', 'max:99'],
            'thickness' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'count' => ['nullable', 'integer', 'min:1'],
        ], ['count.*' => 'Enter how many arrived.']);

        // Stone counted by its unit has no size. The service asks for one that is missing.
        if (isset($data['width'], $data['length'], $data['thickness'])) {
            $item = $preorder->inquiryItem;
            SlabSizes::check($data, [...($item->sizeInMetres() ?? ['width' => 0, 'length' => 0]), 'thickness' => $item->thicknessMm()]);
        }

        $release->arrived($preorder, $request->user(), $data, isset($data['count']) ? (int) $data['count'] : null);
        $name = $preorder->inquiryItem->product->name;
        Inertia::flash('toast', ['type' => 'success', 'message' => $preorder->refresh()->arrived_at === null
            ? "{$data['count']} of {$name} arrived and held for its order. The rest still waits."
            : "{$name} arrived and is held for its order."]);

        return ReleaseController::stay($preorder->inquiryItem->project->inquiry);
    }
}
