<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        $tooMany = fn (string $what) => function (Request $request, array $headers) use ($what) {
            $seconds = (int) ($headers['Retry-After'] ?? 60);

            return response()->json([
                'message' => "Too many {$what}. Please wait {$seconds} seconds and try again.",
                'retry_after' => $seconds,
            ], 429, $headers);
        };

        // Gemini generation calls: a short burst limit and a daily cap per user.
        RateLimiter::for('ai', function (Request $request) use ($tooMany) {
            $key = 'ai:'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(config('services.jobpilot.ai_per_minute'))->by($key)->response($tooMany('AI requests')),
                Limit::perDay(config('services.jobpilot.ai_per_day'))->by($key.':day')->response($tooMany('AI requests today')),
            ];
        });

        // Smart search makes one cheap embedding call per search.
        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(config('services.jobpilot.search_per_minute'))
            ->by('search:'.($request->user()?->id ?: $request->ip()))
            ->response($tooMany('searches')));

        // Login / register: slow down password guessing.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)
            ->by('auth:'.strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response($tooMany('login attempts')));
    }
}
