<?php

namespace DuncanMcClean\Cargo\Query\Eloquent;

use Illuminate\Support\Str;

trait QueriesCustomers
{
    /**
     * The "customer" column contains both user IDs and JSON objects for guest customers. In order
     * to query guest customers, we need to handle the query differently depending on the value.
     *
     * We don't need to do this for flat file orders because the Stache uses the getQueryableValue() method.
     */
    private function queryByCustomer($operator = null, $value = null, $boolean = 'and'): self
    {
        if (is_null($value)) {
            $value = $operator;
            $operator = '=';
        }

        if (Str::startsWith($value, 'guest::')) {
            $email = Str::after($value, 'guest::');

            $this->builder->getQuery()->where(function ($query) use ($operator, $email) {
                $query
                    ->where('customer', 'LIKE', '{%')
                    ->where('customer->email', $operator, $email);
            }, boolean: $boolean);

            return $this;
        }

        return parent::where('customer', $operator, $value, $boolean);
    }
}
