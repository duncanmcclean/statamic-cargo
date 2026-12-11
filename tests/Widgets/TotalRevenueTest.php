<?php

namespace Tests\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\TotalRevenue;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class TotalRevenueTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function it_compares_against_a_previous_period_of_equal_length()
    {
        $this->travelTo(Carbon::parse('2026-12-11 12:00:00'));

        foreach (range(0, 89) as $daysAgo) {
            Order::make()->date(Carbon::now()->subDays($daysAgo))->grandTotal(1000)->save();
        }

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals(0, $component['props']['trend']);
    }
}
