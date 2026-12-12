<?php

namespace DuncanMcClean\Cargo\Http\Controllers\CP\Fieldtypes;

use DuncanMcClean\Cargo\Customers\CustomerFields;
use DuncanMcClean\Cargo\Customers\GuestCustomer;
use DuncanMcClean\Cargo\Facades\Order;
use DuncanMcClean\Cargo\Fieldtypes\Customers;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;
use Statamic\Rules\EmailWithoutPathCharacters;

class ConvertGuestCustomerController extends CpController
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'order_id' => ['required', 'string'],
        ]);

        $order = Order::find($request->order_id);

        abort_unless($order, 404);

        $this->authorize('update', $order);

        $customer = $order->customer();

        abort_unless($customer instanceof GuestCustomer, 422, __('Only guest customers can be converted to users.'));

        $user = User::query()->where('email', $customer->email())->first();

        if (! $user) {
            $this->authorize('create', \Statamic\Contracts\Auth\User::class);

            Validator::make(
                ['email' => $customer->email()],
                ['email' => ['required', 'email', new EmailWithoutPathCharacters]],
            )->validate();

            $data = Arr::only($customer->toArray(), CustomerFields::updatable());

            $user = User::make()
                ->email($customer->email())
                ->data(Arr::except($data, ['email']));

            $user->save();
        }

        Order::query()
            ->where('customer', $customer->id())
            ->get()
            ->each(fn ($order) => $order->customer($user->id())->save());

        return (new Customers)->preProcess($user);
    }
}
