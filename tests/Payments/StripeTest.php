<?php

namespace Tests\Payments;

use DuncanMcClean\Cargo\Contracts\Orders\Order as OrderContract;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Payments\Gateways\Stripe;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Stripe\Charge;
use Stripe\Customer;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Util\ApiVersion;
use Tests\TestCase;

#[Group('payments')]
class StripeTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('STRIPE_KEY')) {
            $this->markTestSkipped('Skipping without STRIPE_KEY.');
        }

        config()->set('statamic.cargo.payments.gateways', ['stripe' => [
            'key' => env('STRIPE_KEY'),
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ]]);

        \Stripe\Stripe::setApiKey(config('statamic.cargo.payments.gateways.stripe.secret'));
    }

    protected function tearDown(): void
    {
        \Stripe\Stripe::setApiVersion(ApiVersion::CURRENT);

        parent::tearDown();
    }

    #[Test]
    public function it_uses_the_configured_api_version()
    {
        config()->set('statamic.cargo.payments.gateways.stripe.version', '2024-06-20');

        new Stripe;

        $this->assertSame('2024-06-20', \Stripe\Stripe::getApiVersion());
    }

    #[Test]
    public function it_can_setup_a_payment()
    {
        $cart = $this->makeCartWithGuestCustomer();

        $setup = (new Stripe)->setup($cart);

        $this->assertArrayHasKey('client_secret', $setup);

        $cart->fresh();

        $this->assertNotNull($cart->get('stripe_payment_intent'));

        $stripePaymentIntent = PaymentIntent::retrieve($cart->get('stripe_payment_intent'));

        $this->assertEquals(1000, $stripePaymentIntent->amount);
        $this->assertEquals('requires_payment_method', $stripePaymentIntent->status);
        $this->assertEquals('manual', $stripePaymentIntent->capture_method);
        $this->assertEquals(['cart_id' => $cart->id()], $stripePaymentIntent->metadata->toArray());
    }

    #[Test]
    public function it_can_setup_a_payment_with_a_configured_capture_method()
    {
        config()->set('statamic.cargo.payments.gateways.stripe.capture_method', 'automatic');

        $cart = $this->makeCartWithGuestCustomer();

        (new Stripe)->setup($cart);

        $stripePaymentIntent = PaymentIntent::retrieve($cart->get('stripe_payment_intent'));

        $this->assertEquals('automatic', $stripePaymentIntent->capture_method);
    }

    #[Test]
    public function it_can_setup_a_payment_for_a_new_customer()
    {
        [$cart, $user] = $this->makeCartAndUser();

        (new Stripe)->setup($cart);

        $user = $user->fresh();
        $this->assertNotNull($user->get('stripe_customer_id'));

        $stripeCustomer = Customer::retrieve($user->get('stripe_customer_id'));

        $this->assertEquals('David Hasselhoff', $stripeCustomer->name);
        $this->assertEquals('david@hasselhoff.com', $stripeCustomer->email);
    }

    #[Test]
    public function it_can_setup_a_payment_for_an_existing_customer()
    {
        $stripeCustomer = Customer::create([
            'name' => 'David Hasselhoff',
            'email' => 'david@hasselhoff.com',
        ]);

        [$cart, $user] = $this->makeCartAndUser();
        $user->set('stripe_customer_id', $stripeCustomer->id)->save();

        (new Stripe)->setup($cart);

        $user = $user->fresh();
        $this->assertEquals($stripeCustomer->id, $user->get('stripe_customer_id'));
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/337
     */
    #[Test]
    public function it_creates_a_new_customer_when_the_existing_customer_no_longer_exists()
    {
        [$cart, $user] = $this->makeCartAndUser();
        $user->set('stripe_customer_id', 'cus_doesnotexist')->save();

        (new Stripe)->setup($cart);

        $user = $user->fresh();
        $this->assertNotEquals('cus_doesnotexist', $user->get('stripe_customer_id'));

        $stripePaymentIntent = PaymentIntent::retrieve($cart->fresh()->get('stripe_payment_intent'));
        $this->assertEquals($user->get('stripe_customer_id'), $stripePaymentIntent->customer);
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/337
     */
    #[Test]
    public function it_creates_a_new_customer_when_the_existing_customer_has_been_deleted()
    {
        $stripeCustomer = Customer::create([
            'name' => 'David Hasselhoff',
            'email' => 'david@hasselhoff.com',
        ]);

        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'customer' => $stripeCustomer->id,
        ]);

        $stripeCustomer->delete();

        [$cart, $user] = $this->makeCartAndUser();
        $user->set('stripe_customer_id', $stripeCustomer->id)->save();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        (new Stripe)->setup($cart);

        $user = $user->fresh();
        $this->assertNotEquals($stripeCustomer->id, $user->get('stripe_customer_id'));

        $cart = $cart->fresh();
        $this->assertNotEquals($stripePaymentIntent->id, $cart->get('stripe_payment_intent'));

        $stripePaymentIntent = PaymentIntent::retrieve($cart->get('stripe_payment_intent'));
        $this->assertEquals($user->get('stripe_customer_id'), $stripePaymentIntent->customer);
    }

    #[Test]
    public function setup_returns_existing_payment_intent_if_one_exists()
    {
        $stripePaymentIntent = PaymentIntent::create(['amount' => 1000, 'currency' => 'gbp']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $setup = (new Stripe)->setup($cart);

        $this->assertEquals($stripePaymentIntent->client_secret, $setup['client_secret']);

        $cart->fresh();

        $this->assertEquals($stripePaymentIntent->id, $cart->get('stripe_payment_intent'));
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/337
     */
    #[Test]
    public function setup_creates_a_new_payment_intent_when_the_existing_one_no_longer_exists()
    {
        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', 'pi_doesnotexist')->save();

        $setup = (new Stripe)->setup($cart);

        $cart->fresh();

        $this->assertNotEquals('pi_doesnotexist', $cart->get('stripe_payment_intent'));

        $stripePaymentIntent = PaymentIntent::retrieve($cart->get('stripe_payment_intent'));
        $this->assertEquals($stripePaymentIntent->client_secret, $setup['client_secret']);
    }

    #[Test]
    public function create_payment_intent_payload_can_be_modified_by_a_hook()
    {
        $cart = $this->makeCartWithGuestCustomer();
        $stripeCustomer = Customer::create(['email' => 'guest@example.com']);

        Stripe::hook('creating-payment-intent', function ($payload, $next) use (&$hookedCart, $stripeCustomer) {
            $hookedCart = $payload->cart;

            $params = $payload->params;
            $params['customer'] = $stripeCustomer->id;
            $params['setup_future_usage'] = 'off_session';
            $params['metadata']['source'] = 'hook';
            $payload->params = $params;

            return $next($payload);
        });

        (new Stripe)->setup($cart);

        $this->assertEquals($cart->id(), $hookedCart->id());

        $stripePaymentIntent = PaymentIntent::retrieve($cart->fresh()->get('stripe_payment_intent'));

        $this->assertEquals($stripeCustomer->id, $stripePaymentIntent->customer);
        $this->assertEquals('off_session', $stripePaymentIntent->setup_future_usage);
        $this->assertEquals('hook', $stripePaymentIntent->metadata->source);
        $this->assertEquals($cart->id(), $stripePaymentIntent->metadata->cart_id);
    }

    #[Test]
    public function update_payment_intent_payload_can_be_modified_by_a_hook()
    {
        $cart = $this->makeCartWithGuestCustomer();

        (new Stripe)->setup($cart);

        Stripe::hook('updating-payment-intent', function ($payload, $next) use (&$hookedCart) {
            $hookedCart = $payload->cart;

            $params = $payload->params;
            $params['metadata'] = ['source' => 'hook'];
            $payload->params = $params;

            return $next($payload);
        });

        (new Stripe)->setup($cart->fresh());

        $this->assertEquals($cart->id(), $hookedCart->id());

        $stripePaymentIntent = PaymentIntent::retrieve($cart->fresh()->get('stripe_payment_intent'));

        $this->assertEquals('hook', $stripePaymentIntent->metadata->source);
    }

    #[Test]
    public function it_can_process_a_payment()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();

        $order
            ->orderNumber(1234)
            ->set('stripe_payment_intent', $stripePaymentIntent->id)
            ->save();

        (new Stripe)->process($order);

        $order->fresh();

        $stripePaymentIntent = PaymentIntent::retrieve($order->get('stripe_payment_intent'));
        $this->assertEquals('Order #1234', $stripePaymentIntent->description);
        $this->assertEquals([
            'order_id' => $order->id(),
            'order_number' => $order->orderNumber(),
        ], $stripePaymentIntent->metadata->toArray());
    }

    #[Test]
    #[DataProvider('mismatchedPaymentIntentProvider')]
    public function it_cant_process_a_payment_when_the_payment_intent_does_not_match_the_order(int $amount, string $currency)
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => $amount,
            'currency' => $currency,
            'payment_method_types' => ['card'],
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        try {
            (new Stripe)->process($order);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('The amount paid does not match the order total.', $e->getMessage());
        }

        $stripePaymentIntent = PaymentIntent::retrieve($stripePaymentIntent->id);
        $this->assertNull($stripePaymentIntent->description);
    }

    public static function mismatchedPaymentIntentProvider(): array
    {
        return [
            'amount is lower than the order total' => [500, 'gbp'],
            'amount is higher than the order total' => [1500, 'gbp'],
            'currency is different' => [1000, 'eur'],
        ];
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    public function it_cant_process_a_payment_when_the_payment_was_unsuccessful()
    {
        $stripePaymentIntent = PaymentIntent::create(['amount' => 1000, 'currency' => 'gbp']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        try {
            (new Stripe)->process($order);

            $this->fail('Expected a PreventCheckout exception.');
        } catch (PreventCheckout $e) {
            $this->assertEquals('Payment was unsuccessful.', $e->getMessage());
        }

        $stripePaymentIntent = PaymentIntent::retrieve($stripePaymentIntent->id);
        $this->assertNull($stripePaymentIntent->description);
    }

    #[Test]
    public function it_can_capture_a_payment()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        (new Stripe)->capture($order);

        $stripePaymentIntent = PaymentIntent::retrieve($order->get('stripe_payment_intent'));
        $this->assertEquals('succeeded', $stripePaymentIntent->status);

        $order->fresh();
        $this->assertEquals('payment_received', $order->status()->value);
    }

    #[Test]
    public function it_can_cancel_a_payment()
    {
        $stripePaymentIntent = PaymentIntent::create(['amount' => 1000, 'currency' => 'gbp']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        (new Stripe)->cancel($cart);

        $cart->fresh();
        $this->assertFalse($cart->has('stripe_payment_intent'));

        $stripePaymentIntent = PaymentIntent::retrieve($stripePaymentIntent->id);
        $this->assertEquals('canceled', $stripePaymentIntent->status);
    }

    #[Test]
    public function it_refunds_when_cancelling_an_already_captured_payment()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'confirm' => true,
            'payment_method' => 'pm_card_visa',
            'automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never'],
        ]);

        $this->assertEquals('succeeded', $stripePaymentIntent->status);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        (new Stripe)->cancel($cart);

        $cart->fresh();
        $this->assertFalse($cart->has('stripe_payment_intent'));

        $refunds = Refund::all(['payment_intent' => $stripePaymentIntent->id]);
        $this->assertCount(1, $refunds->data);
        $this->assertEquals(1000, $refunds->data[0]->amount);
    }

    #[Test]
    public function it_verifies_the_webhook_signature()
    {
        Config::set('statamic.cargo.payments.gateways.stripe.webhook_secret', 'whsec_test_secret');

        Log::shouldReceive('warning')->never();

        $this
            ->post(uri: '/!/cargo/payments/stripe/webhook', headers: [
                'Stripe-Signature' => 'invalid-signature',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function it_logs_a_warning_when_the_webhook_secret_is_not_configured()
    {
        Config::set('statamic.cargo.payments.gateways.stripe.webhook_secret', null);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message) => str_contains($message, 'webhook_secret'));

        $this
            ->post(uri: '/!/cargo/payments/stripe/webhook', data: ['type' => 'unhandled.event'])
            ->assertOk();
    }

    #[Test]
    public function it_receives_a_payment_intent_amount_capturable_updated_webhook_event()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.amount_capturable_updated',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ]
            )
            ->assertOk();

        $stripePaymentIntent = PaymentIntent::retrieve($order->get('stripe_payment_intent'));
        $this->assertEquals('succeeded', $stripePaymentIntent->status);

        $order->fresh();
        $this->assertEquals('payment_received', $order->status()->value);
    }

    #[Test]
    public function it_receives_a_payment_intent_succeeded_webhook_event()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.succeeded',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $order->fresh();
        $this->assertEquals('payment_received', $order->status()->value);
    }

    #[Test]
    public function it_does_not_mark_the_order_as_paid_when_the_payment_intent_has_not_succeeded()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.succeeded',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $this->assertEquals('payment_pending', $order->fresh()->status()->value);
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/303
     */
    #[Test]
    #[DataProvider('unsuccessfulPaymentWebhookEventProvider')]
    public function it_cancels_the_order_when_an_unsuccessful_payment_webhook_event_is_received(string $event)
    {
        $stripePaymentIntent = PaymentIntent::create(['amount' => 1000, 'currency' => 'gbp']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => $event,
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $order->fresh();
        $this->assertEquals('cancelled', $order->status()->value);
    }

    #[Test]
    #[DataProvider('unsuccessfulPaymentWebhookEventProvider')]
    public function it_does_not_cancel_the_order_when_the_payment_intent_is_still_in_progress(string $event)
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => $event,
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $this->assertEquals('payment_pending', $order->fresh()->status()->value);
    }

    public static function unsuccessfulPaymentWebhookEventProvider(): array
    {
        return [
            'payment failed' => ['payment_intent.payment_failed'],
            'payment canceled' => ['payment_intent.canceled'],
        ];
    }

    #[Test]
    public function it_receives_a_charge_refunded_webhook_event()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        Refund::create(['payment_intent' => $stripePaymentIntent->id, 'amount' => 750]);

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'charge.refunded',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->latest_charge,
                            'amount_refunded' => 0,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $order->fresh();
        $this->assertEquals(750, $order->get('amount_refunded'));
    }

    #[Test]
    public function it_creates_order_from_cart_when_webhook_is_received_without_existing_order()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->data([
            'shipping_address' => [
                'line_1' => '123 Fake St',
                'city' => 'Fakeville',
                'postcode' => 'FA 1234',
                'country' => 'GBR',
            ],
            'shipping_method' => 'free_shipping',
            'shipping_option' => 'free_shipping',
        ])->save();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.amount_capturable_updated',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ]
            )
            ->assertOk();

        $order = Order::query()->where('stripe_payment_intent', $stripePaymentIntent->id)->first();

        $this->assertNotNull($order);
        $this->assertEquals('payment_received', $order->status()->value);
        $this->assertEquals('stripe', $order->get('payment_gateway'));
    }

    #[Test]
    public function it_creates_cancelled_order_when_webhook_is_received_for_cart_without_address()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.amount_capturable_updated',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ]
            )
            ->assertOk();

        $order = Order::query()->where('stripe_payment_intent', $stripePaymentIntent->id)->first();

        $this->assertNotNull($order);
        $this->assertEquals('cancelled', $order->status()->value);
        $this->assertEquals('stripe', $order->get('payment_gateway'));
        $this->assertEquals('Order cannot be created without an address.', $order->get('cancellation_reason'));
    }

    #[Test]
    public function it_creates_cancelled_order_when_webhook_is_received_for_cart_whose_total_has_changed()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
            'capture_method' => 'manual',
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->data([
            'shipping_address' => [
                'line_1' => '123 Fake St',
                'city' => 'Fakeville',
                'postcode' => 'FA 1234',
                'country' => 'GBR',
            ],
            'shipping_method' => 'free_shipping',
            'shipping_option' => 'free_shipping',
        ])->save();
        $cart->lineItems()->update($cart->lineItems()->first()->id(), ['quantity' => 91]);
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => 'payment_intent.amount_capturable_updated',
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ]
            )
            ->assertOk();

        $orders = Order::query()->where('cart', $cart->id())->get();

        $this->assertCount(1, $orders);
        $this->assertEquals('cancelled', $orders->first()->status()->value);
        $this->assertEquals('The amount paid does not match the order total.', $orders->first()->get('cancellation_reason'));

        $stripePaymentIntent = PaymentIntent::retrieve($stripePaymentIntent->id);
        $this->assertEquals('canceled', $stripePaymentIntent->status);
    }

    #[Test]
    #[DataProvider('successfulPaymentWebhookEventProvider')]
    public function it_does_not_create_order_from_cart_when_the_payment_intent_is_unpaid(string $event)
    {
        $stripePaymentIntent = PaymentIntent::create(['amount' => 1000, 'currency' => 'gbp']);

        $cart = $this->makeCartWithGuestCustomer();
        $cart->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        $this
            ->post(
                uri: '/!/cargo/payments/stripe/webhook',
                data: [
                    'type' => $event,
                    'data' => [
                        'object' => [
                            'id' => $stripePaymentIntent->id,
                        ],
                    ],
                ]
            )
            ->assertOk();

        $this->assertNull(Order::query()->where('cart', $cart->id())->first());

        $stripePaymentIntent = PaymentIntent::retrieve($stripePaymentIntent->id);
        $this->assertEquals('requires_payment_method', $stripePaymentIntent->status);
    }

    public static function successfulPaymentWebhookEventProvider(): array
    {
        return [
            'amount capturable updated' => ['payment_intent.amount_capturable_updated'],
            'payment succeeded' => ['payment_intent.succeeded'],
        ];
    }

    #[Test]
    public function it_refunds_a_payment()
    {
        $stripePaymentIntent = PaymentIntent::create([
            'amount' => 1000,
            'currency' => 'gbp',
            'payment_method_types' => ['card'],
        ]);

        $stripePaymentIntent->confirm(['payment_method' => 'pm_card_visa']);

        $order = $this->makeOrder();
        $order->set('stripe_payment_intent', $stripePaymentIntent->id)->save();

        (new Stripe)->refund($order, 750);

        $charge = Charge::retrieve($stripePaymentIntent->latest_charge);
        $this->assertEquals(750, $charge->amount_refunded);
    }

    private function makeCartWithGuestCustomer()
    {
        Collection::make('products')->save();
        Entry::make()->id('product-id')->collection('products')->data(['price' => 1000])->save();

        $cart = Cart::make()
            ->lineItems([
                ['product' => 'product-id', 'quantity' => 1, 'total' => 1000],
            ])
            ->customer(['name' => 'David Hasselhoff', 'email' => 'david@hasselhoff.com']);

        $cart->save();

        return $cart;
    }

    private function makeCartAndUser(): array
    {
        Collection::make('products')->save();
        Entry::make()->id('product-id')->collection('products')->data(['price' => 1000])->save();

        $user = User::make()
            ->email('david@hasselhoff.com')
            ->set('name', 'David Hasselhoff');

        $user->save();

        $cart = Cart::make()
            ->lineItems([
                ['product' => 'product-id', 'quantity' => 1, 'total' => 1000],
            ])
            ->customer($user);

        $cart->save();

        return [$cart, $user];
    }

    private function makeOrder(): OrderContract
    {
        Collection::make('products')->save();
        Entry::make()->id('product-id')->collection('products')->data(['price' => 1000])->save();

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
