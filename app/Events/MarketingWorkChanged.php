<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells open Marketing pages that unclaimed work came in or was claimed, so
 * they load it again. It carries no details. If Reverb is down, the pages
 * catch up on their own a little later.
 */
class MarketingWorkChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('marketing');
    }

    public function broadcastAs(): string
    {
        return 'work.changed';
    }
}
