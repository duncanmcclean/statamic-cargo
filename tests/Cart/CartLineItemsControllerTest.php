<?php

namespace Tests\Cart;

use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Facades\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\UserBlueprintFound;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class CartLineItemsControllerTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        Cart::forgetCurrentCart();
    }

    #[Test]
    public function it_adds_a_product_to_the_cart()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_adds_the_product_localization_for_the_carts_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_GB', 'url' => 'http://localhost/', 'attributes' => ['currency' => 'GBP']],
            'jp' => ['name' => 'Japanese', 'locale' => 'ja_JP', 'url' => 'http://localhost/jp/', 'attributes' => ['currency' => 'JPY']],
        ]);

        Collection::make('products')->sites(['en', 'jp'])->save();
        $english = tap(Entry::make()->collection('products')->locale('en')->data(['price' => 5000]))->save();
        $japanese = tap($english->makeLocalization('jp')->data(['price' => 9000]))->save();

        $this
            ->from('http://localhost/jp/products')
            ->post('/!/cargo/cart/line-items', ['product' => $english->id()])
            ->assertSessionHasNoErrors();

        $cart = Cart::query()->first();

        $this->assertEquals('jp', $cart->site()->handle());
        $this->assertEquals([$japanese->id()], $cart->lineItems()->map->product()->map->id()->all());
        $this->assertEquals(9000, $cart->grandTotal());
    }

    #[Test]
    public function it_doesnt_add_a_product_without_a_localization_for_the_carts_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_GB', 'url' => 'http://localhost/', 'attributes' => ['currency' => 'GBP']],
            'jp' => ['name' => 'Japanese', 'locale' => 'ja_JP', 'url' => 'http://localhost/jp/', 'attributes' => ['currency' => 'JPY']],
        ]);

        Collection::make('products')->sites(['en', 'jp'])->save();
        $english = tap(Entry::make()->collection('products')->locale('en')->data(['price' => 5000]))->save();

        $this
            ->from('http://localhost/jp/products')
            ->post('/!/cargo/cart/line-items', ['product' => $english->id()])
            ->assertSessionHasErrors('product');

        $this->assertNull(Cart::query()->first());
    }

    #[Test]
    public function it_redirects_when_adding_a_line_item()
    {
        $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->from('/products')
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                '_redirect' => '/cart',
            ])
            ->assertRedirect('/cart');
    }

    #[Test]
    public function it_doesnt_redirect_to_external_urls_when_adding_a_line_item()
    {
        $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->from('/products')
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                '_redirect' => 'https://evil.com/path',
            ])
            ->assertRedirect('/products');
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_and_expects_json_response()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->postJson('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'customer', 'line_items']])
            ->assertJsonPath('data.id', $cart->id());

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_shallow_augments_nested_entries_on_the_line_item_product()
    {
        $this->makeCart();
        $product = $this->makeProductLinkingToNestedPages();

        $response = $this
            ->postJson('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertOk();

        $page = $response->json('data.line_items.0.product.page_builder.0.page.0');

        $this->assertEquals('Page A', $page['title']);
        $this->assertArrayNotHasKey('page_builder', $page);
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_and_uses_custom_form_request()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:add']),
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('gift_note');

        $cart = $cart->fresh();

        $this->assertCount(0, $cart->lineItems());
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_when_it_passes_the_custom_form_request()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:add']),
                'product' => $product->id(),
                'quantity' => 2,
                'gift_note' => 'Happy Birthday!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());
        $this->assertEquals(2, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    #[DataProvider('invalidQuantityProvider')]
    public function it_doesnt_add_a_product_to_the_cart_when_quantity_fails_cargo_or_custom_form_request_rules($quantity)
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:add']),
                'product' => $product->id(),
                'quantity' => $quantity,
                'gift_note' => 'Happy Birthday!',
            ])
            ->assertSessionHasErrors('quantity')
            ->assertSessionDoesntHaveErrors('gift_note');

        $cart = $cart->fresh();

        $this->assertCount(0, $cart->lineItems());
    }

    public static function invalidQuantityProvider(): array
    {
        return [
            'fails cargo rules' => [-5],
            'fails custom form request rules' => [10],
        ];
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_the_product_fails_cargo_rules_with_custom_form_request()
    {
        $cart = $this->makeCart();

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:add']),
                'product' => 'does-not-exist',
                'quantity' => 1,
                'gift_note' => 'Happy Birthday!',
            ])
            ->assertSessionHasErrors('product');

        $cart = $cart->fresh();

        $this->assertCount(0, $cart->lineItems());
    }

    #[Test]
    #[DataProvider('ignoredFormRequestProvider')]
    public function it_adds_a_product_to_the_cart_and_ignores_custom_form_request_it_cant_use($request)
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => $request(),
                'product' => $product->id(),
                'quantity' => -5,
            ])
            ->assertSessionHasErrors('quantity')
            ->assertSessionDoesntHaveErrors(['_request', 'gift_note']);

        $this
            ->post('/!/cargo/cart/line-items', [
                '_request' => $request(),
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());
    }

    public static function ignoredFormRequestProvider(): array
    {
        return [
            'not encrypted' => [fn () => 'not-encrypted'],
            'not a string' => [fn () => ['foo' => 'bar']],
            'legacy token' => [fn () => encrypt(CartLineItemsFormRequest::class)],
            'class does not exist' => [fn () => encrypt(['class' => 'App\\Http\\Requests\\DoesNotExist', 'form' => 'cart:add'])],
            'class is not a form request' => [fn () => encrypt(['class' => \stdClass::class, 'form' => 'cart:add'])],
            'generated for another form' => [fn () => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:update'])],
        ];
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_with_data()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                'note' => 'This is a present for my friend. Please wrap it in birthday paper.',
                'message' => 'Happy Birthday, friend!',
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());

        $this->assertEquals([
            'note' => 'This is a present for my friend. Please wrap it in birthday paper.',
            'message' => 'Happy Birthday, friend!',
        ], $cart->lineItems()->first()->data()->all());
    }

    #[Test]
    public function it_ignores_reserved_keys_when_adding_a_product_to_the_cart()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();
        $product->set('price', 1500)->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                'id' => 'attacker-chosen-id',
                'unit_price' => 1,
                'sub_total' => 1,
                'tax_total' => 1,
                'discount_total' => 1,
                'total' => 1,
                'download_count' => -1000,
                'product_title' => 'Not the real title',
                'variant_name' => 'Not the real variant',
                'tax_breakdown' => [['rate' => 99]],
                'note' => 'Please wrap it in birthday paper.',
            ])
            ->assertRedirect();

        $lineItem = $cart->fresh()->lineItems()->first();

        $this->assertNotEquals('attacker-chosen-id', $lineItem->id());
        $this->assertEquals(1500, $lineItem->unitPrice());
        $this->assertEquals(1500, $lineItem->subTotal());
        $this->assertEquals(1500, $lineItem->total());
        $this->assertEquals(['note' => 'Please wrap it in birthday paper.'], $lineItem->data()->all());
    }

    #[Test]
    public function it_adds_a_variant_product_to_the_cart()
    {
        $cart = $this->makeCart();
        $product = $this->makeVariantProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'variant' => 'Red',
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals('Red', $cart->lineItems()->first()->variant()->key());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function a_validation_error_is_thrown_when_product_is_invalid()
    {
        $cart = $this->makeCart();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => 'invalid-product',
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('product');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    /**
     * @see https://github.com/duncanmcclean/statamic-cargo/issues/357
     */
    #[Test]
    public function a_validation_error_is_thrown_when_product_is_unpublished()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();
        $product->published(false)->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertSessionHasErrors(['product' => 'The product is invalid.']);

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function a_validation_error_is_thrown_when_product_is_invalid_and_a_variant_is_provided()
    {
        $cart = $this->makeCart();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => 'invalid-product',
                'variant' => 'invalid-variant',
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('product');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function a_validation_error_is_thrown_when_customer_is_not_an_array()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                'customer' => 'foo',
            ])
            ->assertSessionHasErrors('customer');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function a_validation_error_is_thrown_when_variant_is_invalid()
    {
        $cart = $this->makeCart();
        $product = $this->makeVariantProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'variant' => 'invalid-variant',
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('variant');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_when_stock_is_greater_than_quantity()
    {
        $cart = $this->makeCart();

        $product = $this->makeProduct();
        $product->set('stock', 10)->save();

        Collection::find('products')->entryBlueprint()->ensureField('stock', [
            'type' => 'integer',
        ])->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 5,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(5, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_stock_is_less_than_quantity()
    {
        $cart = $this->makeCart();

        $product = $this->makeProduct();
        $product->set('stock', 3)->save();

        Collection::find('products')->entryBlueprint()->ensureField('stock', [
            'type' => 'integer',
        ])->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 5,
            ])
            ->assertSessionHasErrors('product');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_adds_a_variant_product_to_the_cart_when_stock_is_greater_than_quantity()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $product->set('product_variants', [
            'variants' => [['name' => 'Colour', 'values' => ['Red', 'Yellow', 'Blue']]],
            'options' => [
                ['key' => 'Red', 'variant' => 'Red', 'price' => 1000, 'stock' => 10],
                ['key' => 'Yellow', 'variant' => 'Yellow', 'price' => 1500, 'stock' => 10],
                ['key' => 'Blue', 'variant' => 'Blue', 'price' => 1799, 'stock' => 10],
            ],
        ])->save();

        $product->blueprint()->ensureField('product_variants', [
            'type' => 'product_variants',
            'option_fields' => [
                [
                    'handle' => 'stock',
                    'field' => ['type' => 'integer'],
                ],
            ],
        ])->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'variant' => 'Red',
                'quantity' => 5,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals('Red', $cart->lineItems()->first()->variant()->key());
        $this->assertEquals(5, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_doesnt_add_a_variant_product_to_the_cart_when_stock_is_less_than_quantity()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $product->set('product_variants', [
            'variants' => [['name' => 'Colour', 'values' => ['Red', 'Yellow', 'Blue']]],
            'options' => [
                ['key' => 'Red', 'variant' => 'Red', 'price' => 1000, 'stock' => 3],
                ['key' => 'Yellow', 'variant' => 'Yellow', 'price' => 1500, 'stock' => 3],
                ['key' => 'Blue', 'variant' => 'Blue', 'price' => 1799, 'stock' => 3],
            ],
        ])->save();

        $product->blueprint()->ensureField('product_variants', [
            'type' => 'product_variants',
            'option_fields' => [
                [
                    'handle' => 'stock',
                    'field' => ['type' => 'integer'],
                ],
            ],
        ])->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'variant' => 'Red',
                'quantity' => 5,
            ])
            ->assertSessionHasErrors('variant');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_quantity_is_less_than_zero()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => -1,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_quantity_exceeds_the_maximum()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1001,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_the_resulting_quantity_exceeds_the_maximum()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $cart->lineItems()->create([
            'product' => $product->id(),
            'quantity' => 999,
        ]);

        $cart->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 2,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertEquals(999, $cart->fresh()->lineItems()->first()->quantity());
    }

    #[Test]
    public function the_maximum_quantity_is_configurable()
    {
        config()->set('statamic.cargo.carts.max_line_item_quantity', 5);

        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 6,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_customer_email_contains_path_characters()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'customer' => ['email' => 'users/admin@example.com'],
            ])
            ->assertSessionHasErrors('customer.email');

        $this->assertCount(0, $cart->fresh()->lineItems());
        $this->assertEquals('john.doe@example.com', $cart->fresh()->customer()->email());
    }

    #[Test]
    public function it_only_persists_updatable_fields_to_the_logged_in_user_when_adding_a_line_item()
    {
        config()->set('statamic.cargo.carts.always_checkout_as_guest', false);

        Event::listen(UserBlueprintFound::class, function (UserBlueprintFound $event) {
            $event->blueprint->ensureField('company', ['type' => 'text']);
        });

        $cart = $this->makeCart();
        $cart->customer(null)->save();
        $product = $this->makeProduct();

        $user = User::make()->email('user@example.com')->save();
        $id = $user->id();

        $this->actingAs($user)
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'customer' => [
                    'name' => 'John Doe',
                    'company' => 'Acme Inc.',
                    'favourite_colour' => 'Blue',
                    'super' => true,
                    'roles' => ['admin'],
                    'password' => 'p4ssword',
                    'two_factor_secret' => 'secret',
                    'id' => 'hacked',
                ],
            ])
            ->assertRedirect();

        $user = User::find($id);

        $this->assertCount(1, $cart->fresh()->lineItems());
        $this->assertEquals('John Doe', $user->get('name'));
        $this->assertEquals('Acme Inc.', $user->get('company'));
        $this->assertNull($user->get('favourite_colour'));
        $this->assertFalse($user->isSuper());
        $this->assertEmpty($user->roles()->all());
        $this->assertNull($user->get('password'));
        $this->assertNull($user->get('password_hash'));
        $this->assertNull($user->get('two_factor_secret'));
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_logged_in_user_changes_their_email_to_another_users_email()
    {
        config()->set('statamic.cargo.carts.always_checkout_as_guest', false);

        $cart = $this->makeCart();
        $cart->customer(null)->save();
        $product = $this->makeProduct();

        User::make()->email('other@example.com')->save();
        $user = User::make()->email('user@example.com')->save();

        $this->actingAs($user)
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'customer' => ['email' => 'other@example.com'],
            ])
            ->assertSessionHasErrors('customer.email');

        $this->assertCount(0, $cart->fresh()->lineItems());
        $this->assertEquals('user@example.com', User::find($user->id())->email());
    }

    #[Test]
    public function it_doesnt_add_a_product_to_the_cart_when_the_customer_is_missing_the_prerequisite_product()
    {
        $user = User::make()->save();
        $cart = tap($this->makeCart()->customer($user))->save();

        $product = $this->makeProduct();

        $prerequisiteProduct = $this->makeProduct();
        $product->set('prerequisite_product', $prerequisiteProduct->id())->save();

        Collection::find('products')->entryBlueprint()->ensureField('prerequisite_product', ['type' => 'entries', 'max_items' => 1]);

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('product');

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_adds_a_product_to_the_cart_when_the_customer_has_purchased_the_prerequisite_product()
    {
        $user = User::make()->save();
        $cart = tap($this->makeCart()->customer($user))->save();

        $product = $this->makeProduct();

        $prerequisiteProduct = $this->makeProduct();
        $product->set('prerequisite_product', $prerequisiteProduct->id())->save();

        Collection::find('products')->entryBlueprint()->ensureField('prerequisite_product', ['type' => 'entries', 'max_items' => 1]);

        Order::make()->customer($user)->lineItems([['product' => $prerequisiteProduct->id()]])->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_updates_the_quantity_when_a_product_is_already_in_the_cart()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $cart->lineItems()->create([
            'product' => $product->id(),
            'quantity' => 3,
        ]);

        $cart->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(4, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_updates_the_quantity_when_a_product_is_already_in_the_cart_and_merges_data()
    {
        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $cart->lineItems()->create([
            'product' => $product->id(),
            'quantity' => 3,
            'foo' => 'bar',
            'baz' => 'qux',
        ]);

        $cart->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                'foo' => 'baz',
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(4, $cart->lineItems()->first()->quantity());
        $this->assertEquals('baz', $cart->lineItems()->first()->data()->get('foo'));
        $this->assertEquals('qux', $cart->lineItems()->first()->data()->get('baz'));
    }

    #[Test]
    public function it_updates_the_quantity_when_a_product_variant_is_already_in_the_cart()
    {
        $cart = $this->makeCart();
        $product = $this->makeVariantProduct();

        $cart->lineItems()->create([
            'product' => $product->id(),
            'variant' => 'Red',
            'quantity' => 3,
        ]);

        $cart->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'variant' => 'Red',
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals('Red', $cart->lineItems()->first()->variant()->key());
        $this->assertEquals(4, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_doesnt_update_the_quantity_when_a_product_is_already_in_the_cart_but_the_data_is_different()
    {
        config(['statamic.cargo.carts.unique_metadata' => true]);

        $cart = $this->makeCart();
        $product = $this->makeProduct();

        $cart->lineItems()->create([
            'product' => $product->id(),
            'quantity' => 1,
            'foo' => 'bar',
        ]);

        $cart->save();

        $this
            ->post('/!/cargo/cart/line-items', [
                'product' => $product->id(),
                'quantity' => 1,
                'foo' => 'baz',
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(2, $cart->lineItems());

        $this->assertEquals($product->id(), $cart->lineItems()->first()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
        $this->assertEquals('bar', $cart->lineItems()->first()->data()->get('foo'));

        $this->assertEquals($product->id(), $cart->lineItems()->last()->product()->id());
        $this->assertEquals(1, $cart->lineItems()->last()->quantity());
        $this->assertEquals('baz', $cart->lineItems()->last()->data()->get('foo'));
    }

    #[Test]
    public function it_throws_a_not_found_exception_when_line_item_cant_be_found()
    {
        $this->makeCart();

        $this->patch('/!/cargo/cart/line-items/foo')->assertNotFound();
    }

    #[Test]
    public function it_updates_a_line_item()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => 3,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals(3, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_updates_a_line_item_and_uses_custom_form_request()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:update_line_item']),
                'quantity' => 3,
            ])
            ->assertSessionHasErrors('gift_note');

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_doesnt_update_a_line_item_when_quantity_fails_cargo_rules_with_custom_form_request()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:update_line_item']),
                'quantity' => -5,
                'gift_note' => 'Happy Birthday!',
            ])
            ->assertSessionHasErrors('quantity')
            ->assertSessionDoesntHaveErrors('gift_note');

        $cart = $cart->fresh();

        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_updates_a_line_item_and_ignores_custom_form_request_generated_for_another_form()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                '_request' => encrypt(['class' => CartLineItemsFormRequest::class, 'form' => 'cart:add']),
                'quantity' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $cart = $cart->fresh();

        $this->assertEquals(3, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_redirects_when_updating_a_line_item()
    {
        $this->makeCartWithLineItems();

        $this
            ->from('/cart')
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => 2,
                '_redirect' => '/checkout',
            ])
            ->assertRedirect('/checkout');
    }

    #[Test]
    public function it_doesnt_redirect_to_external_urls_when_updating_a_line_item()
    {
        $this->makeCartWithLineItems();

        $this
            ->from('/cart')
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => 2,
                '_redirect' => 'https://evil.com/path',
            ])
            ->assertRedirect('/cart');
    }

    #[Test]
    public function it_updates_a_line_item_with_a_different_variant()
    {
        $cart = $this->makeCart();
        $product = $this->makeVariantProduct();

        $cart->lineItems()->create([
            'id' => 'line-item-1',
            'product' => $product->id(),
            'variant' => 'Red',
            'quantity' => 1,
        ]);

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'variant' => 'Yellow',
                'quantity' => 1,
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals('Yellow', $cart->lineItems()->first()->variant()->key());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
    }

    #[Test]
    public function a_validation_error_is_thrown_when_updating_a_line_item_with_an_invalid_variant()
    {
        $cart = $this->makeCart();
        $product = $this->makeVariantProduct();

        $cart->lineItems()->create([
            'id' => 'line-item-1',
            'product' => $product->id(),
            'variant' => 'Red',
            'quantity' => 1,
        ]);

        $cart->save();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'variant' => 'invalid-variant',
            ])
            ->assertSessionHasErrors(['variant' => 'The variant is invalid.']);

        $this->assertEquals('Red', $cart->fresh()->lineItems()->first()->variant()->key());
    }

    #[Test]
    public function it_updates_a_line_item_and_merges_data()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => 1,
                'foo' => 'baz',
            ])
            ->assertRedirect();

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());

        $this->assertEquals(1, $cart->lineItems()->first()->quantity());
        $this->assertEquals('baz', $cart->lineItems()->first()->data()->get('foo'));
        $this->assertEquals('qux', $cart->lineItems()->first()->data()->get('baz'));
    }

    #[Test]
    public function it_ignores_reserved_keys_when_updating_a_line_item()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'id' => 'attacker-chosen-id',
                'unit_price' => 1,
                'sub_total' => 1,
                'tax_total' => 1,
                'discount_total' => 1,
                'total' => 1,
                'download_count' => -1000,
                'product_title' => 'Not the real title',
                'variant_name' => 'Not the real variant',
                'tax_breakdown' => [['rate' => 99]],
                'foo' => 'baz',
            ])
            ->assertRedirect();

        $lineItem = $cart->fresh()->lineItems()->first();

        $this->assertEquals('line-item-1', $lineItem->id());
        $this->assertEquals(0, $lineItem->unitPrice());
        $this->assertEquals(0, $lineItem->discountTotal());
        $this->assertEquals(0, $lineItem->total());
        $this->assertEquals(['foo' => 'baz', 'baz' => 'qux'], $lineItem->data()->all());
    }

    #[Test]
    public function it_doesnt_add_customer_information_to_line_item_data_when_updating_a_line_item()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'first_name' => 'Jane',
                'last_name' => 'Doe',
                'email' => 'jane.doe@example.com',
            ])
            ->assertRedirect();

        $data = $cart->fresh()->lineItems()->first()->data();

        $this->assertFalse($data->has('first_name'));
        $this->assertFalse($data->has('last_name'));
        $this->assertFalse($data->has('email'));
    }

    #[Test]
    public function it_doesnt_update_a_line_item_when_quantity_is_less_than_zero()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => -1,
            ])
            ->assertSessionHasErrors('quantity');

        $cart = $cart->fresh();

        $this->assertCount(1, $cart->lineItems());
        $this->assertEquals(1, $cart->lineItems()->first()->quantity()); // It should still be 1.
    }

    #[Test]
    public function it_doesnt_update_a_line_item_when_quantity_exceeds_the_maximum()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->patch('/!/cargo/cart/line-items/line-item-1', [
                'quantity' => 1001,
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertEquals(1, $cart->fresh()->lineItems()->first()->quantity());
    }

    #[Test]
    public function it_removes_a_line_item()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->delete('/!/cargo/cart/line-items/line-item-1')
            ->assertRedirect();

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_removes_a_line_item_and_expects_json_response()
    {
        $cart = $this->makeCartWithLineItems();

        $this
            ->deleteJson('/!/cargo/cart/line-items/line-item-1')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'customer', 'line_items']])
            ->assertJsonPath('data.id', $cart->id());

        $this->assertCount(0, $cart->fresh()->lineItems());
    }

    #[Test]
    public function it_redirects_when_removing_a_line_item()
    {
        $this->makeCartWithLineItems();

        $this
            ->from('/cart')
            ->delete('/!/cargo/cart/line-items/line-item-1', ['_redirect' => '/products'])
            ->assertRedirect('/products');
    }

    #[Test]
    public function it_doesnt_redirect_to_external_urls_when_removing_a_line_item()
    {
        $this->makeCartWithLineItems();

        $this
            ->from('/cart')
            ->delete('/!/cargo/cart/line-items/line-item-1', ['_redirect' => 'https://evil.com/path'])
            ->assertRedirect('/cart');
    }

    protected function makeCart()
    {
        $cart = Cart::make()->customer(['name' => 'John Doe', 'email' => 'john.doe@example.com']);
        $cart->save();

        Cart::setCurrent($cart);

        return $cart;
    }

    protected function makeCartWithLineItems()
    {
        $cart = $this->makeCart()->lineItems([
            [
                'id' => 'line-item-1',
                'product' => $this->makeProduct()->id(),
                'quantity' => 1,
                'foo' => 'bar',
                'baz' => 'qux',
            ],
        ]);

        $cart->save();

        return $cart;
    }

    protected function makeProduct()
    {
        Collection::make('products')->save();

        return tap(Entry::make()->collection('products'))->save();
    }

    protected function makeProductLinkingToNestedPages()
    {
        $pages = tap(Collection::make('pages'))->save();
        $products = tap(Collection::make('products'))->save();

        $pageBuilder = [
            'type' => 'replicator',
            'sets' => [
                'main' => [
                    'sets' => [
                        'button' => [
                            'fields' => [
                                ['handle' => 'page', 'field' => ['type' => 'entries', 'collections' => ['pages']]],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $pages->entryBlueprint()->ensureField('page_builder', $pageBuilder)->save();
        $products->entryBlueprint()->ensureField('page_builder', $pageBuilder)->save();

        Entry::make()->collection('pages')->id('page-b')->slug('page-b')->set('title', 'Page B')->save();

        Entry::make()->collection('pages')->id('page-a')->slug('page-a')->set('title', 'Page A')
            ->set('page_builder', [['type' => 'button', 'page' => ['page-b']]])
            ->save();

        return tap(
            Entry::make()->collection('products')
                ->set('page_builder', [['type' => 'button', 'page' => ['page-a']]])
        )->save();
    }

    protected function makeVariantProduct()
    {
        Collection::make('products')->save();

        $product = Entry::make()
            ->collection('products')
            ->set('product_variants', [
                'variants' => [['name' => 'Colour', 'values' => ['Red', 'Yellow', 'Blue']]],
                'options' => [
                    ['key' => 'Red', 'variant' => 'Red', 'price' => 1000],
                    ['key' => 'Yellow', 'variant' => 'Yellow', 'price' => 1500],
                    ['key' => 'Blue', 'variant' => 'Blue', 'price' => 1799],
                ],
            ]);

        $product->save();

        return $product;
    }
}

class CartLineItemsFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'gift_note' => 'required',
            'quantity' => 'max:5',
        ];
    }

    public function messages(): array
    {
        return [
            'gift_note.required' => 'Remember to leave a gift note.',
        ];
    }
}
