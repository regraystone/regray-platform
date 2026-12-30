<?php

namespace App\Services;

use App\Exceptions\PaymongoException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The calls Regray makes to PayMongo. Amounts are in centavos. */
class PaymongoClient
{
    /** Live keys move real money. */
    public function isLive(): bool
    {
        return str_starts_with((string) config('services.paymongo.secret_key'), 'sk_live_');
    }

    /**
     * Opens a payment page at PayMongo. The key makes a repeated call return
     * the page of the first one.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function createCheckout(array $attributes, string $key): array
    {
        return $this->data($this->send(fn (): Response => $this->http()
            ->withHeaders(['Idempotency-Key' => $key])
            ->post('checkout_sessions', ['data' => ['attributes' => $attributes]])));
    }

    /** @return array<string, mixed> */
    public function checkout(string $id): array
    {
        return $this->find("checkout_sessions/{$id}");
    }

    /** Closes a payment page. False when it was paid, is being paid or is closed already. */
    public function expireCheckout(string $id): bool
    {
        try {
            $this->send(fn (): Response => $this->http()->post('checkout_sessions/'.rawurlencode($id).'/expire'));

            return true;
        } catch (PaymongoException $exception) {
            return $exception->isRefusal() && ! in_array($exception->getCode(), [401, 429], true) ? false : throw $exception;
        }
    }

    /**
     * Sends money back to the card or e-wallet it came from.
     *
     * @return array<string, mixed>
     */
    public function createRefund(string $paymentId, int $amount, string $notes, string $key): array
    {
        return $this->data($this->send(fn (): Response => $this->http()
            ->withHeaders(['Idempotency-Key' => $key])
            ->post('refunds', ['data' => ['attributes' => [
                'amount' => $amount,
                'payment_id' => $paymentId,
                'reason' => 'requested_by_customer',
                'notes' => $notes,
            ]]])));
    }

    /** @return array<string, mixed> */
    public function refund(string $id): array
    {
        return $this->find("refunds/{$id}");
    }

    /** @return array<string, mixed> */
    public function payment(string $id): array
    {
        return $this->find("payments/{$id}");
    }

    /**
     * Tells PayMongo where to send its messages. Its secret is shown only now.
     *
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function createWebhook(string $url, array $events): array
    {
        return $this->data($this->send(fn (): Response => $this->http()
            ->post('webhooks', ['data' => ['attributes' => ['url' => $url, 'events' => $events]]])));
    }

    /** Whether PayMongo is told to send its messages to this app. */
    public function sendsMessages(): bool
    {
        $webhooks = (array) $this->send(fn (): Response => $this->http()->get('webhooks'))->json('data', []);

        return collect($webhooks)->contains(fn (mixed $webhook): bool => data_get($webhook, 'attributes.status') === 'enabled'
            && str_ends_with((string) data_get($webhook, 'attributes.url'), route('webhooks.paymongo', absolute: false)));
    }

    /** @return array<string, mixed> */
    private function find(string $path): array
    {
        return $this->data($this->send(fn (): Response => $this->http()
            ->retry(2, 300, fn (Throwable $exception): bool => $exception instanceof ConnectionException, throw: false)
            ->get($path)));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.paymongo.url'), '/').'/v1')
            ->withBasicAuth((string) config('services.paymongo.secret_key'), '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /** @param  Closure(): Response  $call */
    private function send(Closure $call): Response
    {
        if (blank(config('services.paymongo.secret_key'))) {
            throw new PaymongoException('PayMongo is not set up yet.', 400);
        }

        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new PaymongoException('PayMongo could not be reached.');
        }

        if ($response->successful()) {
            return $response;
        }

        $detail = collect((array) $response->json('errors', []))
            ->map(fn (mixed $error): string => is_array($error) ? (string) ($error['detail'] ?? $error['code'] ?? '') : '')
            ->filter()
            ->implode(' ');

        throw new PaymongoException($detail === '' ? "PayMongo answered {$response->status()}." : $detail, $response->status());
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $data = $response->json('data');

        return is_array($data) && isset($data['id']) ? $data : throw new PaymongoException('PayMongo answered without the object.');
    }
}
