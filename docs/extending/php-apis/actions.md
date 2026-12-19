---
title: Actions
---

Cargo provides PHP actions for performing cart operations outside of Antlers tags - useful when working with Livewire components, custom controllers, or event listeners.

This page documents the available actions along with their parameters.

## AddToCart

The `AddToCart` action is responsible for adding products to the cart. 

It'll validate stock, check for prerequisite products, check if the product already exists in the customer's cart and finally add a line item to the cart. 

```php
use DuncanMcClean\Cargo\Cart\Actions\AddToCart;
use DuncanMcClean\Cargo\Facades\Cart;

$cart = Cart::current();

app(AddToCart::class)->handle(
    $cart,
    $product,
    $variant,
    $quantity,
    $data
);

$cart->save();
```

| Parameter  | Description                                                                                                            |
|------------|------------------------------------------------------------------------------------------------------------------------|
| `cart`     | Instance of [`Cart`](/extending/php-apis/carts)                                                                        |
| `product`  | Instance of [`Product`](/extending/php-apis/products)                                                                  |
| `variant`  | Optional. Instance of `ProductVariant`. You can do `$product->productVariant($key)` to get a product variant instance. |
| `quantity` | Optional. Line item quantity. Defaults to `1`                                                                          |
| `data`     | Optional. Laravel [`Collection`](https://laravel.com/docs/master/collections) instance containing line item data.      |

## PrerequisiteProductsCheck

The `PrerequisiteProductsCheck` action is responsible for ensuring that the customer has purchased the specified "prerequisite products" in the past.

A `ValidationException` will be thrown when a customer is missing from the cart or the customer hasn't purchased the prerequisite products.

```php
use DuncanMcClean\Cargo\Cart\Actions\PrerequisiteProductsCheck;
use DuncanMcClean\Cargo\Facades\Cart;

$cart = Cart::current();

app(PrerequisiteProductsCheck::class)->handle($cart, $product);

$cart->save();
```

| Parameter | Description                                           |
|-----------|-------------------------------------------------------|
| `cart`    | Instance of [`Cart`](/extending/php-apis/carts)       |
| `product` | Instance of [`Product`](/extending/php-apis/products) |

## UpdateDiscounts

Typically run during the Checkout process, the `UpdateDiscounts` action is responsible for updating the "redemption count" on discounts, and dispatching the [`DiscountRedeemed`](/extending/events/list#discountredeemed) event.

When a discount can't be redeemed, a `DiscountMaximumUsesReached` exception is thrown.

```php
use DuncanMcClean\Cargo\Discounts\Actions\UpdateDiscounts;

app(UpdateDiscounts::class)->handle($order);
```

| Parameter | Description                                       |
|-----------|---------------------------------------------------|
| `order`   | Instance of [`Order`](/extending/php-apis/orders) |

## CreateOrderFromCart

The `CreateOrderFromCart` action handles creating orders from carts. It validates stock, recalculates the cart, creates the order, processes the payment, updates the stock counter and updates discount redemption counts.

The action uses a cache lock to prevent race conditions when the same cart is being processed concurrently (eg. when a webhook and a redirect callback happen at the same time).

```php
use DuncanMcClean\Cargo\Orders\Actions\CreateOrderFromCart;
use DuncanMcClean\Cargo\Exceptions\PreventCheckout;

try {
    $order = app(CreateOrderFromCart::class)->handle($cart, $paymentGateway);
} catch (PreventCheckout $e) {
    // Handle validation failures (missing address, out of stock, etc.)
}
```

| Parameter        | Description                                                                                       |
|------------------|---------------------------------------------------------------------------------------------------|
| `cart`           | Instance of [`Cart`](/extending/php-apis/carts)                                                   |
| `paymentGateway` | Optional. Instance of `PaymentGateway`. Required when the cart total is greater than zero.        |

If an order already exists for the given cart, the action will return the existing order rather than creating a duplicate.

The action will throw the `PreventCheckout` exception when:
- Stock is unavailable for one or more products
- The cart's total has changed since it was last calculated (eg. a product's price changed or a discount expired)
- The cart is missing a taxable address
- The cart is missing customer information
- The cart contains physical products, but no shipping option has been selected

Before throwing the exception, the action cancels the payment and deletes the order, if one was created.

## UpdateStock

Typically run during the Checkout process, the `UpdateStock` action is responsible for updating the [stock counters](/docs/products#inventory--stock-tracking) on products and variants. It also dispatches various [stock-related events](/extending/events/list#productnostockremaining).

```php
use DuncanMcClean\Cargo\Products\Actions\UpdateStock;

app(UpdateStock::class)->handle($order);
```

| Parameter            | Description                                                                 |
|----------------------|-----------------------------------------------------------------------------|
| `order`              | Instance of [`Order`](/extending/php-apis/orders)                           |
| `allowNegativeStock` | Optional. When `true`, stock is updated even when it would drop below zero. |

## ValidateStock

The `ValidateStock` action is responsible for ensuring that products have sufficient stock to fulfill the customer's order. 

A `ValidationException` will be thrown when there's insufficient stock to fulfill the customer's order.

```php
use DuncanMcClean\Cargo\Products\Actions\ValidateStock;

app(ValidateStock::class)->handle(
    $lineItem,
    $product,
    $variant,
    $quantity,
);
```

| Parameter  | Description                                                                                                                                                |
|------------|------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `lineItem` | Instance of `LineItem`. Can be `null` when the `$product` parameter is present.                                                                            |
| `product`  | Instance of [`Product`](/extending/php-apis/products). Can be `null` when the `$lineItem` parameter is present.                                            |
| `variant`  | Required when dealing with a variant product. Instance of `ProductVariant`. You can do `$product->productVariant($key)` to get a product variant instance. |
| `quantity` | Line item quantity. Can be `null` when the `$lineItem` parameter is present.                                                                               |