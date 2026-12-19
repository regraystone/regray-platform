<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/**
 * An action that cannot be done any more, such as claiming a lead someone
 * else just claimed. The user goes back to the page, now up to date, with the
 * message.
 */
class ActionBlocked extends RuntimeException implements ShouldntReport
{
    public function render(Request $request): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back(303);
    }
}
