<?php

namespace Tests\Discounts;

use DuncanMcClean\Cargo\Contracts\Discounts\DiscountRepository as DiscountRepositoryContract;
use DuncanMcClean\Cargo\Discounts\Eloquent\DiscountModel;
use DuncanMcClean\Cargo\Discounts\Eloquent\DiscountRepository;
use DuncanMcClean\Cargo\Facades\Discount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Statamic;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class ViewDiscountsTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk, RefreshDatabase;

    #[Test]
    public function can_view_discounts()
    {
        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->get(cp_route('cargo.discounts.index'))
            ->assertOk();
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function sorts_discounts_by_title_by_default(string $repository)
    {
        $this->useRepository($repository);

        Discount::make()->handle('b')->title('Black Friday')->type('percentage_off')->save();
        Discount::make()->handle('c')->title('Christmas')->type('percentage_off')->save();
        Discount::make()->handle('a')->title('Autumn')->type('percentage_off')->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.discounts.index'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Autumn', 'Black Friday', 'Christmas']);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function can_search_discounts_by_title(string $repository)
    {
        $this->useRepository($repository);

        Discount::make()->handle('summer')->title('Summer Sale')->type('percentage_off')->save();
        Discount::make()->handle('winter')->title('Winter Sale')->type('percentage_off')->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.discounts.index', ['search' => 'Summer']))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Summer Sale']);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function can_search_discounts_by_discount_code(string $repository)
    {
        $this->useRepository($repository);

        Discount::make()->handle('summer')->title('Summer Sale')->type('percentage_off')->set('discount_code', 'SUN25')->save();
        Discount::make()->handle('winter')->title('Winter Sale')->type('percentage_off')->set('discount_code', 'SNOW10')->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.discounts.index', ['search' => 'SNOW']))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Winter Sale']);
    }

    #[Test]
    #[DataProvider('repositoryProvider')]
    public function search_does_not_bypass_filters(string $repository)
    {
        $this->useRepository($repository);

        Discount::make()->handle('summer')->title('Summer Sale')->type('percentage_off')->set('discount_code', 'SUMMER')->save();
        Discount::make()->handle('summer-shipping')->title('Summer Shipping')->type('amount_off')->save();

        $filters = base64_encode(json_encode(['discount_type' => ['type' => 'amount_off']]));

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->getJson(cp_route('cargo.discounts.index', ['search' => 'Summer', 'filters' => $filters]))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Summer Shipping']);
    }

    public static function repositoryProvider(): array
    {
        return ['stache' => ['stache'], 'eloquent' => ['eloquent']];
    }

    #[Test]
    public function cant_view_discounts_without_permissions()
    {
        Role::make('test')->addPermission('access cp')->save();

        $this
            ->actingAs(User::make()->assignRole('test')->save())
            ->get(cp_route('cargo.discounts.index'))
            ->assertRedirect('/cp');
    }

    private function useRepository(string $repository): void
    {
        if ($repository !== 'eloquent') {
            return;
        }

        config()->set('statamic.cargo.discounts', [
            'repository' => 'eloquent',
            'model' => DiscountModel::class,
            'table' => 'cargo_discounts',
        ]);

        $this->app->bind('cargo.discounts.eloquent.model', fn () => DiscountModel::class);

        Statamic::repository(DiscountRepositoryContract::class, DiscountRepository::class);
    }
}
