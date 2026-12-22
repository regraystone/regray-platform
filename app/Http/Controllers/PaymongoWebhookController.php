<?php

namespace App\Http\Controllers;

use App\Jobs\HandlePaymongoEvent;
use App\Models\PaymongoWebhookEvent;
use App\Services\PaymongoClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** PayMongo's messages. Each is kept once and handled by the queue, so PayMongo gets its answer at once. */
class PaymongoWebhookController extends Controller
{
    public function __invoke(Request $request, PaymongoClient $paymongo): JsonResponse
    {
        $payload = (array) json_decode($request->getContent(), true);
        $id = data_get($payload, 'data.id');
        $type = data_get($payload, 'data.attributes.type');

        // A test message never counts as real money, or the other way around.
        if (is_string($id) && in_array($type, HandlePaymongoEvent::TYPES, true) && (bool) data_get($payload, 'data.attributes.livemode') === $paymongo->isLive()) {
            $event = PaymongoWebhookEvent::query()->createOrFirst(['event_id' => $id], ['type' => $type, 'payload' => $payload]);

            if ($event->wasRecentlyCreated) {
                HandlePaymongoEvent::dispatch($event->id);
            }
        }

        return response()->json(['received' => true]);
    }
}
