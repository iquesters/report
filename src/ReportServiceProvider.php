<?php

namespace Iquesters\Report;

use Iquesters\Foundation\Activity\ActivityLog;
use Iquesters\Foundation\Reporting\Report;
use Iquesters\Foundation\System\Providers\BaseServiceProvider;
use Iquesters\Report\Support\AccountData;
use Iquesters\Report\Support\Assets;
use Iquesters\Report\Support\Reports;

class ReportServiceProvider extends BaseServiceProvider
{
    // Routes, views, migrations, the seeder command, middleware and the conf
    // are auto-detected by BaseServiceProvider.

    public function register(): void
    {
        parent::register();

        // Every report the installed modules offer (they tag them in their service providers).
        $this->app->singleton(Reports::class, fn ($app) => new Reports(fn () => $app->tagged(Report::TAG)));
    }

    public function boot(): void
    {
        parent::boot();

        Assets::registerRoutes();

        // 'laravel-assets' is re-published by the app after every `composer update`.
        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/report'),
        ], ['laravel-assets', 'report-assets']);

        // Deleting or merging accounts: a person's chosen columns go, or move.
        AccountData::register();

        // Its actions in the activity log, in words (foundation ActivityLog).
        ActivityLog::actions('report', ['downloaded' => 'Downloaded a report']);
    }
}
