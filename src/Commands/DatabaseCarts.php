<?php

namespace DuncanMcClean\Cargo\Commands;

use DuncanMcClean\Cargo\Contracts\Cart\Cart as CartContract;
use DuncanMcClean\Cargo\Customers\GuestCustomer;
use DuncanMcClean\Cargo\Facades\Cart;
use DuncanMcClean\Cargo\Orders\LineItem;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Statamic\Console\RunsInPlease;
use Statamic\Statamic;
use Stillat\Proteus\Support\Facades\ConfigWriter;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\progress;

class DatabaseCarts extends Command
{
    use Concerns\PublishesMigrations, RunsInPlease;

    protected $signature = 'statamic:cargo:database-carts
        { --import : Whether existing data should be imported }';

    protected $description = 'Migrates carts to the database.';

    public function handle(): void
    {
        app()->bind('cargo.carts.eloquent.model', function () {
            return \DuncanMcClean\Cargo\Cart\Eloquent\CartModel::class;
        });

        app()->bind('cargo.carts.eloquent.line_items_model', function () {
            return \DuncanMcClean\Cargo\Cart\Eloquent\LineItemModel::class;
        });

        Statamic::repository(
            \DuncanMcClean\Cargo\Contracts\Cart\CartRepository::class,
            \DuncanMcClean\Cargo\Stache\Repositories\CartRepository::class
        );

        $this
            ->publishMigrations()
            ->runMigrations()
            ->importCarts()
            ->updateConfig();
    }

    private function publishMigrations(): self
    {
        $this->publishMigration(
            stubPath: __DIR__.'/stubs/create_carts_table.php.stub',
            name: 'create_cargo_carts_table.php',
            replacements: [
                'CARTS_TABLE' => config('statamic.cargo.carts.table', 'cargo_carts'),
            ]
        );

        $this->publishMigration(
            stubPath: __DIR__.'/stubs/create_cart_line_items_table.php.stub',
            name: 'create_cargo_cart_line_items_table.php',
            replacements: [
                'CART_LINE_ITEMS_TABLE' => config('statamic.cargo.carts.line_items_table', 'cargo_cart_line_items'),
            ]
        );

        return $this;
    }

    private function runMigrations(): self
    {
        Artisan::call('migrate', ['--force' => true], $this->output);

        $this->newLine();

        return $this;
    }

    private function importCarts(): self
    {
        if (
            ! $this->input->isInteractive()
            || (! $this->option('import') && ! confirm('Would you like to import existing carts?'))
        ) {
            return $this;
        }

        $query = Cart::query();

        if ($query->count() === 0) {
            $this->components->warn('Nothing to import.');

            return $this;
        }

        $progress = progress(label: 'Importing carts', steps: $query->count());

        $progress->start();

        $query->chunk(50, function (Collection $carts) use ($progress) {
            $carts->each(function (CartContract $cart) use ($progress) {
                $model = app('cargo.carts.eloquent.model')::updateOrCreate(
                    ['id' => $cart->id()],
                    [
                        'site' => $cart->site(),
                        'customer' => $cart->customer() instanceof GuestCustomer
                            ? json_encode($cart->customer()->toArray())
                            : $cart->customer()?->getKey(),
                        'grand_total' => $cart->grandTotal(),
                        'sub_total' => $cart->subTotal(),
                        'discount_total' => $cart->discountTotal(),
                        'tax_total' => $cart->taxTotal(),
                        'shipping_total' => $cart->shippingTotal(),
                        'data' => $cart->data()->except('updated_at')->all(),
                        'updated_at' => $cart->get('updated_at'),
                    ]
                );

                $cart->lineItems()->each(function (LineItem $lineItem) use ($model) {
                    $model->lineItems()->create([
                        'id' => $lineItem->id,
                        'product' => $lineItem->product,
                        'variant' => $lineItem->variant,
                        'quantity' => $lineItem->quantity,
                        'unit_price' => $lineItem->unitPrice ?? 0,
                        'sub_total' => $lineItem->subTotal ?? 0,
                        'tax_total' => $lineItem->taxTotal ?? 0,
                        'total' => $lineItem->total,
                        'data' => $lineItem->data()->merge(['discount_total' => $lineItem->discountTotal])->filter()->all(),
                    ]);
                });

                $progress->advance();
            });
        });

        $progress->finish();

        $this->components->info('Orders imported successfully.');

        return $this;
    }

    private function updateConfig(): self
    {
        if (config('statamic.cargo.carts.driver') === 'eloquent') {
            $this->components->info('Carts repository is already set to `eloquent`.');

            return $this;
        }

        ConfigWriter::write('statamic.cargo.carts.driver', 'eloquent');

        $this->components->info('Cargo carts driver set to `eloquent`.');

        return $this;
    }
}
