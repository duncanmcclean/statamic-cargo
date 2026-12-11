<?php

namespace Tests\Tags;

use DuncanMcClean\Cargo\Facades\Cart;
use Illuminate\Foundation\Http\FormRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Parse;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class CartTagTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();

        Cart::forgetCurrentCart();
    }

    #[Test]
    public function can_get_cart()
    {
        $cart = tap(Cart::make()->grandTotal(1523)->set('foo', 'bar'))->saveWithoutRecalculating();

        Cart::setCurrent($cart);

        $this->assertEquals(
            '£15.23-bar',
            (string) $this->tag('{{ cart }}{{ grand_total }}-{{ foo }}{{ /cart }}')
        );
    }

    #[Test]
    public function can_get_data_using_wildcard()
    {
        $cart = tap(Cart::make()->grandTotal(1523)->set('foo', 'bar'))->saveWithoutRecalculating();

        Cart::setCurrent($cart);

        $this->assertEquals('£15.23', (string) $this->tag('{{ cart:grand_total }}'));
        $this->assertEquals('bar', (string) $this->tag('{{ cart:foo }}'));
    }

    #[Test]
    public function can_get_nested_data_using_wildcard()
    {
        $user = tap(User::make()->email('joe.bloggs@example.com'))->save();

        $cart = tap(Cart::make()->customer($user->id())->set('foo', ['bar' => 'baz']))->saveWithoutRecalculating();

        Cart::setCurrent($cart);

        $this->assertEquals('joe.bloggs@example.com', (string) $this->tag('{{ cart:customer:email }}'));
        $this->assertEquals('baz', (string) $this->tag('{{ cart:foo:bar }}'));
    }

    #[Test]
    public function doesnt_create_an_empty_cart_when_calling_wildcard()
    {
        $this->assertEquals('£0.00', (string) $this->tag('{{ cart:grand_total }}'));
        $this->assertEmpty((string) $this->tag('{{ cart:foo }}'));
    }

    #[Test]
    public function can_check_if_cart_exists()
    {
        $this->assertEquals('no', $this->tag('{{ if {cart:exists} }}yes{{ else }}no{{ /if }}'));

        Cart::setCurrent(Cart::make());

        $this->assertEquals('yes', $this->tag('{{ if {cart:exists} }}yes{{ else }}no{{ /if }}'));
    }

    #[Test]
    public function can_check_if_product_is_already_in_cart()
    {
        $this->makeProduct('123');

        $this->assertEquals('no', $this->tag('{{ if {cart:added product="123"} }}yes{{ else }}no{{ /if }}'));

        $cart = Cart::make();
        $cart->lineItems()->create(['product' => '123', 'quantity' => 1]);

        Cart::setCurrent($cart);

        $this->assertEquals('yes', $this->tag('{{ if {cart:added product="123"} }}yes{{ else }}no{{ /if }}'));
    }

    #[Test]
    public function can_check_if_variant_is_already_in_cart()
    {
        $this->makeVariantProduct('123');

        $this->assertEquals('no', $this->tag('{{ if {cart:added product="123" variant="Red"} }}yes{{ else }}no{{ /if }}'));

        $cart = Cart::make();
        $cart->lineItems()->create(['product' => '123', 'variant' => 'Red', 'quantity' => 1]);

        Cart::setCurrent($cart);

        $this->assertEquals('yes', $this->tag('{{ if {cart:added product="123" variant="Red"} }}yes{{ else }}no{{ /if }}'));
    }

    #[Test]
    public function it_outputs_add_form()
    {
        $output = $this->tag('{{ cart:add class="add-to-cart" }}<button>Add to Cart</button>{{ /cart:add }}', [
            'id' => '123',
        ]);

        $this->assertStringContainsString('<form method="POST" action="http://localhost/!/cargo/cart/line-items" class="add-to-cart">', $output);
        $this->assertStringContainsString('<input type="hidden" name="product" value="123">', $output);
        $this->assertStringContainsString('<button>Add to Cart</button>', $output);
    }

    #[Test]
    public function it_outputs_update_line_item_form()
    {
        $this->makeCartWithLineItems('123');

        $output = $this->tag('{{ cart:update_line_item product="123" }}<button>Update</button>{{ /cart:update_line_item }}');

        $this->assertStringContainsString('<form method="POST" action="http://localhost/!/cargo/cart/line-items/line-item-1">', $output);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="PATCH">', $output);
        $this->assertStringContainsString('<button>Update</button>', $output);
    }

    #[Test]
    public function it_outputs_remove_form()
    {
        $this->makeCartWithLineItems('123');

        $output = $this->tag('{{ cart:remove product="123" }}<button>Remove</button>{{ /cart:remove }}');

        $this->assertStringContainsString('<form method="POST" action="http://localhost/!/cargo/cart/line-items/line-item-1">', $output);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="DELETE">', $output);
        $this->assertStringContainsString('<button>Remove</button>', $output);
    }

    #[Test]
    #[DataProvider('lineItemFormTagsProvider')]
    public function it_outputs_nothing_when_the_cart_does_not_contain_the_product(string $tag)
    {
        $this->makeCartWithLineItems('123');
        $this->makeProduct('456');

        $output = $this->tag('{{ '.$tag.' product="456" }}<button>Submit</button>{{ /'.$tag.' }}');

        $this->assertEquals('', (string) $output);
    }

    #[Test]
    #[DataProvider('lineItemFormTagsProvider')]
    public function it_outputs_nothing_when_there_is_no_cart(string $tag)
    {
        $output = $this->tag('{{ '.$tag.' product="123" }}<button>Submit</button>{{ /'.$tag.' }}');

        $this->assertEquals('', (string) $output);
        $this->assertFalse(Cart::hasCurrentCart());
    }

    public static function lineItemFormTagsProvider(): array
    {
        return [
            'update line item' => ['cart:update_line_item'],
            'remove' => ['cart:remove'],
        ];
    }

    #[Test]
    public function it_outputs_update_form()
    {
        $output = $this->tag('{{ cart:update class="cart-form" }}<button>Update</button>{{ /cart:update }}');

        $this->assertStringContainsString('<form method="POST" action="http://localhost/!/cargo/cart" class="cart-form">', $output);
        $this->assertStringContainsString('<button>Update</button>', $output);
    }

    #[Test]
    public function it_outputs_delete_form()
    {
        $output = $this->tag('{{ cart:delete class="get-rid-of-everything" }}<button>Delete the cart!</button>{{ /cart:delete }}');

        $this->assertStringContainsString('<form method="POST" action="http://localhost/!/cargo/cart" class="get-rid-of-everything">', $output);
        $this->assertStringContainsString('<input type="hidden" name="_method" value="DELETE">', $output);
        $this->assertStringContainsString('<button>Delete the cart!</button>', $output);
    }

    #[Test]
    #[DataProvider('formRequestProvider')]
    public function it_outputs_custom_form_request_bound_to_the_form($template, $form)
    {
        $this->makeCartWithLineItems('123');

        if (! class_exists('App\\Http\\Requests\\CustomCartRequest')) {
            class_alias(CartTagFormRequest::class, 'App\\Http\\Requests\\CustomCartRequest');
        }

        $output = $this->tag($template, ['id' => '123']);

        preg_match('/<input type="hidden" name="_request" value="([^"]+)" \/>/', $output, $matches);

        $this->assertEquals([
            'class' => 'App\\Http\\Requests\\CustomCartRequest',
            'form' => $form,
        ], decrypt($matches[1]));
    }

    public static function formRequestProvider(): array
    {
        return [
            'add' => ['{{ cart:add request="CustomCartRequest" }}{{ /cart:add }}', 'cart:add'],
            'update line item' => ['{{ cart:update_line_item product="123" request="CustomCartRequest" }}{{ /cart:update_line_item }}', 'cart:update_line_item'],
            'update' => ['{{ cart:update request="CustomCartRequest" }}{{ /cart:update }}', 'cart:update'],
        ];
    }

    private function tag($tag, $variables = [])
    {
        return (string) Parse::template($tag, $variables, [], true);
    }

    protected function makeCartWithLineItems($product = null)
    {
        $cart = Cart::make()
            ->customer(['name' => 'John Doe', 'email' => 'john.doe@example.com'])
            ->lineItems([
                [
                    'id' => 'line-item-1',
                    'product' => $this->makeProduct($product)->id(),
                    'quantity' => 1,
                    'foo' => 'bar',
                    'baz' => 'qux',
                ],
            ]);

        $cart->save();

        Cart::setCurrent($cart);

        return $cart;
    }

    protected function makeProduct($id = null)
    {
        Collection::make('products')->save();

        return tap(Entry::make()->collection('products')->id($id))->save();
    }

    protected function makeVariantProduct($id = null)
    {
        Collection::make('products')->save();

        $product = Entry::make()
            ->collection('products')
            ->id($id)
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

class CartTagFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [];
    }
}
