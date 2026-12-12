<?php

namespace Tests\Commands;

use DuncanMcClean\Cargo\Facades\TaxClass;
use DuncanMcClean\Cargo\Facades\TaxZone;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\YAML;

class MigrateTaxesTest extends MigratorTestCase
{
    #[Test]
    public function migrates_the_basic_tax_engine()
    {
        config()->set('simple-commerce.tax_engine', 'DuncanMcClean\SimpleCommerce\Tax\BasicTaxEngine');
        config()->set('simple-commerce.tax_engine_config', ['rate' => 15, 'included_in_prices' => false]);

        $this->artisan('statamic:cargo:migrate:taxes')->assertSuccessful();

        $this->assertEquals('General', TaxClass::find('general')->get('title'));
        $this->assertEquals('everywhere', TaxZone::find('international')->get('type'));
        $this->assertEquals(['general' => 15], TaxZone::find('international')->rates()->all());
        $this->assertFalse((include config_path('statamic/cargo.php'))['taxes']['price_includes_tax']);
    }

    #[Test]
    public function migrates_tax_categories_to_tax_classes()
    {
        $this->useStandardTaxEngine();

        Collection::make('products')->save();
        Entry::make()->id('book')->collection('products')->data(['tax_category' => 'reduced'])->save();

        $this->writeYaml('tax-categories/reduced.yaml', ['id' => 'reduced', 'name' => 'Reduced', 'description' => 'Books and newspapers']);

        $this->artisan('statamic:cargo:migrate:taxes')->assertSuccessful();

        $this->assertEquals('Reduced', TaxClass::find('reduced')->get('title'));
        $this->assertEquals('Books and newspapers', TaxClass::find('reduced')->get('description'));
        $this->assertEquals('reduced', Entry::find('book')->get('tax_class'));
        $this->assertFalse(Entry::find('book')->has('tax_category'));
    }

    #[Test]
    public function does_not_overwrite_existing_tax_classes()
    {
        $this->useStandardTaxEngine();

        Collection::make('products')->save();
        TaxClass::make()->handle('reduced')->set('title', 'Reduced Rate')->save();

        $this->writeYaml('tax-categories/reduced.yaml', ['id' => 'reduced', 'name' => 'Reduced']);

        $this->artisan('statamic:cargo:migrate:taxes')->assertSuccessful();

        $this->assertEquals('Reduced Rate', TaxClass::find('reduced')->get('title'));
    }

    #[Test]
    public function migrates_tax_zones()
    {
        $this->useStandardTaxEngine();

        $this->writeYaml('tax-zones/everywhere.yaml', ['id' => 'everywhere', 'name' => 'Everywhere']);
        $this->writeYaml('tax-zones/uk.yaml', ['id' => 'uk', 'name' => 'UK', 'country' => 'GB']);
        $this->writeYaml('tax-zones/california.yaml', ['id' => 'california', 'name' => 'California', 'country' => 'US', 'region' => 'us-ca']);

        $this->artisan('statamic:cargo:migrate:taxes')->assertSuccessful();

        $this->assertEquals('Everywhere', TaxZone::find('everywhere')->get('title'));
        $this->assertEquals('everywhere', TaxZone::find('everywhere')->get('type'));
        $this->assertEquals('countries', TaxZone::find('uk')->get('type'));
        $this->assertEquals(['GBR'], TaxZone::find('uk')->get('countries'));
        $this->assertNull(TaxZone::find('uk')->get('states'));
        $this->assertEquals('states', TaxZone::find('california')->get('type'));
        $this->assertEquals(['USA'], TaxZone::find('california')->get('countries'));
        $this->assertEquals(['CA'], TaxZone::find('california')->get('states'));
    }

    #[Test]
    public function migrates_tax_rates()
    {
        $this->useStandardTaxEngine();

        $this->writeYaml('tax-categories/standard.yaml', ['id' => 'standard', 'name' => 'Standard']);
        $this->writeYaml('tax-categories/reduced.yaml', ['id' => 'reduced', 'name' => 'Reduced']);
        $this->writeYaml('tax-zones/uk.yaml', ['id' => 'uk', 'name' => 'UK', 'country' => 'GB']);
        $this->writeYaml('tax-rates/uk-standard.yaml', ['id' => 'uk-standard', 'name' => 'Standard', 'rate' => 20, 'category' => 'standard', 'zone' => 'uk']);
        $this->writeYaml('tax-rates/uk-reduced.yaml', ['id' => 'uk-reduced', 'name' => 'Reduced', 'rate' => '7.5', 'category' => 'reduced', 'zone' => 'uk']);
        $this->writeYaml('tax-rates/deleted-zone.yaml', ['id' => 'deleted-zone', 'name' => 'Deleted', 'rate' => 10, 'category' => 'standard', 'zone' => 'deleted']);

        $this->artisan('statamic:cargo:migrate:taxes')->assertSuccessful();

        $this->assertEquals(['standard' => 20, 'reduced' => 7.5], TaxZone::find('uk')->rates()->all());
        $this->assertNull(TaxZone::find('deleted'));
    }

    private function useStandardTaxEngine(): void
    {
        config()->set('simple-commerce.tax_engine', 'DuncanMcClean\SimpleCommerce\Tax\Standard\TaxEngine');

        foreach (['tax-categories', 'tax-zones', 'tax-rates'] as $directory) {
            File::ensureDirectoryExists($this->basePath.'/content/simple-commerce/'.$directory);
        }
    }

    private function writeYaml(string $path, array $data): void
    {
        File::put($this->basePath.'/content/simple-commerce/'.$path, YAML::dump($data));
    }
}
