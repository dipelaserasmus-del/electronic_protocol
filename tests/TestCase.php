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
