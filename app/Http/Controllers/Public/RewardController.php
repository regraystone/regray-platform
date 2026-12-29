<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Presenters\LoyaltyPresenter;
use App\Models\LoyaltyBenefit;
use App\Models\LoyaltyTier;
use App\Support\Settings;
use Inertia\Inertia;
use Inertia\Response;

/** The Rewards page, with the tiers, benefits and rules the Administrator keeps. */
class RewardController extends Controller
{
    public function __invoke(Settings $settings): Response
    {
        $tiers = LoyaltyTier::query()->current()->get();

        return Inertia::render('public/rewards', [
            'pointValue' => $settings->pointValue(),
            'tiers' => $tiers->map(fn (LoyaltyTier $tier): array => ['name' => $tier->name, 'from' => (float) $tier->lifetime_from, 'rate' => LoyaltyPresenter::rate($tier->rate)]),
            // Each with the place of its first tier in the list.
            'benefits' => LoyaltyBenefit::query()->whereNull('archived_at')->where('is_active', true)->orderBy('id')->get()
                ->map(fn (LoyaltyBenefit $benefit): array => ['name' => $benefit->name, 'from' => (int) $tiers->search(fn (LoyaltyTier $tier): bool => $tier->id === $benefit->loyalty_tier_id)])
                ->sortBy('from')->values(),
        ]);
    }
}
