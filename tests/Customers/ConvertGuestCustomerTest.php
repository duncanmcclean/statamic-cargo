<?php

namespace Tests\Customers;

use DuncanMcClean\Cargo\Facades\Order;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Events\UserBlueprintFound;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class ConvertGuestCustomerTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    #[Test]
    public function it_can_convert_a_guest_customer_to_a_user(): void
    {
        $orderA = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();
        $orderB = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();
        $orderC = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();

        $this->assertNull(User::find('cj.cregg@example.com'));

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $orderA->id(),
            ])
            ->assertOk();

        $this->assertNotNull($user = User::findByEmail('cj.cregg@example.com'));

        $this->assertEquals($user, $orderA->fresh()->customer());
        $this->assertEquals($user, $orderB->fresh()->customer());
        $this->assertEquals($user, $orderC->fresh()->customer());
    }

    #[Test]
    public function it_only_copies_updatable_fields_when_converting_a_guest_customer_to_a_user(): void
    {
        Event::listen(UserBlueprintFound::class, function (UserBlueprintFound $event) {
            $event->blueprint->ensureField('company', ['type' => 'text']);
        });

        $order = tap(Order::make()->customer([
            'name' => 'CJ Cregg',
            'email' => 'cj.cregg@example.com',
            'company' => 'The White House',
            'favourite_colour' => 'Blue',
            'super' => true,
            'roles' => ['admin'],
            'password' => 'p4ssword',
        ]))->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertOk();

        $user = User::findByEmail('cj.cregg@example.com');

        $this->assertEquals('CJ Cregg', $user->get('name'));
        $this->assertEquals('The White House', $user->get('company'));
        $this->assertNull($user->get('favourite_colour'));
        $this->assertFalse($user->isSuper());
        $this->assertEmpty($user->roles()->all());
        $this->assertNull($user->get('password'));
        $this->assertNull($user->get('password_hash'));
    }

    #[Test]
    public function it_can_convert_a_guest_customer_to_a_user_when_user_already_exists(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();

        $user = User::make()->email('cj.cregg@example.com')->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertOk();

        $this->assertEquals($user->id(), $order->fresh()->customer()->id());
    }

    #[Test]
    public function it_converts_the_orders_guest_customer_rather_than_the_posted_email(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();
        $otherOrder = tap(Order::make()->customer(['name' => 'Toby Ziegler', 'email' => 'toby.ziegler@example.com']))->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'email' => 'toby.ziegler@example.com',
                'order_id' => $order->id(),
            ])
            ->assertOk();

        $this->assertNull(User::findByEmail('toby.ziegler@example.com'));
        $this->assertEquals('guest::toby.ziegler@example.com', $otherOrder->fresh()->customer()->id());
        $this->assertEquals(User::findByEmail('cj.cregg@example.com'), $order->fresh()->customer());
    }

    #[Test]
    public function it_cant_convert_a_customer_on_an_order_that_doesnt_exist(): void
    {
        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->postJson(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => 'does-not-exist',
            ])
            ->assertNotFound();
    }

    #[Test]
    public function it_cant_convert_a_customer_who_isnt_a_guest(): void
    {
        $user = User::make()->email('cj.cregg@example.com')->save();
        $order = tap(Order::make()->customer($user->id()))->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->postJson(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertUnprocessable();

        $this->assertEquals($user->id(), $order->fresh()->customer()->id());
    }

    #[Test]
    public function it_cant_convert_a_guest_customer_to_a_user_when_email_contains_path_characters(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'users/admin@example.com']))->save();

        $this
            ->actingAs(User::make()->makeSuper()->save())
            ->postJson(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertJsonValidationErrors('email');

        $this->assertNull(User::findByEmail('users/admin@example.com'));
        $this->assertEquals('guest::users/admin@example.com', $order->fresh()->customer()->id());
    }

    #[Test]
    public function it_cant_convert_a_guest_customer_without_permission_to_edit_orders(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();

        $role = Role::make('test')->permissions(['access cp', 'view orders', 'view users', 'create users'])->save();

        $this
            ->actingAs(User::make()->assignRole($role)->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertRedirect('/cp');

        $this->assertNull(User::findByEmail('cj.cregg@example.com'));
        $this->assertEquals('guest::cj.cregg@example.com', $order->fresh()->customer()->id());
    }

    #[Test]
    public function it_cant_create_a_user_without_permission_to_create_users(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();

        $role = Role::make('test')->permissions(['access cp', 'view orders', 'edit orders', 'view users'])->save();

        $this
            ->actingAs(User::make()->assignRole($role)->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertRedirect('/cp');

        $this->assertNull(User::findByEmail('cj.cregg@example.com'));
        $this->assertEquals('guest::cj.cregg@example.com', $order->fresh()->customer()->id());
    }

    #[Test]
    public function it_can_assign_an_existing_user_without_permission_to_create_users(): void
    {
        $order = tap(Order::make()->customer(['name' => 'CJ Cregg', 'email' => 'cj.cregg@example.com']))->save();

        $user = User::make()->email('cj.cregg@example.com')->save();

        $role = Role::make('test')->permissions(['access cp', 'view orders', 'edit orders', 'view users'])->save();

        $this
            ->actingAs(User::make()->assignRole($role)->save())
            ->post(cp_route('cargo.fieldtypes.convert-guest-customer'), [
                'order_id' => $order->id(),
            ])
            ->assertOk();

        $this->assertEquals($user->id(), $order->fresh()->customer()->id());
    }
}
