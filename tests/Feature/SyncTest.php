<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->artisan('sync:migrate', [
        '--path' => $this->testDirectory.'/migrations',
        '--realpath' => true,
    ])->assertSuccessful();

    $files = glob($this->testDirectory.'/migrations/*.php');
    (require $files[0])->up();
});

it('generates an anonymous synchronisation with sync and rollback hooks', function () {
    $this->artisan('sync:create', ['--name' => 'test_sync'])->assertSuccessful();

    $files = glob(app_path('Synchronisations/*_TestSync.php'));
    expect($files)->toHaveCount(1);

    $sync = require $files[0];
    expect((new ReflectionClass($sync))->isAnonymous())->toBeTrue()
        ->and(method_exists($sync, 'sync'))->toBeTrue()
        ->and(method_exists($sync, 'rollback'))->toBeTrue();
});

it('runs pending synchronisations once and increments the batch for new files', function () {
    $this->writeSynchronisation('First');

    $this->artisan('sync:run')->assertSuccessful();
    $this->artisan('sync:run')->assertSuccessful();

    expect($this->app['sync-stack.executed'])->toBe(['First']);
    $this->assertDatabaseCount('synchronisations', 1);
    $this->assertDatabaseHas('synchronisations', ['batch' => 1]);

    $this->writeSynchronisation('Second');
    $this->artisan('sync:run')->assertSuccessful();

    expect($this->app['sync-stack.executed'])->toBe(['First', 'Second']);
    $this->assertDatabaseCount('synchronisations', 2);
    $this->assertDatabaseHas('synchronisations', ['batch' => 2]);
});

it('rolls back only the latest batch and allows it to run again', function () {
    $this->writeSynchronisation('First');
    $this->artisan('sync:run')->assertSuccessful();

    $this->writeSynchronisation('Second');
    $this->artisan('sync:run')->assertSuccessful();
    $this->artisan('sync:rollback')->assertSuccessful();

    expect($this->app['sync-stack.rolled-back'])->toBe(['Second']);
    $this->assertDatabaseCount('synchronisations', 1);
    $this->assertDatabaseHas('synchronisations', ['batch' => 1]);

    $this->artisan('sync:run')->assertSuccessful();

    expect($this->app['sync-stack.executed'])->toBe(['First', 'Second', 'Second']);
    $this->assertDatabaseCount('synchronisations', 2);
});

it('registers fake synchronisations without running their hooks', function () {
    $this->writeSynchronisation('Fake');
    $this->artisan('sync:run', ['--fake' => true])->assertSuccessful();

    expect($this->app['sync-stack.executed'])->toBe([]);
    $this->assertDatabaseCount('synchronisations', 1);
});

it('injects dependencies using the Laravel version’s nullable default behavior', function () {
    $this->writeSynchronisation('Injection', <<<'PHP'
        public function sync(\Illuminate\Contracts\Config\Repository $config, ?\DateTimeImmutable $date = null): void
        {
            app()->instance('sync-stack.injection', [$config->get('database.default'), $date === null]);
        }

        public function rollback(\Illuminate\Contracts\Config\Repository $config, ?\DateTimeImmutable $date = null): void
        {
            app()->instance('sync-stack.rollback-injection', [$config->get('database.default'), $date === null]);
        }
    PHP);

    $expectsNull = version_compare(Application::VERSION, '13.0.0', '>=');

    $this->artisan('sync:run')->assertSuccessful();
    expect($this->app['sync-stack.injection'])->toBe(['sqlite', $expectsNull]);

    $this->artisan('sync:rollback')->assertSuccessful();
    expect($this->app['sync-stack.rollback-injection'])->toBe(['sqlite', $expectsNull]);
    $this->assertDatabaseCount('synchronisations', 0);
});

it('rolls back a specific batch', function () {
    $this->writeSynchronisation('First');
    $this->artisan('sync:run')->assertSuccessful();

    $this->writeSynchronisation('Second');
    $this->artisan('sync:run')->assertSuccessful();
    $this->artisan('sync:rollback', ['--batch' => 1])->assertSuccessful();

    expect($this->app['sync-stack.rolled-back'])->toBe(['First']);
    $this->assertDatabaseCount('synchronisations', 1);
    $this->assertDatabaseHas('synchronisations', ['batch' => 2]);
});

it('rolls back a matching path', function () {
    $this->writeSynchronisation('First');
    $this->writeSynchronisation('Second');
    $this->artisan('sync:run')->assertSuccessful();
    $this->artisan('sync:rollback', ['--path' => 'First'])->assertSuccessful();

    expect($this->app['sync-stack.rolled-back'])->toBe(['First']);
    $this->assertDatabaseCount('synchronisations', 1);
    expect(DB::table('synchronisations')->value('path'))->toEndWith('_Second.php');
});
