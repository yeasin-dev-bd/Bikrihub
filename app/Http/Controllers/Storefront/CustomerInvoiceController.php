<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/** Printable invoice for one of the signed-in shopper's own orders. */
class CustomerInvoiceController extends Controller
{
    public function __invoke(string $order, CustomerAccounts $accounts): View
    {
        $customer = $accounts->current();
        abort_unless($customer, 404);
        $found = $customer->orders()->with('items')->where('order_number', $order)->first();
        abort_unless($found, 404);

        return view('storefront.account-invoice', ['order' => $found, 'customer' => $customer]);
    }
}
