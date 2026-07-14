<?php

namespace Filament\Sentinel;

use Filament\Sentinel\Http\Middleware\AssignRequestId;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class SentinelServiceProvider extends PackageServiceProvider
{
    public static string $name = 'sentinel';

    public static string $viewNamespace = 'filament-sentinel';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews(static::$viewNamespace);
    }

    public function packageBooted(): void
    {
        $this->registerEjectPublishing();

        if (! config('sentinel.enabled', true)) {
            return;
        }

        $this->registerErrorViews();
        $this->registerRequestId();
        $this->registerLivewireOverlay();
    }

    /**
     * Publish a self-contained set of error pages straight into the app's
     * resources/views/errors/. These have no dependency on this package (or even
     * on Filament), so they keep working — and stay branded — after the plugin
     * is removed. Run: php artisan vendor:publish --tag=sentinel-errors
     */
    protected function registerEjectPublishing(): void
    {
        $this->publishes([
            __DIR__.'/../resources/eject/errors' => resource_path('views/errors'),
        ], 'sentinel-errors');
    }

    /**
     * Show a failed panel (Livewire) 500 as a small window over the real page,
     * instead of Livewire's default dark full-screen modal.
     */
    protected function registerLivewireOverlay(): void
    {
        // The config is read at render time (not here) so a panel that toggles
        // it via the plugin — which registers after this provider boots — wins.
        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): Htmlable => config('sentinel.livewire_overlay', true)
                ? new HtmlString(view('filament-sentinel::scripts')->render())
                : new HtmlString(''),
        );
    }

    /**
     * Make the branded pages the default for aborted requests by appending our
     * views directory to the view finder. Laravel's error resolver maps every
     * configured view path to its "/errors" folder, so "errors::404" now finds
     * our page — while any app-level resources/views/errors/{code}.blade.php
     * still wins, because the app's paths are searched first.
     */
    protected function registerErrorViews(): void
    {
        $paths = config('view.paths', []);
        $ours = __DIR__.'/../resources/views';

        if (! in_array($ours, $paths, true)) {
            config(['view.paths' => array_merge($paths, [$ours])]);
        }
    }

    /**
     * Ensure the request id shown on an error page matches the header developers
     * see in logs, by assigning it early in the web stack.
     */
    protected function registerRequestId(): void
    {
        if (! config('sentinel.request_id.enabled', true)) {
            return;
        }

        $kernel = $this->app->make(Kernel::class);

        if (method_exists($kernel, 'prependMiddleware')) {
            $kernel->prependMiddleware(AssignRequestId::class);
        }
    }
}
