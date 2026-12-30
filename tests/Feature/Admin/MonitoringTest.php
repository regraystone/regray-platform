<?php

use App\Enums\Role;
use App\Exceptions\ActionBlocked;
use App\Jobs\BackUpDatabase;
use App\Jobs\CloseCheckouts;
use App\Jobs\HandlePaymongoEvent;
use App\Models\AuditLog;
use App\Models\FailedSignIn;
use App\Models\PaymongoWebhookEvent;
use App\Models\User;
use App\Notifications\WorkNotice;
use App\Queries\AdminWork;
use App\Queries\SignIns;
use App\Services\DatabaseBackup;
use App\Services\SignOut;
use App\Services\SystemHealth;
use App\Support\Device;
use App\Support\LocalTime;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

beforeEach(function () {
    $this->admin = staff(Role::Administrator, 'Andrea Villanueva');
});

function device(User $user, string $agent = CHROME, int $minutesAgo = 2, ?int $signedIn = null): string
{
    DB::table('sessions')->insert([
        'id' => $id = Str::random(40), 'user_id' => $user->id, 'ip_address' => '203.0.113.61', 'user_agent' => $agent,
        'payload' => base64_encode((string) json_encode(['_token' => 'secret-token', SignIns::SIGNED_IN_AT => $signedIn])),
        'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ]);

    return $id;
}

function failedTask(object $job, string $error, ?string $class = null): string
{
    DB::table('failed_jobs')->insert([
        'uuid' => $id = (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'failed_at' => now(),
        'payload' => json_encode(['uuid' => $id, 'displayName' => $job::class, 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'maxTries' => 3, 'data' => ['commandName' => $class ?? $job::class, 'command' => serialize($job)]]),
        'exception' => "{$error} in /var/www/secret/path.php:12\nStack trace:\n#0 secret-trace",
    ]);

    return $id;
}

test('only the administrator opens and uses the monitoring pages', function (string $method, string $route, array $parameters) {
    foreach ([staff(Role::Owner), staff(Role::Marketing), leadOf()->client->user] as $user) {
        $this->actingAs($user)->{$method}(route($route, $route === 'admin.sign-ins.destroy' ? $user : $parameters))->assertForbidden();
    }
})->with([
    ['get', 'admin.sign-ins', []], ['delete', 'admin.sign-ins.destroy', [1]],
    ['get', 'admin.failed', []], ['post', 'admin.failed.retry', []], ['delete', 'admin.failed.destroy', ['9f0c9f5e-0f6e-4c0e-8f0e-0f6e4c0e8f0e']],
    ['get', 'admin.health', []], ['post', 'admin.health.check', []], ['post', 'admin.health.backup', []],
]);

test('a device is named from what its browser says', function (?string $agent, string $name) {
    expect(Device::name($agent))->toBe($name);
})->with([
    [CHROME, 'Chrome on Windows'], [CHROME.' Edg/143.0.0.0', 'Edge on Windows'], [IPHONE, 'Safari on iPhone'],
    ['Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0 Mobile Safari/537.36', 'Chrome on Android'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:140.0) Gecko/20100101 Firefox/140.0', 'Firefox on Mac'], [null, 'Unknown device'], ['curl/8', 'Unknown device'],
]);

test('the sign-ins page lists the open sessions without their ids or contents', function () {
    config(['session.driver' => 'database']);
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $phone = device($paolo, IPHONE, signedIn: LocalTime::parse('2026-12-01', '08:04')->getTimestamp());
    device($paolo, minutesAgo: 90);
    device($paolo, minutesAgo: 100_000);
    device(leadOf()->client->user);

    $page = $this->actingAs($this->admin)->get(route('admin.sign-ins', ['person' => 'staff', 'q' => 'paolo']));
    $page->assertInertia(fn (Assert $page) => $page->component('admin/sign-ins')->has('devices.rows', 2)
        ->where('devices.rows.0.device', 'Safari on iPhone')->where('devices.rows.0.role', 'Sales')->where('devices.rows.0.active', '2 min ago')
        ->where('devices.rows.0.signed_in', 'Dec 1, 2026, 8:04 AM')->where('devices.rows.1.signed_in', null)
        ->has('devices.rows.0.others', 1));
    expect($page->getContent())->not->toContain($phone)->not->toContain('secret-token');
    $this->get(route('admin.sign-ins', ['person' => 'clients']))->assertInertia(fn (Assert $page) => $page->where('devices.rows.0.name', 'Jonas Herrera')->where('devices.rows.0.role', 'Client'));
});

test('one device is signed out, and its remember token no longer works', function () {
    config(['session.driver' => 'database']);
    $paolo = staff(Role::Sales, 'Paolo Santiago');
    $paolo->forceFill(['remember_token' => 'old'])->save();
    [$phone, $desk] = [device($paolo, IPHONE), device($paolo)];
    $lorna = device(leadOf()->client->user);

    $this->actingAs($this->admin)->delete(route('admin.sign-ins.destroy', $paolo), ['key' => SignIns::key($lorna), 'everywhere' => false]);
    expect(DB::table('sessions')->whereIn('id', [$phone, $desk, $lorna])->count())->toBe(3);

    $this->delete(route('admin.sign-ins.destroy', $paolo), ['key' => SignIns::key($phone), 'everywhere' => false])->assertRedirect();
    expect(DB::table('sessions')->where('user_id', $paolo->id)->pluck('id')->all())->toBe([$desk])
        ->and($paolo->refresh()->remember_token)->not->toBe('old')
        ->and(AuditLog::query()->where('event', 'account.signed_out')->sole()->user_id)->toBe($this->admin->id);

    device($paolo);
    $this->delete(route('admin.sign-ins.destroy', $paolo), ['key' => SignIns::key($desk), 'everywhere' => true]);
    expect(DB::table('sessions')->where('user_id', $paolo->id)->exists())->toBeFalse();
});

test('the administrator’s own device is never signed out from the page', function () {
    config(['session.driver' => 'database']);
    [$mine, $other] = [device($this->admin), device($this->admin)];
    $signOut = app(SignOut::class);

    expect(fn () => $signOut->from($this->admin, $this->admin, SignIns::key($mine), false, $mine))->toThrow(ActionBlocked::class);
    $signOut->from($this->admin, $this->admin, SignIns::key($other), true, $mine);
    expect(DB::table('sessions')->where('user_id', $this->admin->id)->pluck('id')->all())->toBe([$mine]);
});

test('a refused sign-in is kept without the password, and for 30 days', function () {
    $paolo = User::factory()->create(['email' => 'paolo@example.com']);
    $this->post(route('login.store'), ['email' => 'paolo@example.com', 'password' => 'hunter2-typed']);
    $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'hunter2-typed']);
    $this->post(route('login.store'), ['email' => 'my-secret-password', 'password' => 'hunter2-typed']);

    expect(FailedSignIn::query()->orderBy('id')->get()->map->only('user_id', 'email')->all())->toBe([
        ['user_id' => $paolo->id, 'email' => 'paolo@example.com'], ['user_id' => null, 'email' => 'nobody@example.com'], ['user_id' => null, 'email' => null],
    ])->and(json_encode(DB::table('failed_sign_ins')->get()))->not->toContain('hunter2')->not->toContain('my-secret');

    $this->actingAs($this->admin)->get(route('admin.sign-ins', ['tab' => 'failed', 'q' => 'example.com']))->assertInertia(fn (Assert $page) => $page
        ->where('counts.failed', 3)->has('failed.rows', 2)->where('failed.rows.0.why', 'No account has this email')->where('failed.rows.1.why', 'Wrong password'));

    FailedSignIn::query()->toBase()->update(['created_at' => now()->subDays(31)]);
    $this->artisan('model:prune', ['--model' => [FailedSignIn::class]]);
    expect(FailedSignIn::query()->count())->toBe(0);
});

test('failed tasks read in plain words, with no trace or payload', function () {
    $client = leadOf(name: 'Rina Flores')->client->user;
    failedTask(new SendQueuedNotifications($client, new WorkNotice('payment.reminder', 'Payment reminder', 'INQ-1014 is due.', alwaysMail: true), ['mail']), 'Symfony\Component\Mailer\Exception\TransportException: Connection could not be established with host "smtp.secret.host:587"');
    failedTask(new HandlePaymongoEvent(PaymongoWebhookEvent::create(['event_id' => 'evt_1', 'type' => HandlePaymongoEvent::PAID, 'payload' => ['data' => []]])->id), 'App\Exceptions\PaymongoException: PayMongo could not be reached.');
    failedTask(new stdClass, 'RuntimeException: secret-message', HandlePaymongoEvent::class);

    $page = $this->actingAs($this->admin)->get(route('admin.failed', ['sort' => 'oldest']));
    $page->assertInertia(fn (Assert $page) => $page->component('admin/failed')->has('tasks', 3)
        ->where('tasks.0.name', 'Payment reminder')->where('tasks.0.note', 'To Rina Flores, INQ-1014')->where('tasks.0.why', 'The mail server did not answer')->where('tasks.0.tried', '3 times')
        ->where('tasks.1.type', 'payment')->where('tasks.1.why', 'PayMongo did not answer')
        ->where('tasks.2.name', 'Another task')->where('tasks.2.again', null));
    expect($page->getContent())->not->toContain('secret')->not->toContain('SendQueuedNotifications')
        ->and(app(AdminWork::class)->counts($this->admin)['failed'])->toBe(3);
    $this->get(route('admin.failed', ['q' => 'inq-1014', 'type' => 'email']))->assertInertia(fn (Assert $page) => $page->has('tasks', 1));
});

test('a failed task goes back to its queue once, or is dismissed', function () {
    $close = failedTask(new CloseCheckouts(1), 'RuntimeException: x');
    $strange = failedTask(new stdClass, 'RuntimeException: x', CloseCheckouts::class);

    $this->actingAs($this->admin)->post(route('admin.failed.retry', $close))->assertRedirect();
    $this->post(route('admin.failed.retry', $close));
    $this->post(route('admin.failed.retry', $strange));
    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->pluck('uuid')->all())->toBe([$strange])
        ->and(AuditLog::query()->where('event', 'system.task_retried')->count())->toBe(1);

    $this->delete(route('admin.failed.destroy', $strange))->assertRedirect();
    expect(DB::table('failed_jobs')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'system.task_dismissed')->exists())->toBeTrue();

    // A payment message that is dismissed is not read again by the scheduler.
    $event = PaymongoWebhookEvent::query()->create(['event_id' => 'evt_1', 'type' => HandlePaymongoEvent::PAID, 'payload' => []]);
    $this->delete(route('admin.failed.destroy', failedTask(new HandlePaymongoEvent($event->id), 'RuntimeException: x')))->assertRedirect();
    expect($event->refresh()->processed_at)->not->toBeNull();

    failedTask(new CloseCheckouts(1), 'RuntimeException: x');
    failedTask(new CloseCheckouts(2), 'RuntimeException: x');
    failedTask(new stdClass, 'RuntimeException: x', CloseCheckouts::class);
    $this->post(route('admin.failed.retry'))->assertRedirect();
    expect(DB::table('jobs')->count())->toBe(3)->and(DB::table('failed_jobs')->count())->toBe(1);
});

test('system health shows only what was checked, and tells the administrators of a problem once', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.options' => ['host' => 'reverb.test', 'port' => 443, 'scheme' => 'https'], 'services.paymongo.secret_key' => 'sk_test_x', 'services.paymongo.webhook_secret' => 'whsk', 'queue.default' => 'database']);
    Storage::fake('local');
    Storage::fake('public');
    Http::fake([
        'reverb.test/*' => Http::response('', 500),
        '*/v1/webhooks' => Http::response(['data' => [['attributes' => ['status' => 'enabled', 'url' => route('webhooks.paymongo')]]]]),
    ]);
    $health = app(SystemHealth::class);
    expect(collect($health->parts())->pluck('state')->unique()->all())->toBe(['unknown']);

    SystemHealth::workerSeen();
    $this->actingAs($this->admin)->post(route('admin.health.check'))->assertRedirect();
    $this->get(route('admin.health'))->assertInertia(fn (Assert $page) => $page->component('admin/health')->where('parts.0.state', 'working')->has('jobs', 7)->where('jobs.0.badge.label', 'Not run yet'));
    expect(collect($health->parts())->pluck('state', 'key')->all())->toBe(['database' => 'working', 'live' => 'down', 'work' => 'working', 'payments' => 'working', 'email' => 'off', 'storage' => 'working'])
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $health->check();
    expect($this->admin->notifications()->where('type', 'system.problem')->count())->toBe(1)
        ->and($this->admin->notifications()->first()->data['body'])->toBe('Not working: Live updates.');

    // A worker not heard of for a while, and then results too old to tell anything.
    $this->travel(6)->minutes();
    $health->check();
    expect(collect($health->parts())->firstWhere('key', 'work')['state'])->toBe('down');
    $this->travel(16)->minutes();
    expect(collect($health->parts())->pluck('state')->unique()->all())->toBe(['unknown']);
});

test('the scheduler’s jobs show their last run', function () {
    $this->travelTo(LocalTime::parse('2026-12-29', '13:55'));
    SystemHealth::jobRan('"C:\php\php.exe" "artisan" payments:close', true);
    SystemHealth::jobRan("'/usr/bin/php' 'artisan' work:remind", false);
    $row = fn (string $name): array => collect(app(SystemHealth::class)->jobs())->firstWhere('name', $name);

    expect($row('Close old payment pages'))->toMatchArray(['runs' => 'Every 5 minutes', 'last' => '1:55 PM', 'badge' => ['label' => 'Working', 'tone' => 'green']])
        ->and($row('Remind staff of waiting work')['badge']['label'])->toBe('Not working')
        ->and($row('Remind clients of payments'))->toMatchArray(['runs' => 'Daily, 9:00 AM', 'last' => null]);
    $this->travel(20)->minutes();
    expect($row('Close old payment pages')['badge']['label'])->toBe('Not working');

    // A backup that is still at work is not late.
    SystemHealth::jobRan("'artisan' backup:database", true);
    $this->travelTo(LocalTime::parse('2026-12-30', '02:15'));
    expect($row('Back up the database')['badge']['label'])->toBe('Not working');
    Cache::put('health.backup.running', true, 60);
    expect($row('Back up the database')['badge']['label'])->toBe('Working');

    // The page names each job with the time it really runs.
    $events = collect(app(Schedule::class)->events());
    foreach (SystemHealth::JOBS as [, $commands, $cron]) {
        foreach ($commands as $command) {
            expect($events->first(fn ($event): bool => str_contains((string) $event->command, $command))?->expression)->toBe($cron);
        }
    }
    expect($events->first(fn ($event): bool => str_contains((string) $event->command, 'backup:database')))->expression->toBe('0 2 * * *')->timezone->toBe('Asia/Manila');
});

test('a backup keeps the password off the command line, and old ones go only after a good one', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->put('backups/regray-old.dump', 'old');
    touch($disk->path('backups/regray-old.dump'), now()->subDays(31)->getTimestamp());

    // One that was stopped halfway, and one still being written.
    $disk->put('backups/regray-stopped.dump.part', 'half');
    touch($disk->path('backups/regray-stopped.dump.part'), now()->subDays(2)->getTimestamp());
    $disk->put('backups/regray-now.dump.part', 'half');

    Process::fake(['*' => Process::result(errorOutput: 'connection refused', exitCode: 1)]);
    expect(app(DatabaseBackup::class)->run())->toBeFalse()
        ->and(app(DatabaseBackup::class)->problem())->toBe('The backup did not finish. The server log says why.')
        ->and($disk->files('backups'))->toContain('backups/regray-old.dump', 'backups/regray-stopped.dump.part');

    Process::fake(function ($process) {
        $file = collect($process->command)->first(fn (string $part): bool => str_starts_with($part, '--file='));
        file_put_contents(substr($file, 7), 'dump');

        return Process::result();
    });
    $this->artisan('backup:database')->assertSuccessful();
    expect($disk->files('backups'))->toHaveCount(2)->toContain('backups/regray-now.dump.part')
        ->and($disk->exists('backups/regray-old.dump'))->toBeFalse()
        ->and(app(DatabaseBackup::class)->problem())->toBeNull()
        ->and(app(DatabaseBackup::class)->last())->not->toBeNull();
    Process::assertRan(fn ($process): bool => in_array('--no-password', $process->command, true)
        && array_key_exists('PGPASSWORD', $process->environment)
        && ! collect($process->command)->contains(fn (string $part): bool => str_contains($part, 'PGPASSWORD')));

    // A second one at the same time does nothing.
    Cache::put('health.backup.running', true, 60);
    expect(app(DatabaseBackup::class)->run())->toBeNull();
    $this->artisan('backup:database')->expectsOutputToContain('already running')->assertSuccessful();
    Process::assertRanTimes(fn (): bool => true, 2);
});

test('back up now goes to the queue and the audit log', function () {
    Queue::fake();
    $this->actingAs($this->admin)->post(route('admin.health.backup'))->assertRedirect();
    Queue::assertPushed(BackUpDatabase::class, 1);
    expect(AuditLog::query()->where('event', 'system.backup_asked')->sole()->user_id)->toBe($this->admin->id);
});
