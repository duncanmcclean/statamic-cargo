<?php

namespace Tests\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Widgets\NewCustomers;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class NewCustomersTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 12:00:00'));
    }

    #[Test]
    public function it_counts_orders_from_new_customers_in_the_past_30_days()
    {
        Order::make()->date(Carbon::parse('2026-12-11 09:00:00'))->set('new_customer', true)->save();
        Order::make()->date(Carbon::parse('2026-11-11 00:00:00'))->set('new_customer', true)->save();
        Order::make()->date(Carbon::parse('2026-11-10 23:59:59'))->set('new_customer', true)->save();
        Order::make()->date(Carbon::parse('2026-12-11 09:00:00'))->save();

        $component = (new NewCustomers)->component()->toArray();

        $this->assertEquals('New Customers past 30 days', $component['props']['title']);
        $this->assertEquals(2, $component['props']['value']);
    }

    #[Test]
    public function it_only_counts_orders_from_the_selected_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/'],
        ]);

        Site::setSelected('de');

        Order::make()->site('en')->date(Carbon::now())->set('new_customer', true)->save();
        Order::make()->site('de')->date(Carbon::now())->set('new_customer', true)->save();

        $component = (new NewCustomers)->component()->toArray();

        $this->assertEquals(1, $component['props']['value']);
    }

    #[Test]
    public function it_compares_new_customers_against_the_previous_period()
    {
        Order::make()->date(Carbon::parse('2026-10-20 00:00:00'))->set('new_customer', true)->save();
        Order::make()->date(Carbon::parse('2026-10-21 00:00:00'))->save();
        Order::make()->date(Carbon::parse('2026-12-01 00:00:00'))->set('new_customer', true)->save();
        Order::make()->date(Carbon::parse('2026-12-02 00:00:00'))->set('new_customer', true)->save();

        $component = (new NewCustomers)->component()->toArray();

        $this->assertEquals(100, $component['props']['trend']);
        $this->assertEquals('up', $component['props']['trendDirection']);
    }

    #[Test]
    public function it_compares_against_a_previous_period_of_equal_length()
    {
        foreach (range(0, 89) as $daysAgo) {
            Order::make()->date(Carbon::now()->subDays($daysAgo))->set('new_customer', true)->save();
        }

        $component = (new NewCustomers)->component()->toArray();

        $this->assertEquals(0, $component['props']['trend']);
    }
}
