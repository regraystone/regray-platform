<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\FailedSignIn;
use App\Models\User;
use App\Queries\SignIns;
use App\Services\AuditLogger;
use App\Services\ClientLinks;
use App\Services\SystemHealth;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Settings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimits();
        $this->configureAdministrator();

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->record($event->user, 'account.signed_in', $event->user);
                session()->put(SignIns::SIGNED_IN_AT, now()->getTimestamp());
            }
        });

        Event::listen(fn (Failed $event) => FailedSignIn::keep($event->user instanceof User ? $event->user : null, $event->credentials['email'] ?? null));
        Event::listen(fn (TwoFactorAuthenticationFailed $event) => FailedSignIn::keep($event->user, $event->user->email, isCode: true));

        // What the System health page says about the worker and the scheduler.
        Event::listen(fn (Looping $event) => SystemHealth::workerSeen());
        Event::listen(fn (ScheduledTaskFinished $event) => SystemHealth::jobRan($event->task->command, $event->task->exitCode === 0));
        Event::listen(fn (ScheduledTaskFailed $event) => SystemHealth::jobRan($event->task->command, false));

        // A verified email can match a client Marketing recorded without an account.
        Event::listen(function (Verified $event): void {
            if ($event->user instanceof User && ! $event->user->isStaff()) {
                app(ClientLinks::class)->noticeAccount($event->user);
            }
        });
    }

    /**
     * The Administrator passes every permission check. Policies still run, so
     * the earlier steps of an inquiry must be done before they act on it.
     */
    protected function configureAdministrator(): void
    {
        Gate::before(fn (User $user, string $ability): ?bool => Permission::tryFrom($ability) !== null && $user->isAdministrator() ? true : null);
    }

    /**
     * `social-login`: signing in and signing up with Google, per visitor.
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('social-login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
