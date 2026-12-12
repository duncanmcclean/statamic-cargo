<?php

namespace Tests\Commands;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

abstract class MigratorTestCase extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $basePath;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $this->basePath = __DIR__.'/__fixtures__/'.Str::kebab(class_basename(static::class));

        File::deleteDirectory($this->basePath);
        File::copyDirectory(__DIR__.'/__fixtures__/app', $this->basePath);
        File::ensureDirectoryExists($this->basePath.'/database/migrations');
        File::copy(__DIR__.'/../../config/cargo.php', $this->basePath.'/config/statamic/cargo.php');

        $app->useStoragePath($app->storagePath());
        $app->setBasePath($this->basePath);
        $app['config']->set('statamic.cargo.carts.directory', $this->basePath.'/content/cargo/carts');
        $app['config']->set('statamic.cargo.orders.directory', $this->basePath.'/content/cargo/orders');
        $app['config']->set('statamic.cargo.discounts.directory', $this->basePath.'/content/cargo/discounts');
        $app['config']->set('statamic.cargo.taxes.tax_classes.path', $this->basePath.'/content/cargo/tax-classes.yaml');
        $app['config']->set('statamic.cargo.taxes.tax_zones.path', $this->basePath.'/content/cargo/tax-zones.yaml');
    }

    protected function defineDatabaseMigrations()
    {
        // Commands publish and run their own migrations.
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->basePath);

        parent::tearDown();
    }
}
