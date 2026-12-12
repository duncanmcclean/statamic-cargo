<?php

namespace Tests\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\TotalRevenue;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class TotalRevenueTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 12:00:00'));
    }

    #[Test]
    public function it_sums_the_grand_total_of_orders_from_the_past_30_days()
    {
        Order::make()->date(Carbon::parse('2026-12-11 09:00:00'))->grandTotal(1050)->save();
        Order::make()->date(Carbon::parse('2026-11-11 00:00:00'))->grandTotal(2500)->save();
        Order::make()->date(Carbon::parse('2026-11-10 23:59:59'))->grandTotal(10000)->save();

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals('Total Revenue past 30 days', $component['props']['title']);
        $this->assertEquals('£35.50', $component['props']['value']);
    }

    #[Test]
    public function it_only_sums_orders_from_the_selected_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/', 'attributes' => ['currency' => 'GBP']],
            'de' => ['name' => 'German', 'locale' => 'en_US', 'url' => 'http://test.com/de/', 'attributes' => ['currency' => 'GBP']],
        ]);

        Site::setSelected('de');

        Order::make()->site('en')->date(Carbon::now())->grandTotal(1000)->save();
        Order::make()->site('de')->date(Carbon::now())->grandTotal(2000)->save();

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals('£20.00', $component['props']['value']);
    }

    #[Test]
    public function it_formats_revenue_in_the_currency_of_the_selected_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/', 'attributes' => ['currency' => 'GBP']],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/', 'attributes' => ['currency' => 'EUR']],
        ]);

        Site::setSelected('de');

        Order::make()->site('de')->date(Carbon::now())->grandTotal(123456)->save();

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals('1.234,56 €', preg_replace('/\s/u', ' ', $component['props']['value']));
    }

    #[Test]
    public function it_compares_revenue_rather_than_the_number_of_orders()
    {
        Order::make()->date(Carbon::parse('2026-10-20 00:00:00'))->grandTotal(1000)->save();
        Order::make()->date(Carbon::parse('2026-10-21 00:00:00'))->grandTotal(1000)->save();
        Order::make()->date(Carbon::parse('2026-12-01 00:00:00'))->grandTotal(3000)->save();

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals(50, $component['props']['trend']);
        $this->assertEquals('up', $component['props']['trendDirection']);
    }

    #[Test]
    public function it_compares_against_a_previous_period_of_equal_length()
    {
        foreach (range(0, 89) as $daysAgo) {
            Order::make()->date(Carbon::now()->subDays($daysAgo))->grandTotal(1000)->save();
        }

        $component = (new TotalRevenue)->component()->toArray();

        $this->assertEquals(0, $component['props']['trend']);
    }
}
