<?php

namespace App\Providers;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });

        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
            URL::forceScheme('https');
        } elseif (app()->environment('production') || (isset($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'ngrok'))) {
            URL::forceScheme('https');
        }

        try {
            if (Schema::hasTable('settings')) {
                $settings = Cache::remember('app_integration_settings', 3600, function () {
                    return Setting::whereIn('key', [
                        'pusher_app_id',
                        'pusher_key',
                        'pusher_secret',
                        'pusher_cluster',
                        'beams_instance_id',
                        'beams_secret_key',
                    ])->pluck('value', 'key')->toArray();
                });

                if (! empty($settings['pusher_app_id']) && ! empty($settings['pusher_key']) && ! empty($settings['pusher_secret']) && ! app()->runningUnitTests()) {
                    Config::set('broadcasting.default', 'pusher');
                }

                if (! empty($settings['pusher_app_id'])) {
                    Config::set('broadcasting.connections.pusher.app_id', $settings['pusher_app_id']);
                }
                if (! empty($settings['pusher_key'])) {
                    Config::set('broadcasting.connections.pusher.key', $settings['pusher_key']);
                }
                if (! empty($settings['pusher_secret'])) {
                    Config::set('broadcasting.connections.pusher.secret', $settings['pusher_secret']);
                }
                if (! empty($settings['pusher_cluster'])) {
                    Config::set('broadcasting.connections.pusher.options.cluster', $settings['pusher_cluster']);
                    Config::set('broadcasting.connections.pusher.options.host', 'api-'.$settings['pusher_cluster'].'.pusher.com');
                }

                if (! empty($settings['beams_instance_id'])) {
                    Config::set('beams.instance_id', $settings['beams_instance_id']);
                }
                if (! empty($settings['beams_secret_key'])) {
                    Config::set('beams.secret_key', $settings['beams_secret_key']);
                }
            }
        } catch (\Throwable) {
            // Ignore when DB is not ready yet
        }

        $this->configureDefaults();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
