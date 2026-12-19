<?php

namespace DuncanMcClean\Cargo\Orders\Actions;

use DuncanMcClean\Cargo\Contracts\Cart\Cart;
use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Discounts\Actions\UpdateDiscounts;
use DuncanMcClean\Cargo\Exceptions\DiscountMaximumUsesReached;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;
use DuncanMcClean\Cargo\Facades;
use DuncanMcClean\Cargo\Orders\LineItem;
use DuncanMcClean\Cargo\Orders\OrderStatus;
use DuncanMcClean\Cargo\Payments\Gateways\PaymentGateway;
use DuncanMcClean\Cargo\Products\Actions\UpdateStock;
use DuncanMcClean\Cargo\Products\Actions\ValidateStock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class CreateOrderFromCart
{
    public function handle(Cart $cart, ?PaymentGateway $paymentGateway = null): Order
    {
        if ($cart->isPaid() && ! $paymentGateway) {
            throw new InvalidArgumentException('The $paymentGateway argument is required for paid carts.');
        }

        return Cache::lock("cart:{$cart->id()}:checkout", 30)->block(15, function () use ($cart, $paymentGateway) {
            $order = $cart->order();

            if ($order) {
                return $order;
            }

            try {
                return $this->createOrder($cart, $paymentGateway);
            } catch (PreventCheckout $e) {
                $cart->order()?->delete();

                $paymentGateway?->cancel($cart);

                throw $e;
            } catch (Throwable $e) {
                $cart->order()?->delete();

                throw $e;
            }
        });
    }

    private function createOrder(Cart $cart, ?PaymentGateway $paymentGateway): Order
    {
        $this->ensureProductsAreAvailable($cart);
        $this->ensureTotalsAreCurrent($cart);

        throw_if(
            ! $cart->taxableAddress(),
            new PreventCheckout(__('Order cannot be created without an address.'))
        );

        throw_if(
            ! $cart->customer(),
            new PreventCheckout(__('Order cannot be created without customer information.'))
        );

        throw_if(
            Facades\ShippingMethod::all()->isNotEmpty() && $this->cartContainsPhysicalProducts($cart) && ! $cart->shippingOption(),
            new PreventCheckout(__('cargo::validation.shipping_option_missing'))
        );

        $order = tap(Facades\Order::makeFromCart($cart))->save();

        if ($order->isFree()) {
            $order->status(OrderStatus::PaymentReceived)->save();
        } else {
            $order->set('payment_gateway', $paymentGateway::handle())->save();

            $paymentGateway->process($order);
        }

        try {
            app(UpdateDiscounts::class)->handle($order);
        } catch (DiscountMaximumUsesReached) {
            throw new PreventCheckout(__('cargo::validation.discounts_no_longer_available'));
        }

        try {
            app(UpdateStock::class)->handle($order);
        } catch (ValidationException) {
            throw new PreventCheckout(__('cargo::validation.products_no_longer_available'));
        }

        return $order;
    }

    private function ensureProductsAreAvailable(Cart $cart): void
    {
        $cart->lineItems()->each(function (LineItem $lineItem) use ($cart) {
            throw_if(
                $lineItem->product()?->status() !== 'published'
                || $lineItem->product()->locale() !== $cart->site()->handle(),
                new PreventCheckout(__('cargo::validation.products_no_longer_available'))
            );

            try {
                app(ValidateStock::class)->handle($lineItem);
            } catch (ValidationException) {
                throw new PreventCheckout(__('cargo::validation.products_no_longer_available'));
            }
        });
    }

    private function ensureTotalsAreCurrent(Cart $cart): void
    {
        $grandTotal = $cart->grandTotal();

        $cart->recalculate();
        $cart->saveQuietly();

        throw_unless(
            $cart->grandTotal() === $grandTotal,
            new PreventCheckout(__('cargo::validation.cart_total_changed'))
        );
    }

    private function cartContainsPhysicalProducts(Cart $cart): bool
    {
        return $cart->lineItems()
            ->filter(fn (LineItem $lineItem) => $lineItem->product()->get('type', 'physical') === 'physical')
            ->isNotEmpty();
    }
}
