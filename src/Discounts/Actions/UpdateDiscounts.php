<?php

namespace DuncanMcClean\Cargo\Discounts\Actions;

use DuncanMcClean\Cargo\Contracts\Discounts\Discount as DiscountContract;
use DuncanMcClean\Cargo\Contracts\Orders\Order;
use DuncanMcClean\Cargo\Events\DiscountRedeemed;
use DuncanMcClean\Cargo\Exceptions\DiscountMaximumUsesReached;
use DuncanMcClean\Cargo\Facades\Discount;
use Illuminate\Support\Facades\Cache;

class UpdateDiscounts
{
    public function handle(Order $order): void
    {
        $handles = collect($order->get('discount_breakdown'))
            ->pluck('discount')
            ->unique()
            ->sort()
            ->values();

        $locks = $handles->map(fn (string $handle) => Cache::lock("discount:{$handle}:redemptions", 30));

        try {
            $locks->each->block(15);

            $discounts = $handles->map(fn (string $handle) => Discount::find($handle))->filter();

            $usedUp = $discounts->first(fn (DiscountContract $discount) => $discount->get('maximum_uses') !== null
                && $discount->get('redemptions_count', 0) >= $discount->get('maximum_uses'));

            throw_if($usedUp, new DiscountMaximumUsesReached("Discount [{$usedUp?->handle()}] has reached its maximum uses."));

            $discounts->each(fn (DiscountContract $discount) => $discount
                ->set('redemptions_count', $discount->get('redemptions_count', 0) + 1)
                ->saveQuietly());
        } finally {
            $locks->each->release();
        }

        $discounts->each(fn (DiscountContract $discount) => DiscountRedeemed::dispatch($discount, $order));
    }
}
