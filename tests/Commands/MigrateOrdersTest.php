<?php

namespace Tests\Commands;

use DuncanMcClean\Cargo\Facades\Discount;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Orders\Eloquent\OrderModel;
use Illuminate\Database\Schema\Blueprint as SchemaBlueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Facades\YAML;

class MigrateOrdersTest extends MigratorTestCase
{
    #[Test]
    public function migrates_orders_from_entries()
    {
        $this->useEntryOrders();

        User::make()->id('cj')->email('cj.cregg@whitehouse.gov')->save();

        $this->makeOrderEntry('abc', [
            'order_number' => 1001,
            'order_date' => '2025-08-18 10:00:00',
            'customer' => 'cj',
            'grand_total' => 2700,
            'items_total' => 2000,
            'tax_total' => 400,
            'shipping_total' => 500,
            'coupon_total' => 200,
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $order = Order::find('abc');

        $this->assertEquals(1001, $order->orderNumber());
        $this->assertEquals('2025-08-18 10:00:00', $order->date()->format('Y-m-d H:i:s'));
        $this->assertEquals('payment_received', $order->status()->value);
        $this->assertEquals('cj', $order->customer()->id());
        $this->assertEquals('default', $order->site()->handle());
        $this->assertEquals(2700, $order->grandTotal());
        $this->assertEquals(2000, $order->subTotal());
        $this->assertEquals(400, $order->taxTotal());
        $this->assertEquals(500, $order->shippingTotal());
        $this->assertEquals(200, $order->discountTotal());
    }

    #[Test]
    #[DataProvider('statusProvider')]
    public function maps_order_statuses(string $orderStatus, string $paymentStatus, string $expectedStatus)
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', ['order_status' => $orderStatus, 'payment_status' => $paymentStatus]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $this->assertEquals($expectedStatus, Order::find('abc')->status()->value);
    }

    public static function statusProvider(): array
    {
        return [
            'placed and paid' => ['placed', 'paid', 'payment_received'],
            'placed and unpaid' => ['placed', 'unpaid', 'payment_pending'],
            'dispatched' => ['dispatched', 'paid', 'shipped'],
            'delivered' => ['delivered', 'paid', 'delivered'],
            'cancelled' => ['cancelled', 'refunded', 'cancelled'],
        ];
    }

    #[Test]
    public function does_not_migrate_carts()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', ['order_number' => 1001]);
        $this->makeOrderEntry('def', ['order_status' => 'cart', 'payment_status' => 'unpaid']);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $this->assertEquals(['abc'], Order::all()->map->id()->all());
    }

    #[Test]
    public function migrates_line_item_unit_prices()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', [
            'items' => [
                ['id' => 'one', 'product' => 't-shirt', 'quantity' => 2, 'total' => 2000],
                ['id' => 'two', 'product' => 'hoodie', 'quantity' => 3, 'total' => 4500],
                ['id' => 'three', 'product' => 'hoodie', 'quantity' => 0, 'total' => 0],
            ],
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $lineItems = Order::find('abc')->lineItems();

        $this->assertEquals(1000, $lineItems->find('one')->unitPrice());
        $this->assertEquals(2000, $lineItems->find('one')->total());
        $this->assertEquals(1500, $lineItems->find('two')->unitPrice());
        $this->assertEquals(4500, $lineItems->find('two')->total());
        $this->assertEquals(0, $lineItems->find('three')->unitPrice());
    }

    #[Test]
    public function migrates_line_item_tax_and_metadata()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', [
            'items' => [
                [
                    'id' => 'one',
                    'product' => 't-shirt',
                    'variant' => ['variant' => 'Red_Large', 'product' => 't-shirt'],
                    'quantity' => 1,
                    'total' => 1000,
                    'tax' => ['amount' => 200, 'rate' => 20, 'price_includes_tax' => true],
                    'metadata' => ['engraving' => 'Hello', 'download_history' => [['timestamp' => 1700000000], ['timestamp' => 1700000100]]],
                ],
            ],
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $lineItem = Order::find('abc')->lineItems()->find('one');

        $this->assertEquals('Red_Large', $lineItem->variant);
        $this->assertEquals([['rate' => 20, 'description' => 'Unknown', 'zone' => 'Unknown', 'amount' => 200]], $lineItem->get('tax_breakdown'));
        $this->assertEquals('Hello', $lineItem->get('engraving'));
        $this->assertEquals(2, $lineItem->get('download_count'));
    }

    #[Test]
    public function migrates_addresses()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', [
            'shipping_name' => 'CJ Cregg',
            'shipping_address_line1' => '1600 Pennsylvania Avenue NW',
            'shipping_city' => 'Washington',
            'shipping_postal_code' => '20500',
            'shipping_country' => 'US',
            'shipping_region' => 'us-dc',
            'use_shipping_address_for_billing' => true,
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $address = [
            'name' => 'CJ Cregg',
            'line_1' => '1600 Pennsylvania Avenue NW',
            'city' => 'Washington',
            'postcode' => '20500',
            'country' => 'USA',
            'state' => 'DC',
        ];

        $order = Order::find('abc');

        $this->assertEquals($address, $order->get('shipping_address'));
        $this->assertEquals($address, $order->get('billing_address'));
    }

    #[Test]
    public function migrates_separate_billing_addresses()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', [
            'billing_name' => 'Toby Ziegler',
            'billing_address_line1' => '1 Main Street',
            'billing_address_line2' => 'Apartment 2',
            'billing_city' => 'Manchester',
            'billing_postal_code' => '03101',
            'billing_country' => 'US',
            'billing_region' => 'us-nh',
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $this->assertEquals([
            'name' => 'Toby Ziegler',
            'line_1' => '1 Main Street',
            'line_2' => 'Apartment 2',
            'city' => 'Manchester',
            'postcode' => '03101',
            'country' => 'USA',
            'state' => 'NH',
        ], Order::find('abc')->get('billing_address'));
    }

    #[Test]
    public function migrates_payment_shipping_and_discount_details()
    {
        $this->useEntryOrders();

        Discount::make()->handle('summer')->title('Summer')->type('percentage_off')->set('discount_code', 'SUMMER')->save();

        $this->makeOrderEntry('abc', [
            'gateway' => ['use' => 'stripe', 'data' => ['id' => 'pi_123']],
            'shipping_method' => 'royal_mail',
            'shipping_total' => 500,
            'shipping_tax' => ['amount' => 100, 'rate' => 20],
            'coupon' => 'summer',
            'coupon_total' => 250,
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $order = Order::find('abc');

        $this->assertEquals('stripe', $order->get('payment_gateway'));
        $this->assertEquals('pi_123', $order->get('stripe_payment_intent'));
        $this->assertEquals('royal_mail', $order->get('shipping_method'));
        $this->assertEquals(['name' => 'royal_mail', 'handle' => 'royal_mail', 'price' => 500], $order->get('shipping_option'));
        $this->assertEquals([['rate' => 20, 'description' => 'Unknown', 'zone' => 'Unknown', 'amount' => 100]], $order->get('shipping_tax_breakdown'));
        $this->assertEquals([['discount' => 'summer', 'description' => 'SUMMER', 'amount' => 250]], $order->get('discounts'));
        $this->assertEquals('SUMMER', $order->get('discount_code'));
    }

    #[Test]
    public function migrates_status_log_to_timeline_events()
    {
        $this->useEntryOrders();

        $this->makeOrderEntry('abc', [
            'status_log' => [
                ['status' => 'placed', 'timestamp' => 1700000000, 'data' => []],
                ['status' => 'paid', 'timestamp' => 1700000100, 'data' => []],
                ['status' => 'dispatched', 'timestamp' => 1700000200, 'data' => []],
            ],
        ]);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $timelineEvents = Order::find('abc')->get('timeline_events');

        $this->assertEquals(['datetime' => '2023-11-14 22:13:20', 'type' => 'order_created'], $timelineEvents[0]);
        $this->assertEquals([
            'datetime' => '2023-11-14 22:15:00',
            'type' => 'order_status_changed',
            'metadata' => ['Original Status' => 'payment_pending', 'New Status' => 'payment_received'],
        ], $timelineEvents[1]);
        $this->assertEquals([
            'datetime' => '2023-11-14 22:16:40',
            'type' => 'order_status_changed',
            'metadata' => ['Original Status' => 'payment_received', 'New Status' => 'shipped'],
        ], $timelineEvents[2]);
    }

    #[Test]
    public function migrates_custom_fields()
    {
        $this->useEntryOrders();

        Blueprint::make('order')->setNamespace('collections.orders')->setContents(['fields' => [
            ['handle' => 'order_number', 'field' => ['type' => 'integer']],
            ['handle' => 'items', 'field' => ['type' => 'grid']],
            ['handle' => 'gift_message', 'field' => ['type' => 'textarea']],
        ]])->save();

        $this->makeOrderEntry('abc', ['gift_message' => 'Happy birthday!']);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $this->assertEquals('Happy birthday!', Order::find('abc')->get('gift_message'));
        $this->assertTrue(Order::blueprint()->hasField('gift_message'));
        $this->assertFalse(Order::blueprint()->hasField('items'));
    }

    #[Test]
    public function migrates_orders_from_the_database()
    {
        config()->set('simple-commerce.content.orders.repository', 'DuncanMcClean\SimpleCommerce\Orders\EloquentOrderRepository');

        Blueprint::addNamespace('runway', $directory = $this->basePath.'/resources/blueprints/runway');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/orders.yaml', YAML::dump(['fields' => [
            ['handle' => 'order_number', 'field' => ['type' => 'integer']],
        ]]));

        Schema::create('orders', function (SchemaBlueprint $table) {
            $table->id();
            $table->integer('order_number');
            $table->string('order_status');
            $table->string('payment_status');
            $table->string('customer_id')->nullable();
            $table->json('items')->nullable();
            $table->integer('grand_total')->default(0);
            $table->integer('items_total')->default(0);
            $table->integer('tax_total')->default(0);
            $table->integer('shipping_total')->default(0);
            $table->integer('coupon_total')->default(0);
            $table->json('gateway')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('status_log', function (SchemaBlueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('status');
            $table->unsignedBigInteger('timestamp');
            $table->json('data')->nullable();
        });

        DB::table('orders')->insert([
            [
                'order_number' => 1001,
                'order_status' => 'placed',
                'payment_status' => 'paid',
                'customer_id' => 'cj',
                'items' => json_encode([['id' => 'one', 'product' => 't-shirt', 'quantity' => 2, 'total' => 2000]]),
                'grand_total' => 2000,
                'items_total' => 2000,
                'gateway' => json_encode(['use' => 'mollie', 'data' => ['id' => 'tr_123']]),
                'data' => json_encode(['shipping_name' => 'CJ Cregg']),
            ],
            [
                'order_number' => 1002,
                'order_status' => 'cart',
                'payment_status' => 'unpaid',
                'customer_id' => null,
                'items' => json_encode([]),
                'grand_total' => 0,
                'items_total' => 0,
                'gateway' => null,
                'data' => json_encode([]),
            ],
        ]);

        User::make()->id('cj')->email('cj.cregg@whitehouse.gov')->save();

        DB::table('status_log')->insert(['order_id' => 1, 'status' => 'placed', 'timestamp' => 1700000000, 'data' => '[]']);

        $this->artisan('statamic:cargo:migrate:orders')->assertSuccessful();

        $this->assertEquals(1, OrderModel::query()->count());

        $order = Order::find(1);

        $this->assertEquals(1001, $order->orderNumber());
        $this->assertEquals('payment_received', $order->status()->value);
        $this->assertEquals('2023-11-14 22:13:20', $order->date()->format('Y-m-d H:i:s'));
        $this->assertEquals('cj', $order->customer()->id());
        $this->assertEquals(1000, $order->lineItems()->find('one')->unitPrice());
        $this->assertEquals('tr_123', $order->get('mollie_payment_id'));
        $this->assertEquals(['name' => 'CJ Cregg'], $order->get('shipping_address'));
    }

    #[Test]
    public function importing_orders_into_the_database_does_not_shift_dates()
    {
        config()->set('app.timezone', 'Europe/Berlin');
        date_default_timezone_set('Europe/Berlin');

        $date = Carbon::parse('2025-08-18 10:00:00', 'UTC');

        Order::make()
            ->id('abc')
            ->orderNumber(1001)
            ->date($date)
            ->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@whitehouse.gov'])
            ->save();

        $this->artisan('statamic:cargo:database-orders', ['--import' => true])->assertSuccessful();

        $this->assertTrue(OrderModel::find('abc')->date->equalTo($date));
    }

    private function useEntryOrders(): void
    {
        config()->set('simple-commerce.content.orders', [
            'repository' => 'DuncanMcClean\SimpleCommerce\Orders\EntryOrderRepository',
            'collection' => 'orders',
        ]);

        Collection::make('products')->save();
        Collection::make('orders')->save();

        Entry::make()->id('t-shirt')->collection('products')->save();
        Entry::make()->id('hoodie')->collection('products')->save();
    }

    private function makeOrderEntry(string $id, array $data): void
    {
        Entry::make()->id($id)->collection('orders')->data([
            'order_status' => 'placed',
            'payment_status' => 'paid',
            ...$data,
        ])->save();
    }
}
