<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

/**
 * R6q (CI of #265): on a fresh install the scheduler container starts artisan every minute; a setting read at start
 * created its row between the migrations and the seeder, whose insert then failed («Duplicate entry 'ipiresiasName'»)
 * and the demo stack did not start.
 */
class SeederRaceTest extends FeatureTestCase
{
    public function test_the_seed_runs_when_a_setting_row_is_already_there(): void
    {
        DB::table('configs')->delete();
        DB::table('roles')->delete();
        DB::table('keepvalues')->delete();
        Config::getConfigValueOf('ipiresiasName');   // what an artisan process of the scheduler did meanwhile
        Config::getConfigValueOf('putStamp');

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('Όνομα Σχολείου', Config::getConfigValueOf('ipiresiasName'), 'the seeded value, not the empty row');
        $this->assertSame('0', (string) Config::getConfigValueOf('putStamp'));
        $this->assertSame(1, DB::table('configs')->where('key', 'ipiresiasName')->count());
    }

    public function test_starting_the_application_does_not_create_the_setting(): void
    {
        DB::table('configs')->where('key', 'ipiresiasName')->delete();

        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(DB::table('configs')->where('key', 'ipiresiasName')->exists());
    }
}
