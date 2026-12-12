<?php

namespace Tests\Commands;

use DuncanMcClean\Cargo\Facades\Cart;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

class MigrateCartsTest extends MigratorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('simple-commerce.content.orders', [
            'repository' => 'DuncanMcClean\SimpleCommerce\Orders\EntryOrderRepository',
            'collection' => 'orders',
        ]);

        Collection::make('products')->save();
        Collection::make('orders')->save();

        Entry::make()->id('t-shirt')->collection('products')->save();
    }

    #[Test]
    public function migrates_carts_from_entries()
    {
        Entry::make()->id('abc')->collection('orders')->data([
            'order_status' => 'cart',
            'payment_status' => 'unpaid',
            'items' => [['id' => 'one', 'product' => 't-shirt', 'quantity' => 2, 'total' => 2000]],
            'grand_total' => 2500,
            'items_total' => 2000,
            'shipping_total' => 500,
            'shipping_method' => 'royal_mail',
            'shipping_name' => 'CJ Cregg',
        ])->save();

        $this->artisan('statamic:cargo:migrate:carts')->assertSuccessful();

        $cart = Cart::find('abc');

        $this->assertEquals(2500, $cart->grandTotal());
        $this->assertEquals(2000, $cart->subTotal());
        $this->assertEquals(500, $cart->shippingTotal());
        $this->assertEquals(1000, $cart->lineItems()->find('one')->unitPrice());
        $this->assertEquals(2000, $cart->lineItems()->find('one')->total());
        $this->assertEquals('royal_mail', $cart->get('shipping_method'));
        $this->assertEquals(['name' => 'CJ Cregg'], $cart->get('shipping_address'));
    }

    #[Test]
    public function does_not_migrate_orders()
    {
        Entry::make()->id('abc')->collection('orders')->data(['order_status' => 'cart', 'payment_status' => 'unpaid'])->save();
        Entry::make()->id('def')->collection('orders')->data(['order_status' => 'placed', 'payment_status' => 'paid'])->save();

        $this->artisan('statamic:cargo:migrate:carts')->assertSuccessful();

        $this->assertEquals(['abc'], Cart::all()->map->id()->all());
    }
}
