<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;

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
        \App\Models\ApprovalRequest::observe(\App\Observers\ApprovalRequestObserver::class);
        \App\Models\Memo::observe(\App\Observers\MemoObserver::class);
        \App\Models\Sppd::observe(\App\Observers\SppdObserver::class);
        \App\Models\Reimbursement::observe(\App\Observers\ReimbursementObserver::class);

        Gate::before(function ($user, $ability) {
            return $user->hasRole('Superadmin') ? true : null;
        });

        \Illuminate\Support\Facades\Auth::provider('eloquent', function ($app, array $config) {
            return new class($app['hash'], $config['model']) extends \Illuminate\Auth\EloquentUserProvider
            {
                public function retrieveById($identifier)
                {
                    if (! \Illuminate\Support\Str::isUuid((string) $identifier)) {
                        return null;
                    }

                    return parent::retrieveById($identifier);
                }

                public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
                {
                    if (! \Illuminate\Support\Str::isUuid((string) $identifier)) {
                        return null;
                    }

                    return parent::retrieveByToken($identifier, $token);
                }
            };
        });
    }
}
