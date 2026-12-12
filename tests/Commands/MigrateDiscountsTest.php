<?php

namespace Tests\Commands;

use DuncanMcClean\Cargo\Facades\Discount;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\YAML;

class MigrateDiscountsTest extends MigratorTestCase
{
    #[Test]
    public function migrates_percentage_coupons()
    {
        $this->writeCoupon([
            'id' => 'summer',
            'code' => 'SUMMER',
            'type' => 'percentage',
            'value' => 25,
            'valid_from' => '2025-06-01',
            'expires_at' => '2025-09-01',
            'maximum_uses' => 100,
            'minimum_cart_value' => 5000,
            'customers' => ['cj'],
            'products' => ['t-shirt'],
        ]);

        $this->artisan('statamic:cargo:migrate:discounts')->assertSuccessful();

        $discount = Discount::find('summer');

        $this->assertEquals('SUMMER', $discount->title());
        $this->assertEquals('percentage_off', $discount->type());
        $this->assertEquals(25, $discount->get('percentage_off'));
        $this->assertEquals('SUMMER', $discount->get('discount_code'));
        $this->assertEquals('2025-06-01', $discount->get('start_date'));
        $this->assertEquals('2025-09-01', $discount->get('end_date'));
        $this->assertEquals(100, $discount->get('maximum_uses'));
        $this->assertEquals(5000, $discount->get('minimum_order_value'));
        $this->assertEquals(['cj'], $discount->get('customers'));
        $this->assertEquals(['t-shirt'], $discount->get('products'));
    }

    #[Test]
    public function migrates_fixed_coupons()
    {
        $this->writeCoupon(['id' => 'tenner', 'code' => 'TENNER', 'type' => 'fixed', 'value' => 1000]);

        $this->artisan('statamic:cargo:migrate:discounts')->assertSuccessful();

        $discount = Discount::find('tenner');

        $this->assertEquals('amount_off', $discount->type());
        $this->assertEquals(1000, $discount->get('amount_off'));
    }

    #[Test]
    public function does_not_migrate_coupons_whose_code_already_exists()
    {
        Discount::make()->handle('existing')->title('Existing')->type('amount_off')->set('discount_code', 'SUMMER')->save();

        $this->writeCoupon(['id' => 'summer', 'code' => 'SUMMER', 'type' => 'percentage', 'value' => 25]);

        $this->artisan('statamic:cargo:migrate:discounts')->assertSuccessful();

        $this->assertNull(Discount::find('summer'));
    }

    #[Test]
    public function warns_when_there_are_no_coupons()
    {
        $this->artisan('statamic:cargo:migrate:discounts')
            ->expectsOutputToContain('No discounts found to migrate.')
            ->assertSuccessful();
    }

    private function writeCoupon(array $data): void
    {
        File::ensureDirectoryExists($directory = $this->basePath.'/content/simple-commerce/coupons');
        File::put("{$directory}/{$data['id']}.yaml", YAML::dump($data));
    }
}
