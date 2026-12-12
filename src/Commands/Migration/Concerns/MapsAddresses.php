<?php

namespace DuncanMcClean\Cargo\Commands\Migration\Concerns;

use Illuminate\Support\Collection;

trait MapsAddresses
{
    use MapsCountries;

    private function mapAddresses(Collection $data): array
    {
        $useShippingAddressForBilling = $data->get('use_shipping_address_for_billing') === true
            || $data->get('use_shipping_address_for_billing') == 1;

        $shippingCountry = $shippingState = $billingCountry = $billingState = null;

        if ($data->get('shipping_country')) {
            [$shippingCountry, $shippingState] = $this->mapCountryAndState(
                $data->get('shipping_country'),
                $data->get('shipping_region')
            );
        }

        if ($data->get('billing_country')) {
            [$billingCountry, $billingState] = $this->mapCountryAndState(
                $data->get('billing_country'),
                $data->get('billing_region')
            );
        }

        $shippingAddress = array_filter([
            'name' => $shippingName = $data->get('shipping_name'),
            'line_1' => $shippingLine1 = $data->get('shipping_address', $data->get('shipping_address_line1')),
            'line_2' => $shippingLine2 = $data->get('shipping_address_line2'),
            'city' => $shippingCity = $data->get('shipping_city'),
            'postcode' => $shippingPostcode = $data->get('shipping_zip_code', $data->get('shipping_postal_code')),
            'country' => $shippingCountry,
            'state' => $shippingState,
        ]);

        $billingAddress = array_filter([
            'name' => $useShippingAddressForBilling ? $shippingName : $data->get('billing_name'),
            'line_1' => $useShippingAddressForBilling ? $shippingLine1 : $data->get('billing_address', $data->get('billing_address_line1')),
            'line_2' => $useShippingAddressForBilling ? $shippingLine2 : $data->get('billing_address_line2'),
            'city' => $useShippingAddressForBilling ? $shippingCity : $data->get('billing_city'),
            'postcode' => $useShippingAddressForBilling ? $shippingPostcode : $data->get('billing_zip_code', $data->get('billing_postal_code')),
            'country' => $useShippingAddressForBilling ? $shippingCountry : $billingCountry,
            'state' => $useShippingAddressForBilling ? $shippingState : $billingState,
        ]);

        return [
            'shipping_address' => ! empty($shippingAddress) ? $shippingAddress : null,
            'billing_address' => ! empty($billingAddress) ? $billingAddress : null,
        ];
    }
}
