<?php

namespace Tests\Payments;

use DuncanMcClean\Cargo\Contracts\Orders\Order as OrderContract;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Payments\Gateways\Mollie;
use Exception;
use Mockery;
use Mollie\Api\Fake\MockMollieClient;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\CreatePaymentRefundRequest;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\Http\Requests\UpdatePaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\Refund;
use Mollie\Api\Types\PaymentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

#[Group('payments')]
class MollieTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    private MollieApiClient $mollie;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('statamic.cargo.payments.gateways', ['mollie' => [
            'api_key' => env('MOLLIE_KEY', 'test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'),
            'profile_id' => env('MOLLIE_PROFILE_ID'),
        ]]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Mollie enforces strict rate limits, so we need to sleep between tests to avoid hitting them.
        if (env('MOLLIE_KEY')) {
            sleep(2);
        }
    }

    #[Test]
    public function it_can_setup_a_payment()
    {
        $this->useMollieApi();

        $cart = $this->makeCartWithGuestCustomer();

        $setup = (new Mollie)->setup($cart);

        $this->assertArrayHasKey('checkout_url', $setup);

        $cart->fresh();

        $this->assertNotNull($cart->get('mollie_payment_id'));

        $payment = $this->mollie->payments->get($cart->get('mollie_payment_id'));

        $this->assertEquals(config('app.name'), $payment->description);
        $this->assertEquals('10.00', $payment->amount->value);
        $this->assertEquals($cart->id(), $payment->metadata->cart_id);

        $this->assertEquals([
            [
                'description' => 'Foobar',
                'type' => 'physical',
                'quantity' => 1,
                'unitPrice' => ['value' => '10.00', 'currency' => 'GBP'],
                'vatRate' => '20.00',
                'vatAmount' => ['value' => '1.67', 'currency' => 'GBP'],
                'totalAmount' => ['value' => '10.00', 'currency' => 'GBP'],
            ],
        ], json_decode(json_encode($payment->lines), true));
    }

    #[Test]
    public function it_can_setup_a_payment_when_prices_exclude_tax()
    {
        $this->useMollieApi();

        config()->set('statamic.cargo.taxes.price_includes_tax', false);

        $cart = $this->makeCartWithGuestCustomer()
            ->grandTotal(1200)
            ->lineItems([
                [
                    'product' => 'product-id',
                    'quantity' => 1,
                    'unit_price' => 1000,
                    'sub_total' => 1000,
                    'tax_total' => 200,
                    'tax_breakdown' => [['rate' => 20, 'amount' => 200]],
                    'total' => 1200,
                ],
            ]);

        $cart->saveWithoutRecalculating();

        (new Mollie)->setup($cart);

        $payment = $this->mollie->payments->get($cart->fresh()->get('mollie_payment_id'));

        $this->assertEquals([
            [
                'description' => 'Foobar',
                'type' => 'physical',
                'quantity' => 1,
                'unitPrice' => ['value' => '12.00', 'currency' => 'GBP'],
                'vatRate' => '20.00',
                'vatAmount' => ['value' => '2.00', 'currency' => 'GBP'],
                'totalAmount' => ['value' => '12.00', 'currency' => 'GBP'],
            ],
        ], json_decode(json_encode($payment->lines), true));
    }

    #[Test]
    public function it_can_setup_a_payment_with_discounted_line()
    {
        $this->useMollieApi();

        $cart = $this->makeCartWithGuestCustomer()
            ->grandTotal(900)
            ->lineItems([
                [
                    'product' => 'product-id',
                    'quantity' => 1,
                    'discount_total' => 100,
                    'unit_price' => 1000,
                    'sub_total' => 1000,
                    'tax_total' => 150,
                    'tax_breakdown' => [['rate' => 20, 'amount' => 150]],
                    'total' => 900,
                ],
            ]);

        $cart->saveWithoutRecalculating();

        (new Mollie)->setup($cart);

        $payment = $this->mollie->payments->get($cart->fresh()->get('mollie_payment_id'));

        $this->assertEquals([
            [
                'description' => 'Foobar',
                'type' => 'physical',
                'quantity' => 1,
                'unitPrice' => ['value' => '10.00', 'currency' => 'GBP'],
                'vatRate' => '20.00',
                'vatAmount' => ['value' => '1.50', 'currency' => 'GBP'],
                'discountAmount' => ['value' => '1.00', 'currency' => 'GBP'],
                'totalAmount' => ['value' => '9.00', 'currency' => 'GBP'],
            ],
        ], json_decode(json_encode($payment->lines), true));
    }

    #[Test]
    public function selected_shipping_option_is_added_as_a_payment_line()
    {
        $this->useMollieApi();

        $cart = $this->makeCartWithGuestCustomer();
        $cart->merge(['shipping_method' => 'free_shipping', 'shipping_option' => 'free_shipping'])->save();

        (new Mollie)->setup($cart);

        $payment = $this->mollie->payments->get($cart->fresh()->get('mollie_payment_id'));

        $this->assertEquals([
            'description' => 'Free Shipping',
            'type' => 'shipping_fee',
            'quantity' => 1,
            'unitPrice' => ['value' => '0.00', 'currency' => 'GBP'],
            'vatRate' => '0.00',
            'vatAmount' => ['value' => '0.00', 'currency' => 'GBP'],
            'totalAmount' => ['value' => '0.00', 'currency' => 'GBP'],
        ], json_decode(json_encode($payment->lines), true)[1]);
    }

    #[Test]
    public function addresses_are_added_to_payments()
    {
        $this->useMollieApi();

        $cart = $this->makeCartWithGuestCustomer();

        $cart->data([
            'shipping_address' => [
                'line_1' => '123 Fake St',
                'city' => 'Fakeville',
                'postcode' => 'FA 1234',
                'country' => 'USA',
                'state' => 'CA',
            ],
            'billing_address' => [
                'line_1' => '123 Fake Road',
                'city' => 'Faketown',
                'postcode' => 'FA 5678',
                'country' => 'USA',
                'state' => 'CA',
            ],
        ])->save();

        (new Mollie)->setup($cart);

        $payment = $this->mollie->payments->get($cart->fresh()->get('mollie_payment_id'));

        $this->assertEquals([
            'streetAndNumber' => '123 Fake Road',
            'postalCode' => 'FA 5678',
            'city' => 'Faketown',
            'country' => 'US',
        ], (array) $payment->billingAddress);

        $this->assertEquals([
            'streetAndNumber' => '123 Fake St',
            'postalCode' => 'FA 1234',
            'city' => 'Fakeville',
            'country' => 'US',
        ], (array) $payment->shippingAddress);
    }

    #[Test]
    public function it_can_setup_a_payment_for_a_new_customer()
    {
        $this->useMollieApi();

        [$cart, $user] = $this->makeCartAndUser();

        (new Mollie)->setup($cart);

        $user = $user->fresh();
        $this->assertNotNull($user->get('mollie_customer_id'));

        $mollieCustomer = $this->mollie->customers->get($user->get('mollie_customer_id'));

        $this->assertEquals('David Hasselhoff', $mollieCustomer->name);
        $this->assertEquals('david@hasselhoff.com', $mollieCustomer->email);
    }

    #[Test]
    public function it_can_setup_a_payment_for_an_existing_customer()
    {
        $this->useMollieApi();

        $mollieCustomer = $this->mollie->customers->create([
            'name' => 'David Hasselhoff',
            'email' => 'david@hasselhoff.com',
        ]);

        [$cart, $user] = $this->makeCartAndUser();
        $user->set('mollie_customer_id', $mollieCustomer->id)->save();

        (new Mollie)->setup($cart);

        $user = $user->fresh();
        $this->assertEquals($mollieCustomer->id, $user->get('mollie_customer_id'));
    }

    #[Test]
    public function setup_returns_existing_payment_if_one_exists()
    {
        $this->useMollieApi();

        $molliePayment = $this->mollie->payments->create([
            'description' => 'Test payment',
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'redirectUrl' => 'https://example.com/redirect',
            'metadata' => ['cart_fingerprint' => 'original'],
        ]);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('mollie_payment_id', $molliePayment->id)->save();

        $mock = Mockery::mock($cart);
        $mock->shouldReceive('fingerprint')->andReturn('original');

        $setup = (new Mollie)->setup($mock);

        $this->assertEquals($molliePayment->getCheckoutUrl(), $setup['checkout_url']);
        $this->assertEquals($molliePayment->id, $cart->fresh()->get('mollie_payment_id'));
    }

    #[Test]
    public function setup_returns_new_payment_when_cart_fingerprint_has_changed()
    {
        $this->useMollieApi();

        $originalPayment = $this->mollie->payments->create([
            'description' => 'Test payment',
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'redirectUrl' => 'https://example.com/redirect',
            'metadata' => ['cart_fingerprint' => 'original'],
        ]);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('mollie_payment_id', $originalPayment->id)->save();

        $mock = Mockery::mock($cart);
        $mock->shouldReceive('fingerprint')->andReturn('changed');

        (new Mollie)->setup($mock);

        $this->assertNotEquals($originalPayment->id, $cart->fresh()->get('mollie_payment_id'));

        $originalPayment = $this->mollie->payments->get($originalPayment->id);
        $this->assertEquals('Outdated payment', $originalPayment->description);
    }

    #[Test]
    public function it_can_setup_a_payment_without_a_default_checkout_route()
    {
        config()->set('statamic.cargo.routes', [
            'default' => [
                'checkout' => 'checkout',
                'checkout_confirmation' => 'checkout.confirmation',
            ],
        ]);

        $cart = $this->makeCartWithGuestCustomer();

        $mollie = $this->fakeMollieApi([
            CreatePaymentRequest::class => $this->paymentResponse([
                'status' => PaymentStatus::OPEN,
                '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/tr_12345', 'type' => 'text/html']],
            ]),
        ]);

        $setup = (new Mollie)->setup($cart);

        $this->assertEquals('https://www.mollie.com/checkout/tr_12345', $setup['checkout_url']);

        $mollie->assertSent(function (PendingRequest $request) {
            return $request->getRequest() instanceof CreatePaymentRequest
                && $request->payload()->get('cancelUrl') === 'http://localhost/!/cargo/payments/mollie/checkout';
        });
    }

    #[Test]
    public function create_payment_payload_can_be_modified_by_a_hook()
    {
        $this->useMollieApi();

        [$cart] = $this->makeCartAndUser();

        Mollie::hook('creating-payment', function ($payload, $next) use (&$hookedCart) {
            $hookedCart = $payload->cart;

            $params = $payload->params;
            $params['sequenceType'] = 'first';
            $params['metadata']['source'] = 'hook';
            $payload->params = $params;

            return $next($payload);
        });

        (new Mollie)->setup($cart);

        $this->assertEquals($cart->id(), $hookedCart->id());

        $payment = $this->mollie->payments->get($cart->fresh()->get('mollie_payment_id'));

        $this->assertEquals('first', $payment->sequenceType);
        $this->assertEquals('hook', $payment->metadata->source);
        $this->assertEquals($cart->id(), $payment->metadata->cart_id);
    }

    #[Test]
    #[DataProvider('completedPaymentStatusProvider')]
    public function it_can_process_a_payment(string $status)
    {
        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse(['status' => $status]),
            UpdatePaymentRequest::class => $this->paymentResponse(['status' => $status]),
        ]);

        $order = $this->makeOrder();

        $order
            ->orderNumber(1234)
            ->set('mollie_payment_id', 'tr_12345')
            ->save();

        (new Mollie)->process($order);

        $mollie->assertSent(function (PendingRequest $request) use ($order) {
            return $request->getRequest() instanceof UpdatePaymentRequest
                && $request->payload()->get('description') === 'Order #1234'
                && $request->payload()->get('metadata') === [
                    'cart_id' => 'foo',
                    'cart_fingerprint' => 'original',
                    'order_id' => $order->id(),
                    'order_number' => 1234,
                ];
        });
    }

    public static function completedPaymentStatusProvider(): array
    {
        return [
            'paid' => [PaymentStatus::PAID],
            'authorized' => [PaymentStatus::AUTHORIZED],
            'pending' => [PaymentStatus::PENDING],
        ];
    }

    #[Test]
    #[DataProvider('incompletePaymentStatusProvider')]
    public function it_cant_process_a_payment_when_the_payment_is_incomplete(string $status, string $message)
    {
        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse(['status' => $status]),
        ]);

        $order = $this->makeOrder();
        $order->set('mollie_payment_id', 'tr_12345')->save();

        try {
            (new Mollie)->process($order);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals($message, $e->getMessage());
        }

        $mollie->assertSentCount(1);
    }

    public static function incompletePaymentStatusProvider(): array
    {
        return [
            'open' => [PaymentStatus::OPEN, 'Payment has not been completed.'],
            'canceled' => [PaymentStatus::CANCELED, 'Payment was cancelled.'],
            'failed' => [PaymentStatus::FAILED, 'Payment was unsuccessful.'],
            'expired' => [PaymentStatus::EXPIRED, 'Payment was unsuccessful.'],
        ];
    }

    #[Test]
    #[DataProvider('mismatchedPaymentAmountProvider')]
    public function it_cant_process_a_payment_when_the_payment_amount_does_not_match_the_order(array $amount)
    {
        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse(['amount' => $amount]),
        ]);

        $order = $this->makeOrder();
        $order->set('mollie_payment_id', 'tr_12345')->save();

        try {
            (new Mollie)->process($order);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('The amount paid does not match the order total.', $e->getMessage());
        }

        $mollie->assertSentCount(1);
    }

    public static function mismatchedPaymentAmountProvider(): array
    {
        return [
            'amount is lower than the order total' => [['currency' => 'GBP', 'value' => '5.00']],
            'amount is higher than the order total' => [['currency' => 'GBP', 'value' => '15.00']],
            'currency is different' => [['currency' => 'EUR', 'value' => '10.00']],
        ];
    }

    #[Test]
    public function it_cant_capture_a_payment()
    {
        $order = $this->makeOrder();

        $this->expectException(Exception::class);

        (new Mollie)->capture($order);
    }

    #[Test]
    public function it_can_cancel_a_payment()
    {
        $this->useMollieApi();

        // TODO: Figure out how to create a "paid" payment in Mollie in order to test this.
        $this->markTestIncomplete();
    }

    #[Test]
    public function it_receives_a_webhook_with_cancelled_payment()
    {
        $this->useMollieApi();

        // TODO: Figure out how to create a "cancelled" payment in Mollie in order to test this.
        $this->markTestIncomplete();

        $molliePayment = $this->mollie->payments->create([
            'description' => 'Test payment',
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'redirectUrl' => 'https://example.com/redirect',
            'metadata' => ['cart_fingerprint' => 'original'],
        ]);

        $order = $this->makeOrder();
        $order->set('mollie_payment_id', $molliePayment->id)->save();

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => $molliePayment->id])
            ->assertOk();

        $this->assertEquals(OrderStatus::Cancelled, $order->fresh()->status());
    }

    #[Test]
    public function it_receives_a_webhook_with_paid_payment()
    {
        $this->useMollieApi();

        // TODO: Figure out how to create a "paid" payment in Mollie in order to test this.
        $this->markTestIncomplete();

        $molliePayment = $this->mollie->payments->create([
            'description' => 'Test payment',
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'redirectUrl' => 'https://example.com/redirect',
            'metadata' => ['cart_fingerprint' => 'original'],
        ]);

        $order = $this->makeOrder();
        $order->set('mollie_payment_id', $molliePayment->id)->save();

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => $molliePayment->id])
            ->assertOk();

        $this->assertEquals(OrderStatus::PaymentReceived, $order->fresh()->status());
    }

    #[Test]
    public function it_receives_a_webhook_with_refunded_payment()
    {
        $this->useMollieApi();

        // TODO: Figure out how to create a "refunded" payment in Mollie in order to test this.
        $this->markTestIncomplete();

        $molliePayment = $this->mollie->payments->create([
            'description' => 'Test payment',
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'redirectUrl' => 'https://example.com/redirect',
            'metadata' => ['cart_fingerprint' => 'original'],
        ]);

        $order = $this->makeOrder();
        $order->set('mollie_payment_id', $molliePayment->id)->save();

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => $molliePayment->id])
            ->assertOk();

        $this->assertEquals(1000, $order->fresh()->get('amount_refunded'));
    }

    #[Test]
    public function it_handles_webhook_for_payment_that_doesnt_exist()
    {
        $this->useMollieApi();

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => 'tr_doesnotexist123'])
            ->assertOk();
    }

    #[Test]
    public function it_refunds_a_paid_payment_that_was_replaced_by_a_newer_payment()
    {
        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('mollie_payment_id', 'tr_67890')->save();

        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse([
                'metadata' => ['cart_id' => $cart->id(), 'cart_fingerprint' => 'original'],
            ]),
            CreatePaymentRefundRequest::class => MockResponse::resource(Refund::class)->with([
                'resource' => 'refund',
                'id' => 're_12345',
                'status' => 'pending',
                'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            ])->create(),
        ]);

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => 'tr_12345'])
            ->assertOk();

        $mollie->assertSent(function (PendingRequest $request) {
            return $request->getRequest() instanceof CreatePaymentRefundRequest
                && $request->payload()->get('amount') == ['currency' => 'GBP', 'value' => '10.00'];
        });

        $this->assertNull(Order::query()->where('cart', $cart->id())->first());
        $this->assertEquals('tr_67890', $cart->fresh()->get('mollie_payment_id'));
    }

    #[Test]
    public function it_doesnt_refund_a_replaced_payment_that_has_already_been_refunded()
    {
        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('mollie_payment_id', 'tr_67890')->save();

        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse([
                'metadata' => ['cart_id' => $cart->id(), 'cart_fingerprint' => 'original'],
                '_links' => [
                    'refunds' => [
                        'href' => 'https://api.mollie.com/v2/payments/tr_12345/refunds',
                        'type' => 'application/hal+json',
                    ],
                ],
            ]),
        ]);

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => 'tr_12345'])
            ->assertOk();

        $mollie->assertSentCount(1);
    }

    #[Test]
    public function it_doesnt_refund_a_paid_payment_when_its_cart_cant_be_found()
    {
        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse(),
        ]);

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => 'tr_12345'])
            ->assertOk();

        $mollie->assertSentCount(1);
    }

    #[Test]
    public function it_refunds_a_payment()
    {
        $this->useMollieApi();

        // TODO: Figure out how to create a "paid" payment in Mollie in order to test this.
        $this->markTestIncomplete();
    }

    #[Test]
    public function it_doesnt_refund_a_paid_payment_that_belongs_to_an_order()
    {
        $cart = $this->makeCartWithGuestCustomer();

        $order = $this->makeOrder();
        $order->cart($cart->id())->set('mollie_payment_id', 'tr_12345')->save();

        $mollie = $this->fakeMollieApi([
            GetPaymentRequest::class => $this->paymentResponse([
                'metadata' => ['cart_id' => $cart->id(), 'cart_fingerprint' => 'original'],
            ]),
        ]);

        $this
            ->post('/!/cargo/payments/mollie/webhook', ['id' => 'tr_12345'])
            ->assertOk();

        $mollie->assertSentCount(1);

        $this->assertEquals(OrderStatus::PaymentReceived, $order->fresh()->status());
    }

    private function useMollieApi(): void
    {
        if (! env('MOLLIE_KEY')) {
            $this->markTestSkipped('Skipping without MOLLIE_KEY.');
        }

        $this->mollie = new MollieApiClient;
        $this->mollie->setApiKey(env('MOLLIE_KEY'));
    }

    private function fakeMollieApi(array $responses): MockMollieClient
    {
        $mollie = MollieApiClient::fake($responses);

        $this->app->instance(MollieApiClient::class, $mollie);

        return $mollie;
    }

    private function paymentResponse(array $payment = []): MockResponse
    {
        return MockResponse::resource(Payment::class)->with([
            'resource' => 'payment',
            'id' => 'tr_12345',
            'mode' => 'test',
            'status' => PaymentStatus::PAID,
            'amount' => ['currency' => 'GBP', 'value' => '10.00'],
            'metadata' => ['cart_id' => 'foo', 'cart_fingerprint' => 'original'],
            ...$payment,
        ])->create();
    }

    private function makeCartWithGuestCustomer()
    {
        Collection::make('products')->save();
        Entry::make()->id('product-id')->collection('products')->data(['title' => 'Foobar', 'price' => 1000])->save();

        $cart = Cart::make()
            ->grandTotal(1000)
            ->lineItems([
                [
                    'product' => 'product-id',
                    'quantity' => 1,
                    'tax_total' => 167,
                    'tax_breakdown' => [
                        ['rate' => 20, 'total' => 167],
                    ],
                    'total' => 1000,
                ],
            ])
            ->customer(['name' => 'David Hasselhoff', 'email' => 'david@hasselhoff.com']);

        $cart->saveWithoutRecalculating();

        return $cart;
    }

    private function makeCartAndUser(): array
    {
        Collection::make('products')->save();
        Entry::make()->id('product-id')->collection('products')->data(['title' => 'Foobar', 'price' => 1000])->save();

        $user = User::make()
            ->email('david@hasselhoff.com')
            ->set('name', 'David Hasselhoff');

        $user->save();

        $cart = Cart::make()
            ->lineItems([
                [
                    'product' => 'product-id',
                    'quantity' => 1,
                    'tax_total' => 167,
                    'tax_breakdown' => [
                        ['rate' => 20, 'total' => 167],
                    ],
                    'total' => 1000,
                ],
            ])
            ->customer($user);

        $cart->save();

        return [$cart, $user];
    }

    private function makeOrder(): OrderContract
    {
        $order = Order::make()
            ->status(OrderStatus::PaymentPending)
            ->grandTotal(1000)
            ->lineItems([
                ['product' => 'product-id', 'quantity' => 1, 'total' => 1000],
            ]);

        $order->save();

        return $order;
    }
}
