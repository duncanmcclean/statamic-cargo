<?php

namespace DuncanMcClean\Cargo\Products\Actions\Concerns;

use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Contracts\Products\Product as ProductContract;
use DuncanMcClean\Cargo\Facades\Product;
use DuncanMcClean\Cargo\Orders\LineItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

trait InteractsWithStock
{
    private function lineItemsWithStockEnabled(Order $order): Collection
    {
        return $order->lineItems()->filter(fn (LineItem $lineItem) => $this->isStockEnabled($lineItem));
    }

    private function isStockEnabled(LineItem $lineItem): bool
    {
        $product = $lineItem->product();

        if ($product->isVariantProduct()) {
            return $lineItem->variant()->isStockEnabled();
        }

        return $product->isStockEnabled();
    }

    private function locks(Collection $lineItems): Collection
    {
        return $lineItems
            ->map(fn (LineItem $lineItem) => $this->stockKey($lineItem))
            ->unique()
            ->sort()
            ->values()
            ->map(fn (string $id) => Cache::lock("product:{$id}:stock", 30));
    }

    private function stockKey(LineItem $lineItem): string
    {
        $product = $lineItem->product();
        $stockField = $product->isVariantProduct() ? 'product_variants' : 'stock';

        // When the stock field isn't localized, the stock lives on the origin entry.
        if ($product->hasOrigin() && ! $product->blueprint()->field($stockField)?->isLocalizable()) {
            return $product->origin()->id();
        }

        return $product->id();
    }

    private function findProducts(Collection $lineItems): Collection
    {
        return $lineItems
            ->map(fn (LineItem $lineItem) => $this->stockKey($lineItem))
            ->unique()
            ->mapWithKeys(fn (string $id) => [$id => clone Product::find($id)]);
    }

    private function incrementStock(ProductContract $product, LineItem $lineItem): void
    {
        $this->adjustStock($product, $lineItem, $lineItem->quantity());
    }

    private function decrementStock(ProductContract $product, LineItem $lineItem): void
    {
        $this->adjustStock($product, $lineItem, -$lineItem->quantity());
    }

    private function adjustStock(ProductContract $product, LineItem $lineItem, int $quantity): void
    {
        if ($product->isVariantProduct()) {
            $productVariants = $product->productVariants();

            $productVariants['options'] = collect(Arr::get($productVariants, 'options'))->map(function ($variant) use ($lineItem, $quantity) {
                if (isset($variant['stock']) && $variant['key'] === $lineItem->variant()->key()) {
                    $variant['stock'] += $quantity;
                }

                return $variant;
            })->all();

            $product->set('product_variants', $productVariants);

            return;
        }

        $product->set('stock', $product->stock() + $quantity);
    }
}
