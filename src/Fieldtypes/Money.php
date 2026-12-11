<?php

namespace DuncanMcClean\Cargo\Fieldtypes;

use DuncanMcClean\Cargo\Support;
use Statamic\Facades\Site;
use Statamic\Fields\Fieldtype;
use Statamic\Statamic;

class Money extends Fieldtype
{
    public function configFieldItems(): array
    {
        return [
            'save_zero_value' => [
                'type' => 'toggle',
                'display' => __('Save Zero Value?'),
                'instructions' => __('cargo::fieldtypes.money.config.save_zero_value'),
            ],
        ];
    }

    public function icon()
    {
        return Statamic::svg('icons/money-cash-bill');
    }

    public function preload()
    {
        return Support\Money::get($this->determineSite());
    }

    public function preProcess($data)
    {
        if (! $data && ! $this->config('save_zero_value', false)) {
            return null;
        }

        if (! $data) {
            $data = 0;
        }

        // Replaces the second-last character with a decimal point
        if (! str_contains($data, '.')) {
            $sign = $data < 0 ? '-' : '';
            $digits = str_pad(ltrim($data, '-'), 3, '0', STR_PAD_LEFT);

            $data = $sign.substr_replace($digits, '.', -2, 0);
        }

        return $data ?? 0;
    }

    public function process($data)
    {
        if (! $data && ! $this->config('save_zero_value', false)) {
            return null;
        }

        if (! str_contains($data, '.')) {
            return (int) ($data * 100);
        }

        [$whole, $decimal] = explode('.', $data);
        $decimal = str_pad(substr($decimal, 0, 2), 2, '0');

        return (int) ($whole.$decimal);
    }

    public function augment($value)
    {
        if (! $value && ! $this->config('save_zero_value', false)) {
            return null;
        }

        return Support\Money::format($value ?? 0, $this->determineSite());
    }

    public function preProcessIndex($data)
    {
        if (! $data && ! $this->config('save_zero_value', false)) {
            return null;
        }

        return Support\Money::format($data ?? 0, $this->determineSite());
    }

    private function determineSite(): \Statamic\Sites\Site
    {
        $site = Statamic::isCpRoute() ? Site::selected() : Site::current();

        if ($this->field?->parent() && method_exists($this->field->parent(), 'site') && $this->field->parent()->site()) {
            $site = $this->field->parent()->site();
        }

        return $site;
    }
}
