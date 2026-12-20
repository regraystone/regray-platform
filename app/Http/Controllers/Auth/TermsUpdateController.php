<?php

namespace App\Http\Controllers\Auth;

use App\Enums\LegalDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LegalPresenter;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "We updated our Terms": a signed-in user who has not agreed to the version
 * in force reads what changed and agrees before using their account again.
 */
class TermsUpdateController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $terms = LegalDocument::current(LegalDocumentType::Terms);
        $user = $request->user();

        if ($terms === null || $user === null || $user->hasAcceptedTerms($terms)) {
            return redirect()->intended(route('dashboard'));
        }

        return Inertia::render('auth/terms-update', [
            'terms' => LegalPresenter::document($terms),
            // Someone who agreed to an older version sees what changed;
            // someone who never agreed (an account moved over) sees the Terms.
            'agreedBefore' => $user->termsAcceptances()->exists(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $terms = LegalDocument::current(LegalDocumentType::Terms);
        $user = $request->user();

        if ($terms === null || $user === null || $user->hasAcceptedTerms($terms)) {
            return redirect()->intended(route('dashboard'));
        }

        $request->validate(['terms' => ['accepted']], [
            'terms.accepted' => 'Please agree to the Terms & Conditions to continue.',
        ]);

        DB::transaction(function () use ($user, $terms, $request, $audit): void {
            $acceptance = TermsAcceptance::create([
                'user_id' => $user->id,
                'legal_document_id' => $terms->id,
                'source' => TermsAcceptance::SOURCE_TERMS_UPDATE,
                'ip_address' => $request->ip(),
                'accepted_at' => Date::now(),
            ]);
            $audit->record($user, 'account.terms_accepted', $acceptance);
        });

        return redirect()->intended(route('dashboard'));
    }
}
