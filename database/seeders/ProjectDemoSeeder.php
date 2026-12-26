<?php

namespace Database\Seeders;

use App\Enums\InquiryStatus;
use App\Enums\ProductType;
use App\Enums\ScheduleDecision;
use App\Models\Inquiry;
use App\Models\Installer;
use App\Models\Schedule;
use App\Models\User;
use App\Services\InstallerService;
use App\Services\JobOrderService;
use App\Services\MaterialReleaseService;
use App\Services\ProgressService;
use App\Services\ScheduleService;
use App\Support\LocalTime;
use App\Support\WorkingDays;
use Illuminate\Http\UploadedFile;

/**
 * The Project Coordinator's demo data, on top of the Supply demo: an order
 * with every material released and no schedule yet, a schedule waiting for
 * the client, an approved one under way with a finished project, and a
 * delayed one. Never run in production.
 */
class ProjectDemoSeeder extends SupplyDemoSeeder
{
    private User $arnel;

    private User $joyR;

    private User $marioP;

    private WorkingDays $days;

    public function run(): void
    {
        parent::run();
        $this->arnel = User::query()->where('email', 'project@example.com')->firstOrFail();
        $this->joyR = User::query()->where('email', 'installation@example.com')->firstOrFail();
        $this->marioP = User::query()->where('email', 'supply@example.com')->firstOrFail();
        $this->days = WorkingDays::from(LocalTime::now()->subDays(40));

        if ($this->isNew('Lorna Villanueva')) {
            $this->toSchedule();
            $this->sent();
            $this->underWay();
            $this->delayed();
        }
    }

    /** Released yesterday. Jun is also on Mark Velasco's order, so the same days clash. */
    private function toSchedule(): void
    {
        $this->released('Lorna Villanueva', '09175550901', ['Kitchen counter', 'Kitchen island'], [
            [0, 'Calacatta', '20 mm, Polished', 'lm', 6.4, 16800],
            [1, 'Calacatta', '20 mm, Polished', 'lm', 2.6, 16800],
        ], ['delivery' => 6500, 'installation' => 38000], 1, 'Jun Dela Peña');
    }

    /** Sent two days ago, and the client has not answered. */
    private function sent(): void
    {
        $paul = $this->released('Paul Mercado', '09185550902', ['Bathroom vanity'], [
            [0, 'Nero Marquina', '20 mm, Polished', 'lm', 1.8, 21500],
        ], ['delivery' => 3500, 'installation' => 14000], 4, 'Edwin Salazar');

        $this->schedule($paul, 2, deliveryIn: 5, plan: [[1, 3]]);
    }

    /** Approved, delivered, the wall finished with photos and the fireplace started. */
    private function underWay(): void
    {
        $irene = $this->released('Irene Santos', '09175550903', ['Living room wall', 'Fireplace'], [
            [0, 'Arabescato White', '20 mm, Polished', 'sqm', 14, 9800],
            [1, 'Nero Marquina', '20 mm, Honed', 'sqm', 4.5, 21500],
        ], ['delivery' => 6500, 'installation' => 52000], 14, 'Rico Manalo');

        $schedule = $this->schedule($irene, 12, deliveryIn: 3, plan: [[1, 5], [5, 6]]);
        $this->approve($schedule, 11);

        [$wall, $fireplace] = $irene->refresh()->projects->values()->all();
        $progress = app(ProgressService::class);
        $this->on(9, '08:30', fn () => $progress->setStatus($irene->refresh(), $this->arnel, InquiryStatus::Production, 'Cutting the slabs for both projects.'));
        $this->on(8, '08:00', fn () => $progress->setStatus($irene->refresh(), $this->arnel, InquiryStatus::Ongoing, null));
        $this->on(8, '08:15', fn () => $progress->start($irene->refresh(), $wall, $this->arnel));
        $this->on(3, '17:10', fn () => $progress->finish($irene->refresh(), $wall->refresh(), $this->arnel, [$this->photo('Living room wall, left'), $this->photo('Living room wall, right')]));
        $this->on(3, '08:00', fn () => $progress->start($irene->refresh(), $fireplace, $this->arnel));
    }

    /** Approved, then held back by the client's own contractor. */
    private function delayed(): void
    {
        $mark = $this->released('Mark Velasco', '09185550904', ['Outdoor kitchen'], [
            [0, 'Nimbus Granite', '30 mm, Flamed', 'lm', 4.0, 12800],
        ], ['delivery' => 4500, 'installation' => 18000], 9, 'Jun Dela Peña');

        $schedule = $this->schedule($mark, 8, deliveryIn: 4, plan: [[1, 5]]);
        $this->approve($schedule, 7);

        $progress = app(ProgressService::class);
        $this->on(5, '09:00', fn () => $progress->setStatus($mark->refresh(), $this->arnel, InquiryStatus::Production, null));
        $this->on(1, '15:30', fn () => $progress->setStatus($mark->refresh(), $this->arnel, InquiryStatus::Delayed, 'The client’s contractor has not finished the wall frame. The counter goes in once it is up.'));
    }

    /**
     * Paid, checked, its job order out, its installer assigned and every
     * material released, so it waits at Not started.
     *
     * @param  list<string>  $projects
     * @param  list<array{0: int, 1: string, 2: string|null, 3: string, 4: int|float, 5: int}>  $lines
     * @param  array<string, mixed>  $fees
     */
    private function released(string $name, string $phone, array $projects, array $lines, array $fees, int $daysAgo, string $installer): Inquiry
    {
        $inquiry = $this->checked($name, $phone, $projects, $lines, $fees, $daysAgo + 3, null);
        $this->on($daysAgo + 2, '09:40', fn () => app(JobOrderService::class)->save($inquiry->refresh(), $this->dennis, [], $this->paper("Job order for {$name}", '0'), true));

        $this->on($daysAgo + 1, '10:30', function () use ($inquiry, $installer): void {
            $service = app(InstallerService::class);
            $service->assign($inquiry->refresh(), Installer::query()->where('name', $installer)->firstOrFail(), $this->joyR);

            foreach (InstallerService::projects($inquiry->refresh()->load(InstallerService::LOAD)) as $project) {
                $service->addSupply($inquiry, $project, $this->product(ProductType::Supply, 'Stone adhesive, 20 kg bag'), '2', $this->joyR);
                $service->check($inquiry, $project, true, $this->joyR);
            }

            $service->submit($inquiry->refresh(), $this->joyR);
        });

        $this->on($daysAgo, '14:00', function () use ($inquiry): void {
            foreach ($inquiry->refresh()->projects->flatMap->supplies as $supply) {
                app(MaterialReleaseService::class)->releaseSupply($inquiry, $supply, $this->marioP);
            }
        });

        return $inquiry->refresh();
    }

    /**
     * Sends the first schedule. Delivery is that many working days after it
     * went out, at 9 AM. Each project starts a number of working days after
     * the delivery and takes so many. The installer is on all of those days.
     *
     * @param  list<array{0: int, 1: int}>  $plan
     */
    private function schedule(Inquiry $inquiry, int $daysAgo, int $deliveryIn, array $plan): Schedule
    {
        $delivery = $this->workday(-$daysAgo, $deliveryIn);
        $inquiry = $inquiry->refresh()->load(ScheduleService::LOAD);
        $projects = [];

        foreach ($inquiry->projects->values() as $index => $project) {
            [$after, $length] = $plan[$index];
            $projects[$project->id] = ['id' => $project->id, 'starts_on' => $this->after($delivery, $after), 'days' => (string) $length, 'extra' => []];
        }

        $starts = (string) collect($projects)->min('starts_on');
        $ends = (string) collect($projects)->max(fn (array $row): string => $this->days->end(LocalTime::parse($row['starts_on']), (int) $row['days'])->format('Y-m-d'));

        return $this->on($daysAgo, '15:00', fn (): ?Schedule => app(ScheduleService::class)->save($inquiry, $this->arnel, [
            'delivery_date' => $delivery,
            'delivery_time' => '09:00',
            'delivery_hours' => '2',
            'projects' => array_values($projects),
            'installer' => [
                'starts_on' => $starts,
                'days' => (string) $this->days->count(LocalTime::parse($starts), LocalTime::parse($ends)),
            ],
            'reason' => null,
        ])) ?? throw new \RuntimeException("No schedule was sent for {$inquiry->reference}.");
    }

    /** The client approves it in the app. */
    private function approve(Schedule $schedule, int $daysAgo): void
    {
        $client = $schedule->inquiry->client->user ?? throw new \RuntimeException('The demo client has no account.');
        $this->on($daysAgo, '19:20', fn () => app(ScheduleService::class)->respond($schedule->refresh(), $client, ScheduleDecision::Approved));
    }

    /** The working day so many working days after one some days from today. */
    private function workday(int $fromToday, int $after): string
    {
        return $this->after(LocalTime::now()->startOfDay()->addDays($fromToday)->format('Y-m-d'), $after);
    }

    /** So many working days after a date. */
    private function after(string $date, int $count): string
    {
        $day = LocalTime::parse($date)->startOfDay();

        while ($count > 0 || ! $this->days->isWorking($day)) {
            $day = $day->addDay();
            $count -= $this->days->isWorking($day) ? 1 : 0;
        }

        return $day->format('Y-m-d');
    }

    /** A sample photo of finished stone: light veined marble. */
    private function photo(string $title): UploadedFile
    {
        $image = imagecreatetruecolor(1200, 900);

        for ($y = 0; $y < 900; $y++) {
            $shade = 236 - intdiv($y, 45);
            imageline($image, 0, $y, 1199, $y, (int) imagecolorallocate($image, $shade, $shade - 3, $shade - 8));
        }

        imagesetthickness($image, 3);

        foreach ([[80, 0, 520, 900], [430, 0, 980, 900], [760, 0, 1190, 620], [0, 300, 600, 860]] as [$x1, $y1, $x2, $y2]) {
            imageline($image, $x1, $y1, $x2, $y2, (int) imagecolorallocate($image, 168, 162, 156));
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'demo');
        imagejpeg($image, $path, 82);

        return new UploadedFile($path, "{$title}.jpg", 'image/jpeg', test: true);
    }
}
