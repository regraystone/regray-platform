<?php

namespace Database\Seeders;

use App\Enums\LegalDocumentType;
use App\Models\LegalDocument;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * The first published version of each legal page, from
 * database/seeders/data/legal/. A published version is never changed, so a
 * type that already has one is left as it is.
 */
class LegalDocumentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LegalDocumentType::cases() as $type) {
            if (LegalDocument::query()->where('type', $type)->exists()) {
                continue;
            }

            LegalDocument::query()->create([
                'type' => $type,
                'version' => 1,
                'body' => file_get_contents(database_path("seeders/data/legal/{$type->value}.md")),
                'published_at' => Carbon::parse('2026-12-14 00:00:00', 'Asia/Manila'),
            ]);
        }
    }
}
