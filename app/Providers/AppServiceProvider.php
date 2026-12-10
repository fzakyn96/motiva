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
        $appUrl = rtrim((string) config('app.url'), '/');
        $basePath = rtrim((string) parse_url($appUrl, PHP_URL_PATH), '/');
        if ($basePath !== '') {
            \Illuminate\Support\Facades\URL::forceRootUrl($appUrl);
            if (! config('livewire.asset_url')) {
                config(['livewire.asset_url' => "{$basePath}/livewire/livewire.js"]);
            }

            \Livewire\Livewire::setUpdateRoute(function ($handle) use ($basePath) {
                \Illuminate\Support\Facades\Route::post('/livewire/update', $handle)
                    ->middleware('web')
                    ->name('iis.livewire.update');

                return \Illuminate\Support\Facades\Route::post("{$basePath}/livewire/update", $handle)
                    ->middleware('web')
                    ->name('custom.livewire.update');
            });
        }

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
