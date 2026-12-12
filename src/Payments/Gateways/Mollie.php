<?php

namespace DuncanMcClean\Cargo\Payments\Gateways;

use Closure;
use DuncanMcClean\Cargo\Cargo;
use DuncanMcClean\Cargo\Contracts\Cart\Cart;
use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades;
use DuncanMcClean\Cargo\Orders\LineItem;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Shipping\ShippingOption;
use DuncanMcClean\Cargo\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Types\PaymentStatus;
use Statamic\Contracts\Auth\User;
use Statamic\Sites\Site;
use Statamic\Statamic;
use Statamic\Support\Arr;

class Mollie extends PaymentGateway
{
    protected static ?Closure $paymentDescriptionResolver = null;

    private $mollie;

    public function __construct()
    {
        $this->mollie = app(MollieApiClient::class);
        $this->mollie->setApiKey($this->config()->get('api_key'));
        $this->mollie->addVersionString('Statamic/'.Statamic::version());
        $this->mollie->addVersionString('Cargo/'.Cargo::version());
    }

    public function setup(Cart $cart): array
    {
        if ($cart->get('mollie_payment_id')) {
            $payment = $this->mollie->payments->get($cart->get('mollie_payment_id'));

            if (! $payment->isExpired() && $payment->metadata->cart_fingerprint === $cart->fingerprint()) {
                return ['checkout_url' => $payment->getCheckoutUrl()];
            }

            $this->mollie->payments->update($payment->id, ['description' => __('Outdated payment')]);
        }

        $mollieCustomerId = $cart->customer()?->get('mollie_customer_id');

        if (! $mollieCustomerId && $cart->customer() instanceof User) {
            $customer = $this->mollie->customers->create([
                'name' => $cart->customer()->name(),
                'email' => $cart->customer()->email(),
            ]);

            $mollieCustomerId = $customer->id;

            $cart->customer()->set('mollie_customer_id', $mollieCustomerId)->save();
        }

        $params = [
            'description' => config('app.name'),
            'amount' => $this->formatAmount(site: $cart->site(), amount: $cart->grandTotal()),
            'redirectUrl' => $this->checkoutUrl(),
            'cancelUrl' => route(config('statamic.cargo.routes.checkout')),
            'webhookUrl' => $this->webhookUrl(),
            'lines' => $cart->lineItems()
                ->map(function (LineItem $lineItem) use ($cart) {
                    // Mollie expects the unit price to include taxes. However, we only apply taxes to the line item total.
                    // So, we need to do some calculations to figure out what the unit price would be including tax.
                    $discountAmount = $lineItem->discountTotal() ?? 0;
                    $unitPrice = ($lineItem->total() + $discountAmount) / $lineItem->quantity();

                    return [
                        'type' => $lineItem->product()->get('type', 'physical'),
                        'description' => $lineItem->product()->get('title'),
                        'quantity' => $lineItem->quantity(),
                        'unitPrice' => $this->formatAmount(site: $cart->site(), amount: $unitPrice),
                        'discountAmount' => $discountAmount > 0
                            ? $this->formatAmount(site: $cart->site(), amount: $discountAmount)
                            : null,
                        'totalAmount' => $this->formatAmount(site: $cart->site(), amount: $lineItem->total()),
                        'vatRate' => number_format(collect($lineItem->get('tax_breakdown'))->sum('rate'), 2, '.', ''),
                        'vatAmount' => $this->formatAmount(site: $cart->site(), amount: $lineItem->taxTotal()),
                        'productUrl' => $lineItem->product()->absoluteUrl(),
                    ];
                })
                ->when($cart->shippingOption(), function ($lines, ShippingOption $shippingOption) use ($cart) {
                    return $lines->push([
                        'type' => 'shipping_fee',
                        'description' => $shippingOption->name(),
                        'quantity' => 1,
                        'unitPrice' => $this->formatAmount(site: $cart->site(), amount: $cart->shippingTotal()),
                        'totalAmount' => $this->formatAmount(site: $cart->site(), amount: $cart->shippingTotal()),
                        'vatRate' => number_format(collect($cart->get('shipping_tax_breakdown'))->sum('rate'), 2, '.', ''),
                        'vatAmount' => $this->formatAmount(site: $cart->site(), amount: $cart->get('shipping_tax_total', 0)),
                    ]);
                })
                ->values()->all(),
            'billingAddress' => $cart->hasBillingAddress() ? array_filter([
                'streetAndNumber' => $cart->billingAddress()?->line_1,
                'streetAdditional' => $cart->billingAddress()?->line_2,
                'postalCode' => $cart->billingAddress()?->postcode,
                'city' => $cart->billingAddress()?->city,
                'country' => Arr::get($cart->billingAddress()?->country()?->data(), 'iso2'),
            ]) : null,
            'shippingAddress' => $cart->hasShippingAddress() ? array_filter([
                'streetAndNumber' => $cart->shippingAddress()?->line_1,
                'streetAdditional' => $cart->shippingAddress()?->line_2,
                'postalCode' => $cart->shippingAddress()?->postcode,
                'city' => $cart->shippingAddress()?->city,
                'country' => Arr::get($cart->shippingAddress()?->country()?->data(), 'iso2'),
            ]) : null,
            'locale' => $cart->site()->locale(),
            'metadata' => [
                'cart_id' => $cart->id(),
                'cart_fingerprint' => $cart->fingerprint(),
            ],
            'customerId' => $mollieCustomerId,
        ];

        $params = $this->runHooksWith('creating-payment', [
            'cart' => $cart,
            'params' => $params,
        ])->params;

        $payment = $this->mollie->payments->create($params);

        $cart->set('mollie_payment_id', $payment->id)->save();

        return ['checkout_url' => $payment->getCheckoutUrl()];
    }

    public function process(Order $order): void
    {
        $payment = $this->mollie->payments->get($order->get('mollie_payment_id'));

        if ($payment->status === PaymentStatus::CANCELED) {
            throw new PreventCheckout(__('Payment was cancelled.'));
        }

        if (in_array($payment->status, [PaymentStatus::FAILED, PaymentStatus::EXPIRED])) {
            throw new PreventCheckout(__('Payment was unsuccessful.'));
        }

        if (! in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::AUTHORIZED, PaymentStatus::PENDING])) {
            throw new PreventCheckout(__('Payment has not been completed.'));
        }

        if ((array) $payment->amount != $this->formatAmount(site: $order->site(), amount: $order->grandTotal())) {
            throw new PreventCheckout(__('The amount paid does not match the order total.'));
        }

        $this->mollie->payments->update($payment->id, [
            'description' => static::$paymentDescriptionResolver
                ? call_user_func(static::$paymentDescriptionResolver, $order)
                : __('Order #:orderNumber', ['orderNumber' => $order->orderNumber()]),
            'metadata' => array_merge((array) $payment->metadata, [
                'order_id' => $order->id(),
                'order_number' => $order->orderNumber(),
            ]),
        ]);
    }

    public function capture(Order $order): void
    {
        throw new \Exception("Mollie automatically captures *most* payments. They don't need captured manually.");
    }

    public function cancel(Cart $cart): void
    {
        $payment = $this->mollie->payments->get($cart->get('mollie_payment_id'));

        if ($payment->isCancelable) {
            $this->mollie->payments->cancel($payment->id);

            return;
        }

        if ($payment->isPaid() && ! $payment->hasRefunds()) {
            $this->mollie->payments->refund($payment, ['amount' => (array) $payment->amount]);
        }
    }

    public function webhook(Request $request): Response
    {
        try {
            $payment = $this->mollie->payments->get($request->id);
        } catch (ApiException $e) {
            if ($e->getCode() === 404) {
                return response('Webhook received', 200);
            }

            throw $e;
        }

        if ($cart = Facades\Cart::query()->where('mollie_payment_id', $payment->id)->first()) {
            $this->waitIfCheckoutIsInProgress($cart);
        }

        $order = Facades\Order::query()->where('mollie_payment_id', $payment->id)->first();

        if (in_array($payment->status, [PaymentStatus::CANCELED, PaymentStatus::FAILED, PaymentStatus::EXPIRED])) {
            if ($order && $order->status() === OrderStatus::PaymentPending) {
                $order->status(OrderStatus::Cancelled)->save();
            }
        }

        if ($payment->status === PaymentStatus::PAID) {
            if (! $order) {
                $cart = Facades\Cart::query()
                    ->where('mollie_payment_id', $payment->id)
                    ->first();

                if ($cart) {
                    $order = $this->createOrderFromCart($cart);
                } elseif ($this->isOldPayment($payment) && ! $payment->hasRefunds()) {
                    $this->mollie->payments->refund($payment, ['amount' => (array) $payment->amount]);
                }
            }

            if ($order && $order->status() === OrderStatus::PaymentPending) {
                $order->status(OrderStatus::PaymentReceived)->save();
            }
        }

        if ($payment->hasRefunds()) {
            $order?->set('amount_refunded', (int) str_replace('.', '', $payment->amountRefunded->value))->save();
        }

        return response('Webhook received', 200);
    }

    public function refund(Order $order, int $amount): void
    {
        $payment = $this->mollie->payments->get($order->get('mollie_payment_id'));

        $this->mollie->payments->refund($payment, [
            'amount' => $this->formatAmount(site: $order->site(), amount: $amount),
        ]);
    }

    public function fieldtypeDetails(Order $order): array
    {
        return [
            __('Payment ID') => e($order->get('mollie_payment_id')),
            __('Amount') => Money::format($order->grandTotal(), $order->site()),
        ];
    }

    public static function paymentDescription(Closure $callback): void
    {
        static::$paymentDescriptionResolver = $callback;
    }

    private function isOldPayment(Payment $payment): bool
    {
        return isset($payment->metadata->cart_id)
            && Facades\Cart::find($payment->metadata->cart_id) !== null;
    }

    private function formatAmount(Site $site, int $amount): array
    {
        return [
            'currency' => Str::upper($site->attribute('currency')),
            'value' => (string) number_format($amount / 100, 2, '.', ''),
        ];
    }
}
