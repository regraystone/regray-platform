<?php

namespace App\Http\Middleware;

use App\Services\PaymongoClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets in only what PayMongo signed with the webhook's secret. Its header is
 * "t=<time>,te=<test signature>,li=<live signature>", signed over
 * "<time>.<body>".
 */
class VerifyPaymongoSignature
{
    public function __construct(private readonly PaymongoClient $paymongo) {}

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.paymongo.webhook_secret');
        abort_if($secret === '', 404);

        $parts = [];

        foreach (explode(',', (string) $request->header('Paymongo-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $expected = hash_hmac('sha256', ($parts['t'] ?? '').'.'.$request->getContent(), $secret);
        abort_unless(hash_equals($expected, $parts[$this->paymongo->isLive() ? 'li' : 'te'] ?? ''), 403);

        return $next($request);
    }
}
