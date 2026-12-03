<?php

namespace Tests\Widgets;

use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\RefundedOrders;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class RefundedOrdersTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function it_counts_refunded_orders()
    {
        Order::make()->data(['amount_refunded' => 500])->save();
        Order::make()->data(['amount_refunded' => 2500])->save();
        Order::make()->save();

        $component = (new RefundedOrders)->component()->toArray();

        $this->assertEquals(2, $component['props']['value']);
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/377
     */
    #[Test]
    public function it_does_not_count_orders_where_nothing_has_been_refunded()
    {
        Order::make()->data(['amount_refunded' => 500])->save();
        Order::make()->data(['amount_refunded' => 0])->save();

        $component = (new RefundedOrders)->component()->toArray();

        $this->assertEquals(1, $component['props']['value']);
    }
}
