<?php

namespace Tests;

use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Events\DiscountRedeemed;
use DuncanMcClean\Cargo\Events\ProductNoStockRemaining;
use DuncanMcClean\Cargo\Events\ProductStockLow;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades;
use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Facades\Discount;
use DuncanMcClean\Cargo\Orders\Actions\CreateOrderFromCart;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Payments\Gateways\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

class CheckoutTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        Cart::forgetCurrentCart();

        FakePaymentGateway::register();
        config()->set('statamic.cargo.payments.gateways', ['fake' => []]);
    }

    #[Test]
    public function can_checkout()
    {
        $cart = $this->makeCart();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertNotNull($order = Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(OrderStatus::PaymentReceived, $order->status());
    }

    #[Test]
    public function can_checkout_a_free_cart()
    {
        $cart = $this->makeCart();

        Entry::make()->collection('products')->id('product-2')->data(['price' => 0])->save();
        $cart->lineItems([['product' => 'product-2', 'total' => 0, 'quantity' => 1]])->save();

        $this
            ->get('/!/cargo/cart/checkout')
            ->assertRedirect();

        $this->assertNotNull($order = Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(OrderStatus::PaymentReceived, $order->status());
        $this->assertEquals(0, $order->grandTotal());
    }

    #[Test]
    public function cant_checkout_with_invalid_payment_gateway()
    {
        $cart = $this->makeCart();

        $this
            ->get('/!/cargo/payments/invalid/checkout')
            ->assertNotFound();

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_a_paid_cart_without_a_payment_gateway()
    {
        $cart = $this->makeCart();

        $this
            ->get('/!/cargo/cart/checkout')
            ->assertNotFound();

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_without_a_cart()
    {
        $order = tap(Facades\Order::make()->orderNumber(1000))->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors('checkout');

        $this->assertNotNull(Facades\Order::find($order->id()));
    }

    #[Test]
    public function cant_checkout_when_the_current_cart_no_longer_exists()
    {
        $order = tap(Facades\Order::make()->orderNumber(1000))->save();

        $this
            ->withCookie('cargo-cart', 'non-existent-cart')
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors('checkout');

        $this->assertNotNull(Facades\Order::find($order->id()));
    }

    #[Test]
    public function cant_checkout_with_unavailable_payment_gateway()
    {
        UnavailablePaymentGateway::register();
        config()->set('statamic.cargo.payments.gateways', ['unavailable' => []]);

        $cart = $this->makeCart();

        $this
            ->get('/!/cargo/payments/unavailable/checkout')
            ->assertNotFound();

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_without_customer_information()
    {
        $cart = $this->makeCart();
        $cart->customer(null)->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'Order cannot be created without customer information.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_when_product_price_has_changed()
    {
        $cart = $this->makeCart();

        Entry::find('product-1')->set('price', 9000)->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'The total of your cart has changed. Please review your order before checking out.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(9000, $cart->fresh()->grandTotal());
    }

    #[Test]
    public function cant_checkout_when_discount_has_expired()
    {
        $discount = tap(Discount::make()->handle('a')->set('discount_code', 'A')->type('percentage_off')->set('percentage_off', 50))->save();

        $cart = $this->makeCart(['discount_code' => 'A']);

        $discount->set('end_date', now()->subDay()->format('Y-m-d'))->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'The total of your cart has changed. Please review your order before checking out.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(5000, $cart->fresh()->grandTotal());
    }

    #[Test]
    public function cant_checkout_without_taxable_address()
    {
        $cart = $this->makeCart();
        $cart->remove('shipping_address')->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'Order cannot be created without an address.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_physical_products_without_shipping_option()
    {
        $cart = $this->makeCart();
        $cart->remove('shipping_method')->remove('shipping_option')->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'Please select a shipping option before checking out.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function can_checkout_digital_products_without_shipping_option()
    {
        $cart = $this->makeCart();
        $cart->remove('shipping_method')->remove('shipping_option')->save();

        Entry::find('product-1')->set('type', 'digital')->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertNotNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_when_stock_is_unavilable()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->first()->product()->set('stock', 0)->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'One or more items in your cart are no longer available.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/357
     */
    #[Test]
    public function cant_checkout_when_stock_runs_out_during_checkout()
    {
        $cart = $this->makeCart();

        $product = Entry::find('product-1');
        $product->set('stock', 1)->save();

        try {
            app(CreateOrderFromCart::class)->handle($cart, new class extends FakePaymentGateway
            {
                public function process(Order $order): void
                {
                    Entry::find('product-1')->set('stock', 0)->save();

                    parent::process($order);
                }
            });

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('One or more items in your cart are no longer available.', $e->getMessage());
        }

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(0, $product->fresh()->get('stock'));
    }

    #[Test]
    public function cant_checkout_when_product_is_unpublished()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->first()->product()->published(false)->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'One or more items in your cart are no longer available.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_when_product_belongs_to_another_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_GB', 'url' => 'http://localhost/', 'attributes' => ['currency' => 'GBP']],
            'jp' => ['name' => 'Japanese', 'locale' => 'ja_JP', 'url' => 'http://localhost/jp/', 'attributes' => ['currency' => 'JPY']],
        ]);

        $cart = $this->makeCart();
        $cart->site('jp')->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertSessionHasErrors(['checkout' => 'One or more items in your cart are no longer available.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function cant_checkout_when_payment_gateway_prevents_checkout_during_processing()
    {
        PreventingPaymentGateway::register();
        config()->set('statamic.cargo.payments.gateways', ['preventing' => []]);

        $cart = $this->makeCart();

        $this
            ->get('/!/cargo/payments/preventing/checkout')
            ->assertSessionHasErrors(['checkout' => 'The amount paid does not match the order total.']);

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertTrue(PreventingPaymentGateway::$cancelledDuringCheckout);
    }

    #[Test]
    public function ensure_product_stock_field_is_updated()
    {
        Event::fake(ProductStockLow::class);

        config()->set('statamic.cargo.products.low_stock_threshold', 10);

        $cart = $this->makeCart();
        $cart->lineItems()->update(123, ['quantity' => 2]);
        $cart->save();

        $product = Entry::find('product-1');
        $product->set('stock', 10);
        $product->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertEquals(8, $product->fresh()->get('stock'));

        Event::assertDispatched(ProductStockLow::class);
    }

    #[Test]
    public function it_dispatches_no_stock_remaining_event_when_stock_is_zero()
    {
        Event::fake([ProductStockLow::class, ProductNoStockRemaining::class]);

        $cart = $this->makeCart();
        $cart->lineItems()->update(123, ['quantity' => 2]);
        $cart->save();

        $product = Entry::find('product-1');
        $product->set('stock', 2);
        $product->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertEquals(0, $product->fresh()->get('stock'));

        Event::assertDispatched(ProductStockLow::class);
        Event::assertDispatched(ProductNoStockRemaining::class);
    }

    #[Test]
    public function ensure_product_variant_stock_field_is_updated()
    {
        Event::fake(ProductStockLow::class);

        config()->set('statamic.cargo.products.low_stock_threshold', 10);

        $product = $this->makeVariantProductWithStock(stock: 10);

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $productVariant = Arr::get($product->fresh()->get('product_variants'), 'options.0');

        $this->assertEquals(8, $productVariant['stock']);

        Event::assertDispatched(ProductStockLow::class);
    }

    #[Test]
    public function it_does_not_dispatch_stock_low_event_when_variant_stock_is_above_threshold()
    {
        Event::fake([ProductStockLow::class, ProductNoStockRemaining::class]);

        config()->set('statamic.cargo.products.low_stock_threshold', 5);

        $this->makeVariantProductWithStock(stock: 10);

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        Event::assertNotDispatched(ProductStockLow::class);
        Event::assertNotDispatched(ProductNoStockRemaining::class);
    }

    #[Test]
    public function it_dispatches_no_stock_remaining_event_when_variant_stock_is_zero()
    {
        Event::fake([ProductStockLow::class, ProductNoStockRemaining::class]);

        config()->set('statamic.cargo.products.low_stock_threshold', 5);

        $product = $this->makeVariantProductWithStock(stock: 2);

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertEquals(0, Arr::get($product->fresh()->get('product_variants'), 'options.0.stock'));

        Event::assertDispatched(ProductStockLow::class, fn ($event) => $event->product->key() === 'Red' && $event->product->stock() === 0);
        Event::assertDispatched(ProductNoStockRemaining::class, fn ($event) => $event->product->key() === 'Red');
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    public function stock_is_restored_when_order_is_cancelled()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->update(123, ['quantity' => 2]);
        $cart->save();

        $product = Entry::find('product-1');
        $product->set('stock', 10);
        $product->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertEquals(8, $product->fresh()->get('stock'));

        Facades\Order::query()->where('cart', $cart->id())->first()->status(OrderStatus::Cancelled)->save();

        $this->assertEquals(10, $product->fresh()->get('stock'));
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    public function product_variant_stock_is_restored_when_order_is_cancelled()
    {
        $product = $this->makeVariantProductWithStock(stock: 10);

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertEquals(8, Arr::get($product->fresh()->get('product_variants'), 'options.0.stock'));

        Facades\Order::query()->first()->status(OrderStatus::Cancelled)->save();

        $this->assertEquals(10, Arr::get($product->fresh()->get('product_variants'), 'options.0.stock'));
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    public function stock_is_updated_again_when_cancelled_order_is_reinstated()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->update(123, ['quantity' => 2]);
        $cart->save();

        $product = Entry::find('product-1');
        $product->set('stock', 10);
        $product->save();

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $order = Facades\Order::query()->where('cart', $cart->id())->first();

        $order->status(OrderStatus::Cancelled)->save();
        $this->assertEquals(10, $product->fresh()->get('stock'));

        $order->status(OrderStatus::PaymentReceived)->save();
        $this->assertEquals(8, $product->fresh()->get('stock'));

        $order->status(OrderStatus::Cancelled)->save();
        $this->assertEquals(10, $product->fresh()->get('stock'));
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    public function stock_is_not_restored_when_order_is_created_as_cancelled()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->update(123, ['quantity' => 2]);
        $cart->save();

        $product = Entry::find('product-1');
        $product->set('stock', 10);
        $product->save();

        Facades\Order::makeFromCart($cart)->status(OrderStatus::Cancelled)->save();

        $this->assertEquals(10, $product->fresh()->get('stock'));
    }

    #[Test]
    public function it_dispatches_discount_redeemed_event_and_updates_redemption_counts()
    {
        Event::fake(DiscountRedeemed::class);

        Discount::make()->handle('a')->type('percentage_off')->set('percentage_off', 50)->save();
        Discount::make()->handle('b')->set('discount_code', 'B')->type('amount_off')->set('amount_off', 100)->set('redemptions_count', 50)->save();

        $cart = $this->makeCart(['discount_code' => 'B']);

        $this
            ->get('/!/cargo/payments/fake/checkout')
            ->assertRedirect();

        $this->assertNotNull($order = Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(OrderStatus::PaymentReceived, $order->status());

        $this->assertEquals(Discount::find('a')->get('redemptions_count'), 1);
        Event::assertDispatched(DiscountRedeemed::class, fn ($event) => $event->discount->id() === 'a');

        $this->assertEquals(Discount::find('b')->get('redemptions_count'), 51);
        Event::assertDispatched(DiscountRedeemed::class, fn ($event) => $event->discount->id() === 'b');
    }

    #[Test]
    public function action_throws_prevent_checkout_exception_when_discount_has_been_used_up()
    {
        Event::fake(DiscountRedeemed::class);

        Discount::make()->handle('a')->set('discount_code', 'A')->type('amount_off')->set('amount_off', 100)->set('maximum_uses', 1)->save();

        $cart = $this->makeCart(['discount_code' => 'A']);

        try {
            app(CreateOrderFromCart::class)->handle($cart, new class extends FakePaymentGateway
            {
                public function process(Order $order): void
                {
                    Discount::find('a')->set('redemptions_count', 1)->save();

                    parent::process($order);
                }
            });

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('One or more discounts in your cart are no longer available.', $e->getMessage());
        }

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals(1, Discount::find('a')->get('redemptions_count'));
        Event::assertNotDispatched(DiscountRedeemed::class);
    }

    #[Test]
    public function discount_redemptions_are_restored_when_payment_gateway_prevents_checkout_during_processing()
    {
        Event::fake(DiscountRedeemed::class);

        Discount::make()->handle('a')->set('discount_code', 'A')->type('amount_off')->set('amount_off', 100)->set('maximum_uses', 1)->save();

        $cart = $this->makeCart(['discount_code' => 'A']);

        try {
            app(CreateOrderFromCart::class)->handle($cart, new PreventingPaymentGateway);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout) {
        }

        $this->assertEquals(0, Discount::find('a')->get('redemptions_count', 0));
        Event::assertNotDispatched(DiscountRedeemed::class);
    }

    #[Test]
    public function action_creates_order_from_cart()
    {
        $cart = $this->makeCart();

        $order = app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);

        $this->assertNotNull($order);
        $this->assertEquals($cart->id(), $order->cart());
        $this->assertEquals($cart->grandTotal(), $order->grandTotal());
    }

    #[Test]
    public function action_returns_existing_order_if_one_already_exists()
    {
        $cart = $this->makeCart();

        $existingOrder = tap(Facades\Order::makeFromCart($cart))->save();

        $order = app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);

        $this->assertEquals($existingOrder->id(), $order->id());
    }

    #[Test]
    public function action_throws_exception_when_payment_gateway_argument_is_null_for_paid_cart()
    {
        $cart = $this->makeCart();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The $paymentGateway argument is required for paid carts.');

        app(CreateOrderFromCart::class)->handle($cart);
    }

    #[Test]
    public function action_throws_prevent_checkout_exception_when_stock_unavailable()
    {
        $cart = $this->makeCart();
        $cart->lineItems()->first()->product()->set('stock', 0)->save();

        $this->expectException(PreventCheckout::class);

        app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);
    }

    #[Test]
    public function action_throws_prevent_checkout_exception_without_address()
    {
        $cart = $this->makeCart();
        $cart->remove('shipping_address')->save();

        $this->expectException(PreventCheckout::class);

        app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);
    }

    #[Test]
    public function action_throws_prevent_checkout_exception_without_customer()
    {
        $cart = $this->makeCart();
        $cart->customer(null)->save();

        $this->expectException(PreventCheckout::class);

        app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);
    }

    #[Test]
    public function action_deletes_order_when_payment_gateway_prevents_checkout_during_processing()
    {
        $cart = $this->makeCart();

        try {
            app(CreateOrderFromCart::class)->handle($cart, new PreventingPaymentGateway);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('The amount paid does not match the order total.', $e->getMessage());
        }

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
    }

    #[Test]
    public function action_deletes_order_without_cancelling_payment_when_payment_gateway_throws_during_processing()
    {
        $cart = $this->makeCart();

        try {
            app(CreateOrderFromCart::class)->handle($cart, new ThrowingPaymentGateway);

            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertEquals('Could not connect to the payment provider.', $e->getMessage());
        }

        $this->assertNull(Facades\Order::query()->where('cart', $cart->id())->first());
        $this->assertFalse(ThrowingPaymentGateway::$cancelled);

        $order = app(CreateOrderFromCart::class)->handle($cart, new FakePaymentGateway);

        $this->assertEquals(OrderStatus::PaymentReceived, $order->status());
    }

    #[Test]
    public function order_status_is_not_overwritten_when_webhook_fires_during_process()
    {
        $cart = $this->makeCart();

        $order = app(CreateOrderFromCart::class)->handle($cart, new WebhookRacingPaymentGateway);

        $this->assertEquals(OrderStatus::PaymentReceived, $order->fresh()->status());
    }

    private function makeCart(array $data = [])
    {
        $collection = tap(Collection::make('products'))->save();
        Entry::make()->collection('products')->id('product-1')->data(['price' => 5000])->save();

        $collection->entryBlueprint()->ensureField('stock', [
            'type' => 'integer',
        ])->save();

        $cart = Cart::make()
            ->customer(['name' => 'John Doe', 'email' => 'john.doe@example.com'])
            ->lineItems([['id' => '123', 'product' => 'product-1', 'total' => 5000, 'quantity' => 1]])
            ->merge([
                'shipping_address' => [
                    'line_1' => '123 Fake St',
                    'city' => 'Fakeville',
                    'postcode' => 'FA 1234',
                    'country' => 'GBR',
                    'state' => 'GLG',
                ],
                'shipping_method' => 'free_shipping',
                'shipping_option' => 'free_shipping',
                ...$data,
            ]);

        $cart->save();

        Cart::setCurrent($cart);

        return $cart;
    }

    private function makeVariantProductWithStock(int $stock)
    {
        $cart = $this->makeCart();

        $product = Entry::find('product-1');
        $product->set('product_variants', [
            'variants' => [['name' => 'Colour', 'values' => ['Red']]],
            'options' => [['key' => 'Red', 'variant' => 'Red', 'price' => 2550, 'stock' => $stock]],
        ]);
        $product->save();

        $product->blueprint()->ensureField('product_variants', [
            'type' => 'product_variants',
            'option_fields' => [
                [
                    'handle' => 'stock',
                    'field' => ['type' => 'integer'],
                ],
            ],
        ])->save();

        $cart->lineItems([['id' => '123', 'product' => 'product-1', 'variant' => 'Red', 'quantity' => 2]])->save();

        return $product;
    }
}

class FakePaymentGateway extends PaymentGateway
{
    public static $handle = 'fake';

    public function setup(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): array
    {
        //

        return [];
    }

    public function process(Order $order): void
    {
        // Normally, this would be updated in the webhook, but for the sake of demonstration, we'll just update it here.
        $order->status(OrderStatus::PaymentReceived)->save();
    }

    public function capture(Order $order): void
    {
        //
    }

    public function cancel(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): void
    {
        //
    }

    public function webhook(Request $request): Response
    {
        //

        return response();
    }

    public function refund(Order $order, int $amount): void
    {
        //
    }
}

class UnavailablePaymentGateway extends FakePaymentGateway
{
    public static $handle = 'unavailable';

    public function isAvailable(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): bool
    {
        return false;
    }
}

class WebhookRacingPaymentGateway extends PaymentGateway
{
    public static $handle = 'webhook_racing';

    public function setup(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): array
    {
        return [];
    }

    public function process(Order $order): void
    {
        // Simulate the webhook arriving during process() and updating the order
        // status via a separate object instance, like Stripe's webhook would in
        // a separate HTTP request (especially with the Eloquent driver).
        $webhookOrder = clone $order;
        $webhookOrder->status(OrderStatus::PaymentReceived)->save();
    }

    public function capture(Order $order): void
    {
        //
    }

    public function cancel(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): void
    {
        //
    }

    public function webhook(Request $request): Response
    {
        return response();
    }

    public function refund(Order $order, int $amount): void
    {
        //
    }
}

class PreventingPaymentGateway extends PaymentGateway
{
    public static $handle = 'preventing';

    public static bool $cancelledDuringCheckout = false;

    public function setup(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): array
    {
        return [];
    }

    public function process(Order $order): void
    {
        throw new PreventCheckout('The amount paid does not match the order total.');
    }

    public function capture(Order $order): void
    {
        //
    }

    public function cancel(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): void
    {
        static::$cancelledDuringCheckout = ! Cache::lock("cart:{$cart->id()}:checkout")->get();
    }

    public function webhook(Request $request): Response
    {
        return response();
    }

    public function refund(Order $order, int $amount): void
    {
        //
    }
}

class ThrowingPaymentGateway extends PaymentGateway
{
    public static $handle = 'throwing';

    public static bool $cancelled = false;

    public function setup(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): array
    {
        return [];
    }

    public function process(Order $order): void
    {
        throw new RuntimeException('Could not connect to the payment provider.');
    }

    public function capture(Order $order): void
    {
        //
    }

    public function cancel(\DuncanMcClean\Cargo\Contracts\Cart\Cart $cart): void
    {
        static::$cancelled = true;
    }

    public function webhook(Request $request): Response
    {
        return response();
    }

    public function refund(Order $order, int $amount): void
    {
        //
    }
}
