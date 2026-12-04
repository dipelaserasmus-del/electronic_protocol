<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\View;

/**
 * Z20: starting the application never writes settings. The scheduler container (R6p) starts it every minute, also
 * while `./dev.sh up` is between the migrations and the seeding; a row created there made the seeder's own insert
 * fail with a duplicate key (CI's browser job, at random).
 */
class AppBootTest extends FeatureTestCase
{
    public function test_boot_reads_the_office_name_without_creating_it(): void
    {
        Config::where('key', 'ipiresiasName')->delete();

        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(Config::where('key', 'ipiresiasName')->exists(), 'boot must not create the setting');
        $this->assertNull(View::shared('ipiresiasName'));

        Config::setConfigValueOf('ipiresiasName', 'Σχολείο Δοκιμών');
        (new AppServiceProvider($this->app))->boot();
        $this->assertSame('Σχολείο Δοκιμών', View::shared('ipiresiasName'));
    }
}
