<?php

namespace DuncanMcClean\Cargo\Http\Resources\API;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Statamic\Fields\Value;

class CartResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request
     * @return array
     */
    public function toArray($request)
    {
        $response = $this->resource
            ->toAugmentedCollection()
            ->withShallowNesting()
            ->toArray();

        $response['line_items'] = array_map(function ($item) {
            $item['product'] = $this->product($item['product']->value());

            if ($variant = $item['variant']?->value()) {
                $item['variant'] = Arr::except($variant->toAugmentedArray(), ['downloads', 'product']);
            }

            return $item;
        }, $response['line_items']->value());

        return $response;
    }

    private function product($product): array
    {
        $product = $product->toAugmentedCollection()->withShallowNesting()->toArray();

        $productVariants = $product['product_variants'] ?? null;

        if ($productVariants instanceof Value) {
            $productVariants = $productVariants->value();
        }

        if (isset($productVariants['options'])) {
            $productVariants['options'] = array_map(
                fn (array $option) => Arr::except($option, 'downloads'),
                $productVariants['options']
            );

            $product['product_variants'] = $productVariants;
        }

        return Arr::except($product, ['updated_by', 'downloads']);
    }
}
