<?php

namespace Tests\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\RefundedOrders;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[Test]
    public function it_compares_against_a_previous_period_of_equal_length()
    {
        $this->travelTo(Carbon::parse('2026-12-11 12:00:00'));

        foreach (range(0, 89) as $daysAgo) {
            Order::make()->date(Carbon::now()->subDays($daysAgo))->set('amount_refunded', 500)->save();
        }

        $component = (new RefundedOrders)->component()->toArray();

        $this->assertEquals(0, $component['props']['trend']);
    }

    #[Test]
    #[DataProvider('trendDirectionProvider')]
    public function it_inverts_the_trend_direction(int $previousPeriodCount, int $currentPeriodCount, ?string $expected)
    {
        for ($i = 0; $i < $previousPeriodCount; $i++) {
            Order::make()->date(Carbon::now()->subDays(45))->data(['amount_refunded' => 500])->save();
        }

        for ($i = 0; $i < $currentPeriodCount; $i++) {
            Order::make()->date(Carbon::now())->data(['amount_refunded' => 500])->save();
        }

        $component = (new RefundedOrders)->component()->toArray();

        $this->assertSame($expected, $component['props']['trendDirection']);
    }

    public static function trendDirectionProvider(): array
    {
        return [
            'more refunds' => [1, 2, 'down'],
            'fewer refunds' => [2, 1, 'up'],
            'same refunds' => [1, 1, null],
            'no refunds' => [0, 0, null],
        ];
    }
}
