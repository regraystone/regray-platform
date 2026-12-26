<?php

namespace Database\Seeders;

use App\Enums\LegalDocumentType;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            PhAddressSeeder::class,
            CatalogSeeder::class,
            ServiceSeeder::class,
            QuestionSeeder::class,
            QuotationTermSeeder::class,
            HolidaySeeder::class,
            LegalDocumentSeeder::class,
        ]);

        if (app()->isProduction()) {
            return;
        }

        $user = User::query()->firstWhere('email', 'test@example.com') ?? User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Agreed to the Terms in force, so signing in goes straight to the account.
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        if ($terms !== null && ! $user->hasAcceptedTerms($terms)) {
            TermsAcceptance::create([
                'user_id' => $user->id,
                'legal_document_id' => $terms->id,
                'source' => TermsAcceptance::SOURCE_REGISTRATION,
                'accepted_at' => now(),
            ]);
        }

        $this->call(StaffSeeder::class);

        // The sample leads, inquiries, chats, payments, order checks, job orders, installers, stock and schedules. This runs the demo data of Marketing, Sales, Accounting, Records, Operations, Installation and Supply too.
        if (app()->isLocal()) {
            $this->call(ProjectDemoSeeder::class);
        }
    }
}
