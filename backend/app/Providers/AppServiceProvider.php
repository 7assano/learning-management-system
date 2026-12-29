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
            $account = 'account:'.$email.'|'.$request->ip();

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),

                // Counts wrong credentials only, and starts again after a successful login.
                Limit::perMinute(5)->by($account)->after(function (Response $response) use ($account): bool {
                    if ($response->isSuccessful()) {
                        // Laravel has no public way to get this key. It copies how ThrottleRequests
                        // names it, so check LoginTest after upgrading Laravel.
                        RateLimiter::clear(md5('login'.$account));
                    }

                    return $response->getStatusCode() === 401;
                }),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(10)->by($request->ip()));
    }
}
