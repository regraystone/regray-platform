<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Models\Inquiry;
use App\Models\InquiryProject;
use App\Models\Installer;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * The Installation Coordinator's demo data, on top of the Operations demo:
 * the installers, the supplies Supply Operations would keep, installers on
 * the orders already past that step, an order waiting for its installers and
 * one half assigned. Never run in production.
 */
class InstallationDemoSeeder extends OperationsDemoSeeder
{
    private const array INSTALLERS = [
        ['Ramon Cruz', '09175550181', true],
        ['Jun Dela Peña', '09175550182', true],
        ['Edwin Salazar', '09175550183', true],
        ['Nestor Bautista', '09175550184', true],
        ['Rico Manalo', '09175550185', true],
        ['Allan Torres', '09175550186', true],
        ['Ben Lazaro', '09175550187', false],
        ['Victor Tan', '09175550188', false],
    ];

    /** Supply Operations adds these on the Inventory page, once it is built. */
    private const array SUPPLIES = [
        'Stone adhesive, 20 kg bag',
        'Floor tile adhesive, 25 kg bag',
        'Portland cement, 40 kg bag',
        'Grout, warm gray, 5 kg bag',
        'Clear silicone, 300 ml tube',
        'Tile spacers, 2 mm, pack of 100',
        'Stone sealer, 1 liter',
        'Wet saw (tool, comes back)',
    ];

    private User $joy;

    private InstallerService $installers;

    public function run(): void
    {
        parent::run();
        $this->joy = User::query()->where('email', 'installation@example.com')->firstOrFail();
        $this->installers = app(InstallerService::class);

        $this->people();
        $this->supplies();
        $this->assignThoseMovedOn();

        if ($this->isNew('Noel Garcia')) {
            $this->waiting();
        }
    }

    private function people(): void
    {
        foreach (self::INSTALLERS as [$name, $phone, $isActive]) {
            Installer::query()->firstOrCreate(['name' => $name], ['phone' => $phone, 'is_active' => $isActive]);
        }
    }

    private function supplies(): void
    {
        foreach (self::SUPPLIES as $index => $name) {
            Product::query()->firstOrCreate(['slug' => Str::slug($name)], [
                'type' => ProductType::Supply,
                'name' => $name,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * The demo moved some orders past their installers, so each installed one
     * gets them, assigned a day after its job order went out.
     */
    private function assignThoseMovedOn(): void
    {
        $inquiries = Inquiry::query()
            ->whereNotIn('status', [InquiryStatus::ForJobOrder, InquiryStatus::AssigningInstallers, InquiryStatus::Cancelled, InquiryStatus::ForRefund])
            ->whereHas('jobOrder', fn ($jobOrder) => $jobOrder->whereNotNull('issued_at'))
            ->whereDoesntHave('projects.assignments')
            ->with(['jobOrder', ...InstallerService::LOAD])
            ->orderBy('id')
            ->get();
        $crew = Installer::query()->active()->orderBy('id')->get();
        $turn = 0;

        foreach ($inquiries as $inquiry) {
            $projects = InstallerService::projects($inquiry);

            if ($projects->isEmpty() || $inquiry->jobOrder?->issued_at === null) {
                continue;
            }

            $issued = $inquiry->jobOrder->issued_at;

            // Every installed order passed through both steps.
            foreach ([[InquiryStatus::AssigningInstallers, $issued], [InquiryStatus::PreparingMaterials, $issued->copy()->addDay()]] as [$status, $at]) {
                if (! $inquiry->statusHistory->contains('status', $status)) {
                    $inquiry->statusHistory()->create(['status' => $status, 'changed_by' => $status === InquiryStatus::AssigningInstallers ? $this->dennis->id : $this->joy->id, 'changed_at' => $at]);
                }
            }

            Date::setTestNow($issued->copy()->addHours(20));

            try {
                foreach ($projects as $project) {
                    foreach ([true, false] as $lead) {
                        $installer = $crew[$turn++ % $crew->count()];
                        $project->assignments()->create(['installer_id' => $installer->id, 'is_lead' => $lead, 'assigned_by' => $this->joy->id]);
                        app(AuditLogger::class)->record($this->joy, 'installer.assigned', $inquiry, [
                            'installer' => [null, $installer->name],
                            'project' => [null, $project->name],
                            'is_lead' => [null, $lead],
                        ]);
                    }

                    $this->supply($project, 'Stone adhesive, 20 kg bag', '8');
                }

                app(AuditLogger::class)->record($this->joy, 'materials.submitted', $inquiry, [], 'The installers checked the stone and furniture on the job order.');
            } finally {
                Date::setTestNow();
            }
        }
    }

    /** One order with nobody on it yet, and one half assigned. */
    private function waiting(): void
    {
        $lines = [[0, 'Prisma Onyx', '20 mm, Backlit', 'lm', 4.2, 38500], [1, 'Arabescato White', '20 mm, Polished', 'sqm', 38, 9800]];

        $noel = $this->checked('Noel Garcia', '09175550701', ['Reception counter', 'Lobby floor'], $lines, ['delivery' => 8500, 'installation' => 96000], 4, 'The lobby stays open during the work. Install the floor in two halves.');
        $this->on(3, '15:20', fn () => app(JobOrderService::class)->save($noel, $this->dennis, [], $this->paper('Job order for Noel Garcia', '0'), true));

        $mia = $this->checked('Mia Reyes', '09185550702', ['Master bathroom', 'Shower walls'], [[0, 'Glacier White', '20 mm, Polished', 'sqm', 12, 7800], [1, 'Glacier White', '12 mm, Honed', 'sqm', 16, 6900]], ['delivery' => 4500, 'installation' => 42000], 3, null);
        $this->on(2, '09:40', fn () => app(JobOrderService::class)->save($mia, $this->dennis, [], $this->paper('Job order for Mia Reyes', '0'), true));

        $first = InstallerService::projects($mia->refresh()->load(InstallerService::LOAD))->firstOrFail();
        $this->on(1, '10:30', function () use ($mia, $first): void {
            $this->installers->assign($mia, $first, Installer::query()->where('name', 'Jun Dela Peña')->firstOrFail(), $this->joy);
            $this->installers->assign($mia, $first, Installer::query()->where('name', 'Rico Manalo')->firstOrFail(), $this->joy);
            $this->installers->addSupply($mia, $first, $this->product('Floor tile adhesive, 25 kg bag'), '10', $this->joy);
            $this->installers->addSupply($mia, $first, $this->product('Grout, warm gray, 5 kg bag'), '4', $this->joy);
        });
    }

    private function supply(InquiryProject $project, string $name, string $quantity): void
    {
        $project->supplies()->create(['product_id' => $this->product($name)->id, 'quantity' => $quantity, 'added_by' => $this->joy->id, 'created_at' => now()]);
    }

    private function product(string $name): Product
    {
        return Product::query()->where('type', ProductType::Supply)->where('name', $name)->firstOrFail();
    }
}
