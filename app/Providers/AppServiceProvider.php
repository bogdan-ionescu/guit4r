<?php

namespace App\Providers;

use App\Models\User;
use App\Services\MyBattleTaskCounter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private static bool $warnedMissingPostHogKey = false;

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
        View::composer('layouts.guit4r', function ($view): void {
            $viewer = auth()->user();
            $view->with([
                'pendingMyBattleActionsCount' => $viewer?->isActiveGuitarist()
                    ? app(MyBattleTaskCounter::class)->count($viewer)
                    : 0,
                'pendingMembersCount' => User::query()->where('membership_pending', true)->count(),
            ]);
        });

        // A blank POSTHOG_API_KEY leaves posthog-laravel disabled; make that visible outside production.
        $apiKey = trim((string) config('posthog.api_key', ''));
        if ($apiKey === '' && ! $this->app->isProduction() && ! self::$warnedMissingPostHogKey) {
            self::$warnedMissingPostHogKey = true;
            Log::warning(
                'POSTHOG_API_KEY variable required by PostHog is missing or un-configured, this causes events to be silently missed. This error stops appearing once POSTHOG_API_KEY is configured'
            );
        }
    }
}
