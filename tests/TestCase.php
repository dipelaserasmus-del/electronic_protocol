<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        // AR01c: the detached years are memoised per process; every test starts from its own database
        \App\Services\Archive\DetachedYears::forget();
        // AR01c: never the real archive folder (the ledger is written there): a test that needs one makes its own
        config(['archive.root' => sys_get_temp_dir().'/ep-tests-no-archive']);
        // P21: never the dev stack's own drives report (storage/ is shared): a test that needs one writes its own
        \App\Services\Disks\HostDisks::$file = sys_get_temp_dir().'/ep-tests-no-disk-report.json';
        \App\Services\Disks\HostDisks::$liveFree = null;
        // pages on layouts/modern load Vite assets; PHPUnit doesn't need them built (the browser tests do)
        $this->withoutVite();
    }

    /** Z33: a test that boots a new application (refreshApplication) keeps setUp's «no Vite» (CI has no build) */
    protected function refreshApplication()
    {
        parent::refreshApplication();
        if ($this->app && $this->setUpHasRun) {
            $this->withoutVite();
        }
    }
}
