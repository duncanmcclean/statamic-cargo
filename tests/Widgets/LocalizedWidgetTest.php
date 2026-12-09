<?php

namespace Tests\Widgets;

use DuncanMcClean\Cargo\Widgets\TotalSales;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LocalizedWidgetTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.locale', 'fr');
    }

    #[Test]
    public function it_translates_the_total_sales_title_when_the_application_boots_in_french()
    {
        $widget = new TotalSales;
        $widget->setConfig(['days' => 7]);

        $this->assertSame(
            'Nombre total de ventes au cours des 7 derniers jours',
            $widget->component()->toArray()['props']['title']
        );
    }
}
