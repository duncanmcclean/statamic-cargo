<?php

namespace DuncanMcClean\Cargo\Commands\Migration\Concerns;

use Illuminate\Support\Collection;

trait MapsLineItems
{
    private function mapLineItems(Collection $data): array
    {
        return collect($data->get('items'))->map(function ($lineItem) {
            $total = $lineItem['total'] ?? 0;
            $quantity = $lineItem['quantity'] ?? 1;

            return array_filter([
                'id' => $lineItem['id'],
                'product' => $lineItem['product'],
                'variant' => $lineItem['variant']['variant'] ?? $lineItem['variant'] ?? null,
                'quantity' => $quantity,
                'unit_price' => $quantity ? (int) round($total / $quantity) : $total,
                'sub_total' => $total,
                'total' => $total,
                'tax_breakdown' => isset($lineItem['tax']) ? [
                    [
                        'rate' => $lineItem['tax']['rate'],
                        'description' => 'Unknown',
                        'zone' => 'Unknown',
                        'amount' => $lineItem['tax']['amount'],
                    ],
                ] : null,
                'download_count' => isset($lineItem['metadata']['download_history'])
                    ? count($lineItem['metadata']['download_history'])
                    : null,
                ...$lineItem['metadata'] ?? [],
            ]);
        })->values()->all();
    }
}
