<?php

namespace Database\Seeders;

use App\Enums\LegalDocumentType;
use App\Enums\Role;
use App\Models\EmailPreference;
use App\Models\LegalDocument;
use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Staff to try the system with, all with the password "password". Never run
 * in production, where the Administrator creates the real accounts.
 */
class StaffSeeder extends Seeder
{
    public const array STAFF = [
        ['Bea Navarro', 'marketing@example.com', Role::Marketing],
        ['Nina Valdez', 'marketing2@example.com', Role::Marketing],
        ['Paolo Santiago', 'sales@example.com', Role::Sales],
        ['Kim Abad', 'sales2@example.com', Role::Sales],
        ['Dino Reyes', 'sales3@example.com', Role::Sales],
        ['Lea Gomez', 'draftsman@example.com', Role::Draftsman],
        ['Marlon Cruz', 'draftsman2@example.com', Role::Draftsman],
        ['Rafael Lim', 'owner@example.com', Role::Owner],
        ['Carla Mendoza', 'accounting@example.com', Role::Accounting],
        ['Tess Aquino', 'records@example.com', Role::RecordsCoordinator],
        ['Dennis Ocampo', 'operations@example.com', Role::OperationsCoordinator],
        ['Joy Ramirez', 'installation@example.com', Role::InstallationCoordinator],
        ['Mario Pascual', 'supply@example.com', Role::SupplyOperations],
        ['Arnel Castro', 'project@example.com', Role::ProjectCoordinator],
        ['Andrea Villanueva', 'admin@example.com', Role::Administrator],
    ];

    public function run(): void
    {
        $terms = LegalDocument::current(LegalDocumentType::Terms);

        foreach (self::STAFF as [$name, $email, $role]) {
            $user = User::query()->firstWhere('email', $email)
                ?? User::factory()->create(['name' => $name, 'email' => $email]);

            $user->syncRoles([$role->value]);

            // example.com takes no mail, so their email switch starts off.
            if (! $user->emailPreferences()->exists()) {
                $user->emailPreferences()->create([
                    'is_on' => false,
                    'source' => EmailPreference::SOURCE_REGISTRATION,
                    'changed_at' => now(),
                ]);
            }

            if ($terms !== null && ! $user->hasAcceptedTerms($terms)) {
                TermsAcceptance::create([
                    'user_id' => $user->id,
                    'legal_document_id' => $terms->id,
                    'source' => TermsAcceptance::SOURCE_REGISTRATION,
                    'accepted_at' => now(),
                ]);
            }
        }
    }
}
