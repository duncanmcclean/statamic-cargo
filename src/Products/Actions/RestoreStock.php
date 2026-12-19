<?php

namespace DuncanMcClean\Cargo\Products\Actions;

use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Orders\LineItem;

class RestoreStock
{
    use Concerns\InteractsWithStock;

    public function handle(Order $order): void
    {
        $lineItems = $this->lineItemsWithStockEnabled($order);
        $locks = $this->locks($lineItems);

        try {
            $locks->each->block(15);

            $products = $this->findProducts($lineItems);

            $lineItems->each(function (LineItem $lineItem) use ($products) {
                $this->incrementStock($products->get($this->stockKey($lineItem)), $lineItem);
            });

            $products->each->save();
        } finally {
            $locks->each->release();
        }
    }
}
