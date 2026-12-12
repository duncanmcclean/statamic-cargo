<?php

namespace DuncanMcClean\Cargo\Payments\Gateways;

use Closure;
use DuncanMcClean\Cargo\Cargo;
use DuncanMcClean\Cargo\Contracts\Cart\Cart;
use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Contracts\Auth\User;
use Stripe\Charge;
use Stripe\Customer;
use Stripe\Event;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\WebhookSignature;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class Stripe extends PaymentGateway
{
    protected static ?Closure $paymentDescriptionResolver = null;

    public function __construct()
    {
        \Stripe\Stripe::setApiKey($this->config()->get('secret'));

        \Stripe\Stripe::setAppInfo(
            appName: 'Cargo (Statamic)',
            appVersion: Cargo::version(),
            appUrl: 'https://statamic.com/addons/duncanmcclean/cargo',
            appPartnerId: 'pp_partner_Jnvy4cdwcRmxfh'
        );

        if ($version = $this->config()->get('version')) {
            \Stripe\Stripe::setApiVersion($version);
        }
    }

    public function setup(Cart $cart): array
    {
        $stripeCustomerId = $cart->customer()?->get('stripe_customer_id');

        if ($stripeCustomerId && $this->stripeCustomerIsMissing($stripeCustomerId)) {
            $stripeCustomerId = null;
            $cart->remove('stripe_payment_intent');
        }

        if (! $stripeCustomerId && $cart->customer() instanceof User) {
            $stripeCustomer = Customer::create([
                'name' => $cart->customer()->name(),
                'email' => $cart->customer()->email(),
            ]);

            $stripeCustomerId = $stripeCustomer->id;

            $cart->customer()->set('stripe_customer_id', $stripeCustomerId)->save();
        }

        if ($cart->get('stripe_payment_intent')) {
            $paymentIntentData = [
                'amount' => $cart->grandTotal(),
                'customer' => $stripeCustomerId,
            ];

            $paymentIntentData = $this->runHooksWith('updating-payment-intent', [
                'cart' => $cart,
                'params' => $paymentIntentData,
            ])->params;

            try {
                $paymentIntent = PaymentIntent::update($cart->get('stripe_payment_intent'), $paymentIntentData);

                return [
                    'api_key' => $this->config()->get('key'),
                    'client_secret' => $paymentIntent->client_secret,
                ];
            } catch (InvalidRequestException $exception) {
                if ($exception->getStripeCode() !== 'resource_missing') {
                    throw $exception;
                }
            }
        }

        $paymentIntentData = [
            'amount' => $cart->grandTotal(),
            'currency' => Str::lower($cart->site()->attribute('currency')),
            'customer' => $stripeCustomerId,
            'metadata' => ['cart_id' => $cart->id()],
            'automatic_payment_methods' => ['enabled' => true],
            'capture_method' => $this->config()->get('capture_method', 'manual'),
        ];

        $paymentIntentData = $this->runHooksWith('creating-payment-intent', [
            'cart' => $cart,
            'params' => $paymentIntentData,
        ])->params;

        $paymentIntent = PaymentIntent::create($paymentIntentData);

        $cart->set('stripe_payment_intent', $paymentIntent->id)->save();

        return [
            'api_key' => $this->config()->get('key'),
            'client_secret' => $paymentIntent->client_secret,
        ];
    }

    private function stripeCustomerIsMissing(string $stripeCustomerId): bool
    {
        try {
            return Customer::retrieve($stripeCustomerId)->isDeleted();
        } catch (InvalidRequestException $exception) {
            if ($exception->getStripeCode() !== 'resource_missing') {
                throw $exception;
            }

            return true;
        }
    }

    public function process(Order $order): void
    {
        $paymentIntent = PaymentIntent::retrieve($order->get('stripe_payment_intent'));

        $successfulStatuses = [
            PaymentIntent::STATUS_SUCCEEDED,
            PaymentIntent::STATUS_PROCESSING,
            PaymentIntent::STATUS_REQUIRES_CAPTURE,
        ];

        if (! in_array($paymentIntent->status, $successfulStatuses)) {
            throw new PreventCheckout(__('Payment was unsuccessful.'));
        }

        if (
            $paymentIntent->amount !== $order->grandTotal()
            || $paymentIntent->currency !== Str::lower($order->site()->attribute('currency'))
        ) {
            throw new PreventCheckout(__('The amount paid does not match the order total.'));
        }

        PaymentIntent::update($paymentIntent->id, [
            'description' => static::$paymentDescriptionResolver
                ? call_user_func(static::$paymentDescriptionResolver, $order)
                : __('Order #:orderNumber', ['orderNumber' => $order->orderNumber()]),
            'metadata' => [
                'order_id' => $order->id(),
                'order_number' => $order->orderNumber(),
            ],
        ]);
    }

    public function capture(Order $order): void
    {
        $paymentIntent = PaymentIntent::retrieve($order->get('stripe_payment_intent'));

        if ($paymentIntent->status === PaymentIntent::STATUS_REQUIRES_CAPTURE) {
            $paymentIntent = $paymentIntent->capture([
                'amount_to_capture' => $order->grandTotal(),
            ]);
        }

        if ($paymentIntent->status === PaymentIntent::STATUS_SUCCEEDED) {
            $order->status(OrderStatus::PaymentReceived)->save();
        }
    }

    public function cancel(Cart $cart): void
    {
        $paymentIntent = PaymentIntent::retrieve($cart->get('stripe_payment_intent'));

        if ($paymentIntent->status === PaymentIntent::STATUS_SUCCEEDED) {
            Refund::create(['payment_intent' => $paymentIntent->id]);
        } else {
            $paymentIntent->cancel();
        }

        $cart->remove('stripe_payment_intent')->save();
    }

    public function webhook(Request $request): Response
    {
        if ($webhookSecret = $this->config()->get('webhook_secret')) {
            try {
                WebhookSignature::verifyHeader(
                    $request->getContent(),
                    $request->header('Stripe-Signature'),
                    $webhookSecret,
                    300
                );
            } catch (SignatureVerificationException $exception) {
                throw new AccessDeniedHttpException($exception->getMessage(), $exception);
            }
        } else {
            Log::warning('Stripe webhook received without a webhook secret configured, so the request could not be verified as genuine. Set [webhook_secret] in your Cargo config.');
        }

        if ($request->type === Event::PAYMENT_INTENT_AMOUNT_CAPTURABLE_UPDATED) {
            $paymentIntent = PaymentIntent::retrieve($request->data['object']['id']);

            if ($paymentIntent->status !== PaymentIntent::STATUS_REQUIRES_CAPTURE) {
                return response('Webhook received', 200);
            }

            if ($cart = Facades\Cart::query()->where('stripe_payment_intent', $paymentIntent->id)->first()) {
                $this->waitIfCheckoutIsInProgress($cart);
            }

            $order = Facades\Order::query()->where('stripe_payment_intent', $paymentIntent->id)->first();

            if (! $order) {
                $cart = Facades\Cart::query()->where('stripe_payment_intent', $paymentIntent->id)->first();

                if ($cart) {
                    $order = $this->createOrderFromCart($cart);
                }
            }

            if ($order && $order->status() === OrderStatus::PaymentPending) {
                $this->capture($order);
            }
        }

        if ($request->type === Event::PAYMENT_INTENT_SUCCEEDED) {
            $paymentIntent = PaymentIntent::retrieve($request->data['object']['id']);

            if ($paymentIntent->status !== PaymentIntent::STATUS_SUCCEEDED) {
                return response('Webhook received', 200);
            }

            if ($cart = Facades\Cart::query()->where('stripe_payment_intent', $paymentIntent->id)->first()) {
                $this->waitIfCheckoutIsInProgress($cart);
            }

            $order = Facades\Order::query()->where('stripe_payment_intent', $paymentIntent->id)->first();

            if (! $order) {
                $cart = Facades\Cart::query()->where('stripe_payment_intent', $paymentIntent->id)->first();

                if ($cart) {
                    $order = $this->createOrderFromCart($cart);
                }
            }

            if ($order && $order->status() === OrderStatus::PaymentPending) {
                $order->status(OrderStatus::PaymentReceived)->save();
            }
        }

        if (in_array($request->type, [Event::PAYMENT_INTENT_PAYMENT_FAILED, Event::PAYMENT_INTENT_CANCELED])) {
            $paymentIntent = PaymentIntent::retrieve($request->data['object']['id']);
            $order = Facades\Order::query()->where('stripe_payment_intent', $paymentIntent->id)->first();

            if (
                $order
                && $order->status() === OrderStatus::PaymentPending
                && in_array($paymentIntent->status, [PaymentIntent::STATUS_CANCELED, PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD])
            ) {
                $order->status(OrderStatus::Cancelled)->save();
            }
        }

        if ($request->type === Event::CHARGE_REFUNDED) {
            $charge = Charge::retrieve($request->data['object']['id']);

            if ($charge->payment_intent) {
                $order = Facades\Order::query()->where('stripe_payment_intent', $charge->payment_intent)->first();

                $order?->set('amount_refunded', $charge->amount_refunded)->save();
            }
        }

        return response('Webhook received', 200);
    }

    public function refund(Order $order, int $amount): void
    {
        Refund::create([
            'amount' => $amount,
            'payment_intent' => $order->get('stripe_payment_intent'),
        ]);
    }

    public function logo(): ?string
    {
        return File::get(__DIR__.'/../../../resources/svg/stripe.svg');
    }

    public function fieldtypeDetails(Order $order): array
    {
        $paymentIntent = e($order->get('stripe_payment_intent'));

        return [
            __('Payment ID') => "<a href='https://dashboard.stripe.com/payments/{$paymentIntent}' target='_blank'>{$paymentIntent}</a>",
            __('Amount') => Money::format($order->grandTotal(), $order->site()),
        ];
    }

    public static function paymentDescription(Closure $callback): void
    {
        static::$paymentDescriptionResolver = $callback;
    }
}
