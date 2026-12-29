<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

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
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower($email) : '';

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),

                // Counts wrong credentials only.
                Limit::perMinute(5)
                    ->by('account:'.$email.'|'.$request->ip())
                    ->after(fn (Response $response): bool => $response->getStatusCode() === 401),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(10)->by($request->ip()));
    }
}
