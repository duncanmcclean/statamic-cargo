<?php

namespace DuncanMcClean\Cargo\Widgets;

use Carbon\Carbon;
use DuncanMcClean\Cargo\Facades\Order;
use Statamic\Facades\Site;
use Statamic\Widgets\VueComponent;
use Statamic\Widgets\Widget;

class RefundedOrders extends Widget
{
    use Concerns\CalculatesStatistics;

    public function component()
    {
        $days = $this->config('days', 30);

        $refundedOrders = Order::query()
            ->where('site', Site::selected()->handle())
            ->where('date', '>=', Carbon::now()->subDays($days)->startOfDay())
            ->where('amount_refunded', '>', 0)
            ->count();

        $refundedOrdersLastPeriod = Order::query()
            ->where('site', Site::selected()->handle())
            ->where('date', '<', Carbon::now()->subDays($days)->startOfDay())
            ->where('date', '>=', Carbon::now()->subDays($days * 2 + 1)->startOfDay())
            ->where('amount_refunded', '>', 0)
            ->count();

        [$trend, $trendDirection] = $this->calculateTrend($refundedOrders, $refundedOrdersLastPeriod);

        $trendDirection = match ($trendDirection) {
            'up' => 'down',
            'down' => 'up',
            default => null,
        };

        return VueComponent::render('statistic-widget', [
            'title' => __('Refunded Orders past :days days', ['days' => $days]),
            'value' => $refundedOrders,
            'trend' => $trend,
            'trendDirection' => $trendDirection,
        ]);
    }
}
