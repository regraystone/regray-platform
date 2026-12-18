<?php

namespace App\Http\Presenters;

use App\Enums\LegalDocumentType;
use App\Models\LegalDocument;

/** Legal documents as the pages show them. */
class LegalPresenter
{
    /**
     * The Terms in force, for the dialog beside an "I agree" box.
     *
     * @return array{id: int, title: string, version: int, updated_at: string|null, body: string, changes: string|null}|null
     */
    public static function currentTerms(): ?array
    {
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        return $terms === null ? null : self::document($terms);
    }

    /**
     * @return array{id: int, title: string, version: int, updated_at: string|null, body: string, changes: string|null}
     */
    public static function document(LegalDocument $document): array
    {
        return [
            'id' => $document->id,
            'title' => $document->type->title(),
            'version' => $document->version,
            'updated_at' => $document->published_at?->timezone('Asia/Manila')->format('j F Y'),
            'body' => $document->body,
            'changes' => $document->changes,
        ];
    }
}
