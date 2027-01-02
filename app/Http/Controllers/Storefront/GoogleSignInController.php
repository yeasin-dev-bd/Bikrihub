<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Customers\AvatarService;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\NewUserAlert;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/** "Continue with Google" for shoppers, using the shop's own Google keys (Settings → Customer sign-in). */
class GoogleSignInController extends Controller
{
    public function redirect(CustomerAccounts $accounts): SymfonyRedirect
    {
        abort_unless($accounts->googleEnabled(), 404);
        $accounts->configureGoogle();

        return Socialite::driver('google')->redirect(); // default scopes: openid, profile, email
    }

    public function callback(CustomerAccounts $accounts, AvatarService $avatars): RedirectResponse
    {
        abort_unless($accounts->googleEnabled(), 404);
        $accounts->configureGoogle();

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::info('Google sign-in failed', ['error' => $e->getMessage()]);

            return redirect()->route('account')->with('account_error', __('Google sign-in did not finish. Please try again.'));
        }

        $id = (string) $google->getId();
        abort_if($id === '', 400);
        $customer = Customer::query()->where('google_id', $id)->first();
        if (! $customer) {
            // A new shopper. Not matched to earlier orders by email (emails typed at checkout are not
            // confirmed); mobile + delivery address are collected on the complete-profile form.
            $customer = new Customer;
            $customer->google_id = $id;
            $customer->name = mb_substr((string) $google->getName(), 0, 120) ?: null;
            $customer->email = mb_strtolower((string) $google->getEmail()) ?: null;
            $customer->save();
            NewUserAlert::created($customer, 'Google');
        }
        // Profile picture from the Google account, once (never replaces a chosen one).
        try {
            $avatars->storeFromUrl($customer, $google->getAvatar());
        } catch (Throwable $e) {
            Log::info('Google avatar import failed', ['error' => $e->getMessage()]);
        }
        $accounts->signIn($customer);

        // First sign-in (or anything still missing): collect mobile + delivery address first.
        if (! $customer->fresh()?->profileComplete()) {
            return redirect()->route('account.complete-profile');
        }

        return redirect()->intended(route('account'));
    }
}
