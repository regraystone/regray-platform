<?php

namespace App\Http\Controllers\Public;

use App\Enums\LegalDocumentType;
use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Terms, the Privacy Policy and the Return & Refund Policy, each at the
 * version in force.
 */
class LegalPageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $type = LegalDocumentType::from($request->route()->defaults['type']);
        $document = LegalDocument::current($type);

        abort_if($document === null, 404);

        return Inertia::render('public/legal', [
            'document' => [
                'type' => $type->value,
                'title' => $type->title(),
                'version' => $document->version,
                'updated_at' => $document->published_at->timezone('Asia/Manila')->format('j F Y'),
                'body' => $document->body,
            ],
        ]);
    }
}
