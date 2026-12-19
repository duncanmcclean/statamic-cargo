<?php

namespace DuncanMcClean\Cargo\Fieldtypes;

use DuncanMcClean\Cargo\Contracts\Orders\Order as OrderContract;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Http\Controllers\CP\Orders\QueriesOrderSearch;
use DuncanMcClean\Cargo\Http\Resources\CP\Orders\Order as OrderResource;
use Statamic\CP\Column;
use Statamic\CP\Columns;
use Statamic\Facades\User;
use Statamic\Fieldtypes\Relationship;
use Statamic\Query\Scopes\Filters\Concerns\QueriesFilters;
use Statamic\Statamic;

class Orders extends Relationship
{
    use QueriesFilters, QueriesOrderSearch;

    protected $canEdit = true;
    protected $canCreate = false;
    protected $canSearch = false;
    protected $formComponent = 'order-publish-form';
    protected $itemComponent = 'related-order';
    protected $formComponentProps = [
        'blueprint' => 'blueprint',
        'reference' => 'reference',
        'initialTitle' => 'title',
        'initialValues' => 'values',
        'initialExtraValues' => 'extraValues',
        'initialMeta' => 'meta',
        'initialReadOnly' => 'readOnly',
        'actions' => 'actions',
        'itemActions' => 'itemActions',
        'itemActionUrl' => 'itemActionUrl',
        'canEditBlueprint' => 'canEditBlueprint',
    ];
    protected $activeFilterBadges;

    public function icon()
    {
        return Statamic::svg('icons/shopping-cart');
    }

    protected function toItemArray($id)
    {
        if (! $order = Order::find($id)) {
            return $this->invalidItemArray($id);
        }

        return (new OrderResource($order))->resolve()['data'];
    }

    protected function authorizeItemData($id): bool
    {
        return $this->authorizeViewable(Order::find($id));
    }

    public function getIndexItems($request)
    {
        if (! User::current()->can('index', OrderContract::class)) {
            return collect();
        }

        $query = $this->getIndexQuery($request);

        $filters = $request->filters;

        $this->activeFilterBadges = $this->queryFilters($query, $filters);

        if ($sort = $this->getSortColumn($request)) {
            $query->orderBy($sort, $this->getSortDirection($request));
        }

        return ($paginate = $request->boolean('paginate', true)) ? $query->paginate() : $query->get();
    }

    public function getResourceCollection($request, $items)
    {
        return (new \DuncanMcClean\Cargo\Http\Resources\CP\Orders\Orders($items))
            ->blueprint(Order::blueprint())
            ->columnPreferenceKey('cargo.orders.columns')
            ->additional(['meta' => [
                'activeFilterBadges' => $this->activeFilterBadges,
            ]]);
    }

    protected function getIndexQuery($request)
    {
        $query = Order::query();

        $this->applyOrderSearch($query, $request->search);

        if ($site = $request->site) {
            $query->where('site', $site);
        }

        if ($request->exclusions) {
            $query->whereNotIn('id', $request->exclusions);
        }

        $this->applyIndexQueryScopes($query, $request->all());

        return $query;
    }

    public function getColumns()
    {
        $columns = Order::blueprint()->columns();

        $this->addColumn($columns, 'status');

        $columns->setPreferred('cargo.orders.columns');

        return $columns
            ->rejectUnlisted()
            ->reject(fn ($column) => $column->field() === 'status') // The "status" column doesn't play well with the generic listing
            ->values();
    }

    private function addColumn(Columns $columns, string $columnKey): void
    {
        $column = Column::make($columnKey)
            ->listable(true)
            ->visible(true)
            ->defaultVisibility(true)
            ->sortable(false);

        $columns->put($columnKey, $column);
    }

    public function augment($values)
    {
        return collect($values)->map(fn ($id) => Order::find($id)?->toShallowAugmentedArray())->filter()->all();
    }
}
