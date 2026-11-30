<?php

namespace Tests\Feature;

/**
 * Z05: the .env templates set LOG_LEVEL and CACHE_STORE; before Z05 the application read neither (the log kept every
 * level, the cache read only CACHE_DRIVER). An older .env with CACHE_DRIVER still works.
 */
class EnvConfigTest extends FeatureTestCase
{
    public function test_log_level_sets_the_lowest_level_of_both_file_channels(): void
    {
        $config = $this->configWith(['LOG_LEVEL' => 'warning']);
        $this->assertSame('warning', $config['logging.channels.single.level']);
        $this->assertSame('warning', $config['logging.channels.daily.level']);
        $this->assertSame('debug', $this->configWith(['LOG_LEVEL' => null])['logging.channels.single.level'],
            'without it: everything, as before');
    }

    public function test_cache_store_is_read_and_an_old_cache_driver_still_works(): void
    {
        $this->assertSame('array', $this->configWith(['CACHE_STORE' => 'array', 'CACHE_DRIVER' => 'file'])['cache.default'],
            'CACHE_STORE first');
        $this->assertSame('array', $this->configWith(['CACHE_STORE' => null, 'CACHE_DRIVER' => 'array'])['cache.default'],
            'an older .env with CACHE_DRIVER only');
        $this->assertSame('file', $this->configWith(['CACHE_STORE' => null, 'CACHE_DRIVER' => null])['cache.default']);
    }

    /**
     * The configuration of an application started with these variables and no .env file (so «null», absent, really
     * is absent and the checkout's .env does not fill it in).
     *
     * @param array<string, ?string> $values
     */
    private function configWith(array $values): \Illuminate\Config\Repository
    {
        $saved = [];
        foreach ($values as $key => $value) {
            $saved[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("$key=$value");
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }
        try {
            $app = require __DIR__.'/../../bootstrap/app.php';
            $app->loadEnvironmentFrom('.env.z05-no-such-file');
            $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            return $app['config'];
        } finally {
            \Illuminate\Container\Container::setInstance($this->app);   // the second application took them over
            \Illuminate\Support\Facades\Facade::setFacadeApplication($this->app);
            \Illuminate\Support\Facades\Facade::clearResolvedInstances();
            foreach ($saved as $key => [$env, $envArray, $server]) {
                $env === false ? putenv($key) : putenv("$key=$env");
                if ($envArray === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $envArray;
                }
                if ($server === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $server;
                }
            }
        }
    }
}
