<?php

namespace Tests\Commands;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

class MigrateProductsTest extends MigratorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('simple-commerce.content.products.collection', 'products');

        Collection::make('products')->save();
    }

    #[Test]
    public function removes_simple_commerce_fields_from_product_blueprints()
    {
        Blueprint::make('product')->setNamespace('collections.products')->setContents(['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'tax_category', 'field' => ['type' => 'text']],
            ['handle' => 'product_type', 'field' => ['type' => 'button_group']],
            ['handle' => 'is_digital_product', 'field' => ['type' => 'toggle']],
            ['handle' => 'downloadable_asset', 'field' => ['type' => 'assets']],
            ['handle' => 'download_limit', 'field' => ['type' => 'integer']],
        ]])->save();

        $this->artisan('statamic:cargo:migrate:products')->assertSuccessful();

        $fields = Blueprint::find('collections.products.product')->fields()->all()->keys();

        $this->assertContains('title', $fields);

        foreach (['tax_category', 'product_type', 'is_digital_product', 'downloadable_asset', 'download_limit'] as $field) {
            $this->assertNotContains($field, $fields);
        }
    }

    #[Test]
    public function renames_simple_commerce_fields_on_products()
    {
        Entry::make()->id('ebook')->collection('products')->data([
            'tax_category' => 'reduced',
            'product_type' => 'digital',
            'is_digital_product' => true,
            'downloadable_asset' => ['ebook.pdf'],
        ])->save();

        $this->artisan('statamic:cargo:migrate:products')->assertSuccessful();

        $entry = Entry::find('ebook');

        $this->assertEquals('reduced', $entry->get('tax_class'));
        $this->assertEquals('digital', $entry->get('type'));
        $this->assertEquals(['ebook.pdf'], $entry->get('downloads'));

        foreach (['tax_category', 'product_type', 'is_digital_product', 'downloadable_asset'] as $field) {
            $this->assertFalse($entry->has($field));
        }
    }

    #[Test]
    public function renames_downloadable_assets_on_product_variants()
    {
        Entry::make()->id('album')->collection('products')->data([
            'product_variants' => [
                'variants' => [['name' => 'Format', 'values' => ['MP3', 'FLAC']]],
                'options' => [
                    ['key' => 'MP3', 'variant' => 'MP3', 'price' => 800, 'downloadable_asset' => ['album.mp3']],
                    ['key' => 'FLAC', 'variant' => 'FLAC', 'price' => 1200],
                ],
            ],
        ])->save();

        $this->artisan('statamic:cargo:migrate:products')->assertSuccessful();

        $options = Entry::find('album')->get('product_variants')['options'];

        $this->assertEquals(['album.mp3'], $options[0]['downloads']);
        $this->assertArrayNotHasKey('downloadable_asset', $options[0]);
        $this->assertArrayNotHasKey('downloads', $options[1]);
    }
}
