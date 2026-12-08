<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\ProductReturn;
use App\Models\StockMovement;
use App\Observers\OrderObserver;
use App\Observers\ReviewObserver;
use App\Observers\ProductReturnObserver;
use App\Observers\StockMovementObserver;

use Illuminate\Support\Facades\Gate;
use App\Models\User;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register observers untuk auto-generate notifications
        Order::observe(OrderObserver::class);
        OrderReview::observe(ReviewObserver::class);
        ProductReturn::observe(ProductReturnObserver::class);
        StockMovement::observe(StockMovementObserver::class);

        // Register Admin RBAC Gates
        RateLimiter::for('motifnesia-auth', function (Request $request) {
            $identity = $request->input('username', '');
            $identity = is_string($identity) ? strtolower(trim($identity)) : '';

            return [
                Limit::perMinute(120)->by($request->ip()),
                Limit::perMinute(8)->by($request->route()->getName().':'.hash('sha256', $identity)),
            ];
        });

        Gate::define('is-owner', function (User $user) {
            return $user->role === 'admin' && ($user->admin_role === 'owner' || is_null($user->admin_role));
        });

        Gate::define('is-finance', function (User $user) {
            return Gate::forUser($user)->allows('is-owner') || ($user->role === 'admin' && $user->admin_role === 'finance');
        });

        Gate::define('is-kasir', function (User $user) {
            return Gate::forUser($user)->allows('is-owner') || ($user->role === 'admin' && $user->admin_role === 'kasir');
        });

        Gate::define('is-gudang', function (User $user) {
            return Gate::forUser($user)->allows('is-owner') || ($user->role === 'admin' && $user->admin_role === 'gudang');
        });

        Gate::define('manage-order-fulfillment', fn (User $user) => $user->role === 'admin' && $user->admin_role === 'gudang');

        Gate::define('manage-customer-account', fn (User $user, User $customer) =>
            $customer->role === 'customer' && Gate::forUser($user)->allows('is-kasir'));

        Gate::define('manage-existing-supplier-account', fn (User $user, User $account) =>
            Gate::forUser($user)->allows('is-gudang') && (
                $account->role === 'supplier' ||
                ($account->role === 'customer' && Gate::forUser($user)->allows('is-owner'))
            ));

        Gate::define('is-supplier', function (User $user) {
            return $user->role === 'supplier';
        });
    }
}
