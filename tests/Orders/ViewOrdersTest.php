<?php

namespace Tests\Orders;

use DuncanMcClean\Cargo\Contracts\Orders\OrderRepository as OrderRepositoryContract;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Orders\Eloquent\LineItemModel;
use DuncanMcClean\Cargo\Orders\Eloquent\OrderModel;
use DuncanMcClean\Cargo\Orders\Eloquent\OrderRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Statamic;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class ViewOrdersTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk, RefreshDatabase;

    #[Test]
    public function can_view_order()
    {
        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->get(cp_route('cargo.orders.index'))
            ->assertOk();
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function can_search_orders_by_order_number(string $repository)
    {
        $this->useRepository($repository);
        $this->makeOrders();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.orders.index', ['search' => '#1001']))
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1001]);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function can_search_orders_by_guest_customer_email(string $repository)
    {
        $this->useRepository($repository);
        $this->makeOrders();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.orders.index', ['search' => 'jane@']))
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1002]);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function can_search_orders_by_user_email(string $repository)
    {
        $this->useRepository($repository);
        $this->makeOrders();

        User::make()->id('sam')->email('sam@example.com')->save();
        Order::make()->orderNumber(1003)->status('shipped')->customer('sam')->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.orders.index', ['search' => 'sam@example']))
            ->assertOk()
            ->assertJsonPath('data.*.order_number', [1003]);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function search_does_not_bypass_filters(string $repository)
    {
        $this->useRepository($repository);
        $this->makeOrders();

        $filters = base64_encode(json_encode(['order_status' => ['status' => 'shipped']]));

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.orders.index', ['search' => '1001', 'filters' => $filters]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.orders.index', ['search' => 'john@', 'filters' => $filters]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public static function repositoryProvider(): array
    {
        return ['stache' => ['stache'], 'eloquent' => ['eloquent']];
    }

    #[Test]
    public function cant_view_order_without_permissions()
    {
        Role::make('test')->addPermission('access cp')->save();

        $this
            ->actingAs(User::make()->assignRole('test')->save())
            ->get(cp_route('cargo.orders.index'))
            ->assertRedirect('/cp');
    }

    private function useRepository(string $repository): void
    {
        if ($repository !== 'eloquent') {
            return;
        }

        config()->set('statamic.cargo.orders', [
            'repository' => 'eloquent',
            'model' => OrderModel::class,
            'table' => 'cargo_orders',
        ]);

        $this->app->bind('cargo.orders.eloquent.model', fn () => OrderModel::class);
        $this->app->bind('cargo.orders.eloquent.line_items_model', fn () => LineItemModel::class);

        Statamic::repository(OrderRepositoryContract::class, OrderRepository::class);
    }

    private function makeOrders(): void
    {
        Order::make()
            ->orderNumber(1001)
            ->status('payment_received')
            ->customer(['name' => 'John Smith', 'email' => 'john@example.com'])
            ->save();

        Order::make()
            ->orderNumber(1002)
            ->status('shipped')
            ->customer(['name' => 'Jane Doe', 'email' => 'jane@example.com'])
            ->save();
    }
}
