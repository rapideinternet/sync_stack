<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as BaseTestCase;
use RapideSoftware\SyncStack\SyncStackServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected string $testDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testDirectory = base_path('sync-stack-test-'.bin2hex(random_bytes(8)));
        $this->app->make(Filesystem::class)->ensureDirectoryExists($this->testDirectory);
        $this->app->useAppPath($this->testDirectory.'/app');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->testDirectory)) {
                (new Filesystem)->deleteDirectory($this->testDirectory);
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function writeSynchronisation(string $name, ?string $hooks = null): string
    {
        $hooks ??= <<<'PHP'
            public function sync(): void
            {
                app()->instance('sync-stack.executed', [...app('sync-stack.executed'), {{ name }}]);
            }

            public function rollback(): void
            {
                app()->instance('sync-stack.rolled-back', [...app('sync-stack.rolled-back'), {{ name }}]);
            }
        PHP;

        $this->app->instance('sync-stack.executed', $this->app->bound('sync-stack.executed') ? $this->app['sync-stack.executed'] : []);
        $this->app->instance('sync-stack.rolled-back', []);

        $files = $this->app->make(Filesystem::class);
        $path = app_path('Synchronisations/2026_01_01_000000_'.$name.'.php');
        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, "<?php\n\nreturn new class {\n".str_replace('{{ name }}', var_export($name, true), $hooks)."\n};\n");

        return $path;
    }

    protected function getPackageProviders($app): array
    {
        return [
            SyncStackServiceProvider::class
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
    }
}
