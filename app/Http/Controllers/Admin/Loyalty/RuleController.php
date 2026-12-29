<?php

namespace App\Http\Controllers\Admin\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\LoyaltyTier;
use App\Services\Loyalty;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What a point is worth, and when it is used. */
class RuleController extends Controller
{
    public function index(Settings $settings): Response
    {
        $first = LoyaltyTier::query()->current()->firstOrFail();

        return Inertia::render('admin/loyalty/rules', [
            'rules' => LoyaltyPresenter::rules($settings),
            'first' => ['name' => $first->name, 'rate' => (float) $first->rate],
        ]);
    }

    public function update(Request $request, Loyalty $loyalty): RedirectResponse
    {
        $data = $request->validate([
            'value' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000'],
            'minimum' => ['required', 'integer', 'min:1', 'max:10000000'],
        ], [
            'value.*' => 'Enter an amount from ₱0.01 to ₱1,000, with 2 decimals at most.',
            'minimum.*' => 'Enter a whole number of points, 1 or more.',
        ], ['value' => 'worth of a point', 'minimum' => 'fewest points']);

        $isChanged = $loyalty->saveRules($request->user(), (float) $data['value'], (int) $data['minimum']);
        Inertia::flash('toast', ['type' => $isChanged ? 'success' : 'info', 'message' => $isChanged ? 'Points rules saved.' : 'Nothing changed.']);

        return back(303);
    }
}
