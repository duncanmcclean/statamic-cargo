<?php

namespace DuncanMcClean\Cargo\Products\Actions;

use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Contracts\Products\Product;
use DuncanMcClean\Cargo\Events\ProductNoStockRemaining;
use DuncanMcClean\Cargo\Events\ProductStockLow;
use DuncanMcClean\Cargo\Orders\LineItem;
use Illuminate\Validation\ValidationException;

class UpdateStock
{
    use Concerns\InteractsWithStock;

    public function handle(Order $order, bool $allowNegativeStock = false): void
    {
        $lineItems = $this->lineItemsWithStockEnabled($order);
        $locks = $this->locks($lineItems);

        try {
            $locks->each->block(15);

            $products = $this->findProducts($lineItems);

            $lineItems->each(function (LineItem $lineItem) use ($products) {
                $this->decrementStock($products->get($this->stockKey($lineItem)), $lineItem);
            });

            if (! $allowNegativeStock) {
                $lineItems->each(function (LineItem $lineItem) use ($products) {
                    $this->ensureStockIsNotNegative($products->get($this->stockKey($lineItem)), $lineItem);
                });
            }

            $products->each->save();
        } finally {
            $locks->each->release();
        }

        $lineItems->each(function (LineItem $lineItem) use ($products) {
            $this->dispatchStockEvents($products->get($this->stockKey($lineItem)), $lineItem);
        });
    }

    private function ensureStockIsNotNegative(Product $product, LineItem $lineItem): void
    {
        if ($product->isStandardProduct() && $product->stock() < 0) {
            throw ValidationException::withMessages([
                'product' => __('cargo::validation.product_out_of_stock'),
            ]);
        }

        if ($product->isVariantProduct() && $product->variant($lineItem->variant()->key())->stock() < 0) {
            throw ValidationException::withMessages([
                'variant' => __('cargo::validation.variant_out_of_stock'),
            ]);
        }
    }

    private function dispatchStockEvents(Product $product, LineItem $lineItem): void
    {
        $purchasable = $product->isVariantProduct()
            ? $product->variant($lineItem->variant()->key())
            : $product;

        if ($purchasable->stock() < config('statamic.cargo.products.low_stock_threshold')) {
            ProductStockLow::dispatch($purchasable);
        }

        if ($purchasable->stock() === 0) {
            ProductNoStockRemaining::dispatch($purchasable);
        }
    }
}
