<?php

use Illuminate\Support\Facades\Schema;

it('generates a migration that creates and drops the synchronisations table', function () {
    $this->artisan('sync:migrate', [
        '--path' => $this->testDirectory.'/migrations',
        '--realpath' => true,
    ])->assertSuccessful();

    $files = glob($this->testDirectory.'/migrations/*_create_synchronisations_table.php');
    expect($files)->toHaveCount(1);

    $migration = require $files[0];
    $migration->up();

    expect(Schema::hasColumns('synchronisations', ['id', 'path', 'batch']))->toBeTrue();

    $migration->down();

    expect(Schema::hasTable('synchronisations'))->toBeFalse();
});

it('accepts a migration path relative to the application base', function () {
    $path = basename($this->testDirectory).'/migrations';

    $this->artisan('sync:migrate', ['--path' => $path])->assertSuccessful();

    expect(glob(base_path($path).'/*_create_synchronisations_table.php'))->toHaveCount(1);
});
