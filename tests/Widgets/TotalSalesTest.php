<?php

namespace Tests\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\TotalSales;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class TotalSalesTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 12:00:00'));
    }

    #[Test]
    public function it_counts_orders_from_the_past_30_days()
    {
        Order::make()->date(Carbon::parse('2026-12-11 09:00:00'))->save();
        Order::make()->date(Carbon::parse('2026-11-11 00:00:00'))->save();
        Order::make()->date(Carbon::parse('2026-11-10 23:59:59'))->save();

        $component = (new TotalSales)->component()->toArray();

        $this->assertEquals('Total Sales past 30 days', $component['props']['title']);
        $this->assertEquals(2, $component['props']['value']);
    }

    #[Test]
    public function it_counts_orders_from_a_configurable_number_of_days()
    {
        Order::make()->date(Carbon::parse('2026-12-04 00:00:00'))->save();
        Order::make()->date(Carbon::parse('2026-12-03 23:59:59'))->save();

        $widget = new TotalSales;
        $widget->setConfig(['days' => 7]);

        $component = $widget->component()->toArray();

        $this->assertEquals('Total Sales past 7 days', $component['props']['title']);
        $this->assertEquals(1, $component['props']['value']);
    }

    #[Test]
    public function it_only_counts_orders_from_the_selected_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/'],
        ]);

        Site::setSelected('de');

        Order::make()->site('en')->date(Carbon::now())->save();
        Order::make()->site('de')->date(Carbon::now())->save();
        Order::make()->site('de')->date(Carbon::now())->save();

        $component = (new TotalSales)->component()->toArray();

        $this->assertEquals(2, $component['props']['value']);
    }

    #[Test]
    #[DataProvider('trendProvider')]
    public function it_compares_against_the_previous_period(int $previousPeriodCount, int $currentPeriodCount, int $expectedTrend, ?string $expectedDirection)
    {
        for ($i = 0; $i < $previousPeriodCount; $i++) {
            Order::make()->date(Carbon::parse('2026-10-11 00:00:00'))->save();
        }

        for ($i = 0; $i < $currentPeriodCount; $i++) {
            Order::make()->date(Carbon::parse('2026-11-11 00:00:00'))->save();
        }

        Order::make()->date(Carbon::parse('2026-10-10 23:59:59'))->save();

        $component = (new TotalSales)->component()->toArray();

        $this->assertEquals($expectedTrend, $component['props']['trend']);
        $this->assertSame($expectedDirection, $component['props']['trendDirection']);
    }

    public static function trendProvider(): array
    {
        return [
            'more sales' => [2, 3, 50, 'up'],
            'fewer sales' => [4, 1, -75, 'down'],
            'same sales' => [2, 2, 0, null],
            'first sales' => [0, 2, 100, 'up'],
            'no sales' => [0, 0, 0, null],
        ];
    }

    #[Test]
    public function it_compares_against_a_previous_period_of_equal_length()
    {
        foreach (range(0, 89) as $daysAgo) {
            Order::make()->date(Carbon::now()->subDays($daysAgo))->save();
        }

        $component = (new TotalSales)->component()->toArray();

        $this->assertEquals(0, $component['props']['trend']);
    }
}
