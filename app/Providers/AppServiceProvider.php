<?php

namespace App\Providers;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();

        try {
            if (Schema::hasTable('settings')) {
                $dbSettings = Cache::rememberForever('custom_settings', function () {
                    return Setting::pluck('payload', 'key')->toArray();
                });

                $customConfig = config('custom', []);

                foreach ($dbSettings as $key => $value) {
                    if (isset($customConfig[$key]) && is_array($customConfig[$key]) && is_array($value)) {
                        $customConfig[$key] = $this->mergeConfigRecursively($customConfig[$key], $value);
                    } else {
                        $customConfig[$key] = $value;
                    }
                }
                config(['custom' => $customConfig]);
            }
        } catch (\Exception $e) {
            // Ignore if DB is not ready during migrations
        }
    }

    /**
     * Merge associative config arrays recursively while replacing sequential lists wholesale.
     *
     * @param  array<mixed>  $base
     * @param  array<mixed>  $override
     * @return array<mixed>
     */
    protected function mergeConfigRecursively(array $base, array $override): array
    {
        if (array_is_list($override)) {
            return $override;
        }

        foreach ($override as $key => $value) {
            if (isset($base[$key]) && is_array($base[$key]) && is_array($value)) {
                $base[$key] = $this->mergeConfigRecursively($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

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
