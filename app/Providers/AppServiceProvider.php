<?php

namespace App\Providers;

use App\Services\Payments\StripeGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(StripeGateway::class, function (): StripeGateway {
            $secret = (string) config('services.stripe.secret');

            if (! str_starts_with($secret, 'sk_test_')) {
                throw new RuntimeException('Set STRIPE_SECRET in .env to the Stripe sandbox key (sk_test_…).');
            }

            return new StripeGateway(new StripeClient($secret));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DB::prohibitDestructiveCommands($this->app->environment('production'));
    }
}
