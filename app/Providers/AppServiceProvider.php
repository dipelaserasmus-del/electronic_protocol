<?php

namespace App\Providers;

use App\Models\Config;
use App\Models\Protocol;
use App\Policies\ProtocolPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // R6p review: every DatabaseBackup the container makes (the daily backup's) runs MYSQLDUMP_PATH, as the page's does
        $this->app->bind(\App\Services\DatabaseBackup::class, fn () => new \App\Services\DatabaseBackup(config('database.mysqldump_path')));
        // FR03: the list of senders is read once per request (App\Models\KnownSender forgets it when one is saved or deleted)
        $this->app->scoped(\App\Services\Senders\SenderNames::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Gate::policy(Protocol::class, ProtocolPolicy::class);
        // AR01c: nothing of a year locked or detached to ΑΡΙΑΔΝΗ is saved or deleted through a model
        \App\Services\Archive\DetachedYears::boot();
        // L03: the test mailbox's SMTP (local real-data copy) delivers only to TEST_MAIL_ONLY_TO
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\Mail\TestMailRedirect::class, 'handle']);
        // X01: sign-ins in the audit log
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Listeners\AuditAuthEvents::class, 'login']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, [\App\Listeners\AuditAuthEvents::class, 'logout']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, [\App\Listeners\AuditAuthEvents::class, 'failed']);
        // Z17a: refused sign-ins (too many wrong passwords) and passwords reset by e-mail
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Lockout::class, [\App\Listeners\AuditAuthEvents::class, 'lockout']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class, [\App\Listeners\AuditAuthEvents::class, 'passwordReset']);
        // Z36 (review of Z35 P8): «Να με θυμάσαι» lasts AUTH_REMEMBER_DAYS on the server too (App\Services\Auth\RememberLimit)
        \Illuminate\Support\Facades\Auth::provider('remember-limited', fn ($app, array $config) => new \App\Services\Auth\RememberLimitedUserProvider($app['hash'], $config['model']));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Validated::class, [\App\Services\Auth\RememberLimit::class, 'validated']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, [\App\Services\Auth\RememberLimit::class, 'loggedOut']);

        // Z25: SchemaGate keeps its answer for the process; a `migrate` in the same process (tests, a fresh install) makes it stale
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\MigrationsEnded::class, function () {
            \App\Support\SchemaGate::reset();
            \App\Services\Auth\RememberLimit::reset();   // Z36
        });

        error_reporting(E_ALL ^ E_NOTICE);
        try {
            // the e-mail templates (receipts, assignments) write the institution's name; Z01b: the old layout's other
            // shared values (users, inbox settings, wideListProtocol) went with it
            // R6q: read without creating the row (getConfigValueOf() would): this runs in every artisan process too, the
            // scheduler's every minute, and a row made between the migrations and the seeder stopped a fresh install's seed
            View::share('ipiresiasName', Config::where('key', 'ipiresiasName')->value('value'));

        } catch (\Throwable $e) {
            // Z25: no database yet (it is starting) or one not migrated yet (a fresh install, new code before `migrate`):
            // every request and every scheduler minute came here, an ERROR each; SchemaGate writes one warning an hour
            // for it instead. Reported only when the database is there and up to date, i.e. something else is wrong.
            if (\App\Support\SchemaGate::ready()) {
                report($e);
            }
        }


        /**
         * Paginate a standard Laravel Collection.
         *
         * @param int $perPage
         * @param int $total
         * @param int $page
         * @param string $pageName
         * @return array
         */
        Collection::macro('paginate', function ($perPage, $total = null, $page = null, $pageName = 'page'): LengthAwarePaginator {
            $page = $page ?: LengthAwarePaginator::resolveCurrentPage($pageName);

            return new LengthAwarePaginator(
                $this->forPage($page, $perPage)->values(),
                $total ?: $this->count(),
                $perPage,
                $page,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'pageName' => $pageName,
                ]
            );
        });
    }
}
