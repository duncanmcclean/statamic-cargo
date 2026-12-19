<?php

namespace Tests\Fieldtypes;

use DuncanMcClean\Cargo\Facades\Order;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class OrdersFieldtypeTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function lists_orders()
    {
        $this->makeOrders();

        $this
            ->getOrders()
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1001, 1002, 1003]);
    }

    #[Test]
    public function can_search_orders_by_order_number()
    {
        $this->makeOrders();

        $this
            ->getOrders(['search' => '#1002'])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1002]);
    }

    #[Test]
    public function can_search_orders_by_guest_customer_email()
    {
        $this->makeOrders();

        $this
            ->getOrders(['search' => 'jane@'])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1002]);
    }

    #[Test]
    public function search_does_not_bypass_filters()
    {
        $this->makeOrders();

        $filters = base64_encode(json_encode(['order_status' => ['status' => 'shipped']]));

        $this
            ->getOrders(['search' => 'example.com', 'filters' => $filters])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1002]);
    }

    #[Test]
    public function can_filter_orders_by_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_GB', 'attributes' => ['currency' => 'GBP']],
            'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR', 'attributes' => ['currency' => 'EUR']],
        ]);

        Order::make()->orderNumber(1001)->site('en')->save();
        Order::make()->orderNumber(1002)->site('fr')->save();

        $this
            ->getOrders(['site' => 'fr'])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1002]);
    }

    #[Test]
    public function excludes_orders()
    {
        $this->makeOrders();

        $this
            ->getOrders(['exclusions' => [Order::query()->where('order_number', 1002)->first()->id()]])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1001, 1003]);
    }

    #[Test]
    public function can_sort_orders()
    {
        $this->makeOrders();

        $this
            ->getOrders(['sort' => 'order_number', 'order' => 'desc'])
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1003, 1002, 1001]);
    }

    #[Test]
    public function doesnt_list_orders_without_permission()
    {
        $this->makeOrders();

        Role::make('editor')->addPermission('access cp')->save();

        $this
            ->actingAs(User::make()->assignRole('editor')->save())
            ->getJson(cp_route('relationship.index', [
                'config' => base64_encode(json_encode(['type' => 'orders'])),
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function returns_order_data()
    {
        $this->makeOrders();

        $order = Order::query()->where('order_number', 1002)->first();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->postJson(cp_route('relationship.data'), [
                'config' => base64_encode(json_encode(['type' => 'orders'])),
                'selections' => [$order->id()],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.order_number', 1002);
    }

    #[Test]
    public function doesnt_return_order_data_without_permission()
    {
        $this->makeOrders();

        Role::make('editor')->addPermission('access cp')->save();

        $order = Order::query()->where('order_number', 1002)->first();

        $this
            ->actingAs(User::make()->assignRole('editor')->save())
            ->postJson(cp_route('relationship.data'), [
                'config' => base64_encode(json_encode(['type' => 'orders'])),
                'selections' => [$order->id()],
            ])
            ->assertOk()
            ->assertJsonPath('data.0.invalid', true)
            ->assertJsonMissingPath('data.0.order_number');
    }

    private function getOrders(array $parameters = [])
    {
        return $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('relationship.index', [
                'config' => base64_encode(json_encode(['type' => 'orders'])),
                'sort' => 'order_number',
                ...$parameters,
            ]));
    }

    private function makeOrders(): void
    {
        Order::make()->orderNumber(1001)->status('payment_received')->customer(['name' => 'John Smith', 'email' => 'john@example.com'])->save();
        Order::make()->orderNumber(1002)->status('shipped')->customer(['name' => 'Jane Doe', 'email' => 'jane@example.com'])->save();
        Order::make()->orderNumber(1003)->status('payment_pending')->customer(['name' => 'Sam Seaborn', 'email' => 'sam@example.org'])->save();
    }
}
