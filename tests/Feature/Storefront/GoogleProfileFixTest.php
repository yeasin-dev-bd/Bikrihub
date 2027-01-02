<?php

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Database\Seeders\LocationSeeder;

beforeEach(fn () => $this->seed(LocationSeeder::class));

it('forces an incomplete signed-in shopper to complete-profile from anywhere', function () {
    $customer = Customer::query()->create(['name' => 'Yeasin', 'email' => 'y@example.com']);
    $customer->forceFill(['google_id' => 'g-force'])->save();

    $this->actingAs($customer, 'customer')->get('/')->assertRedirect(route('account.complete-profile'));
    $this->actingAs($customer, 'customer')->get('/account/complete-profile')->assertOk();
});

it('lets a complete signed-in shopper browse and shows name in header', function () {
    $dhaka = District::query()->where('name', 'Dhaka')->firstOrFail();
    $mirpur = Thana::query()->where('district_id', $dhaka->id)->where('name', 'Mirpur')->firstOrFail();
    $customer = Customer::query()->create(['name' => 'Yeasin Arafat', 'phone' => '01712345678']);
    $customer->addresses()->create(['name' => 'Yeasin', 'phone' => '01712345678', 'address' => 'House 1, Mirpur', 'district_id' => $dhaka->id, 'thana_id' => $mirpur->id, 'is_default' => true]);

    $this->actingAs($customer, 'customer')->get('/')->assertOk()->assertSee('Yeasin');
});

it('registration is on by default and register page shows Google button when enabled', function () {
    expect(app(CustomerAccounts::class)->canCreatePasswordAccounts())->toBeTrue();
    settings()->setMany('accounts', ['google' => true, 'google_client_id' => '123-abc.apps.googleusercontent.com']);
    settings()->set('accounts.google_client_secret', 'GOCSPX-test', secret: true);
    $this->get('/account/register')->assertOk()->assertSee('Google');
});

it('wishlist empty state invites shopping', function () {
    $this->get('/wishlist/items?ids=')->assertOk()->assertSee('Your wishlist is empty.')->assertSee('Start shopping');
});
