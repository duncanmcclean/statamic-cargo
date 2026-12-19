<?php

namespace DuncanMcClean\Cargo\Http\Requests\Cart;

use DuncanMcClean\Cargo\Contracts\Products\Product as ProductContract;
use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Facades\Product;
use DuncanMcClean\Cargo\Http\Requests\CustomizableFormRequest;
use DuncanMcClean\Cargo\Rules\UniqueCustomerEmail;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\Rule;
use Statamic\Facades\Site;
use Statamic\Rules\EmailWithoutPathCharacters;

class AddLineItemRequest extends CustomizableFormRequest
{
    use Localizable;

    protected string $form = 'cart:add';

    public function rules(): array
    {
        return [
            'product' => [
                'required',
                function ($attribute, $value, $fail) {
                    $product = $this->product();

                    if (! $product) {
                        return $fail(__('cargo::validation.product_not_found'));
                    }

                    if (
                        ! in_array($product->collectionHandle(), config('statamic.cargo.products.collections'))
                        || $product->status() !== 'published'
                    ) {
                        $fail(__('cargo::validation.product_not_found'));
                    }
                },
            ],
            'variant' => [
                Rule::requiredIf(fn () => $this->product()?->isVariantProduct()),
                function ($attribute, $value, $fail) {
                    $product = $this->product();

                    if ($product?->isVariantProduct()) {
                        $variant = $product->variant($value);

                        if (! $variant) {
                            return $fail(__('cargo::validation.variant_not_found'));
                        }
                    }

                },
            ],
            'quantity' => ['nullable', 'integer', 'gt:0'],
            'customer' => ['nullable', 'array'],
            'customer.email' => ['nullable', 'email:filter', new EmailWithoutPathCharacters, new UniqueCustomerEmail],
            'email' => ['nullable', 'email:filter', new EmailWithoutPathCharacters, new UniqueCustomerEmail],
        ];
    }

    public function product(): ?ProductContract
    {
        return Product::find($this->input('product'))?->in(Cart::current()->site()->handle());
    }

    public function validateResolved()
    {
        // If this was submitted from a front-end form, we want to use the appropriate language
        // for the translation messages. If there's no previous url, it was likely submitted
        // directly in a headless format. In that case, we'll just use the default lang.
        $site = ($previousUrl = $this->previousUrl()) ? Site::findByUrl($previousUrl) : null;

        return $this->withLocale($site?->lang(), fn () => parent::validateResolved());
    }

    private function previousUrl()
    {
        return ($referrer = request()->header('referer'))
            ? url()->to($referrer)
            : session()->previousUrl();
    }
}
