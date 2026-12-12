<?php

namespace DuncanMcClean\Cargo\Commands\Migration\Concerns;

use DuncanMcClean\Cargo\Data\States;
use Statamic\Facades\Dictionary;
use Statamic\Support\Str;

trait MapsCountries
{
    /**
     * Simple Commerce saved countries in ISO2, but Cargo uses ISO3. So, we need to convert
     * them, along with the state codes.
     */
    private function mapCountryAndState(string $countryIso2, ?string $stateCode = null): array
    {
        $countries = Dictionary::find('countries')->optionItems();

        $country = array_find($countries, function ($country) use ($countryIso2) {
            return $country->extra()['iso2'] === $countryIso2;
        });

        $states = States::byCountry($country['iso3']);

        $state = $states->filter(function (array $state) use ($stateCode) {
            $code = Str::after($stateCode, '-');

            return strtolower($state['code']) === strtolower($code);
        })->first();

        return [$country['iso3'] ?? $countryIso2, $state['code'] ?? $stateCode];
    }
}
