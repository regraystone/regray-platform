<?php

namespace App\Http\Middleware;

use App\Enums\LegalDocumentType;
use App\Models\LegalDocument;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the Terms change, a signed-in user agrees to the new version before
 * using their account again ("We updated our Terms"). The website itself
 * stays open to them.
 */
class EnsureCurrentTermsAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        if ($user !== null && $terms !== null && ! $user->hasAcceptedTerms($terms)) {
            return $request->expectsJson()
                ? abort(403, 'Agree to the updated Terms & Conditions first.')
                : redirect()->guest(route('terms.update'));
        }

        return $next($request);
    }
}
