<?php

use Filament\Panel;
use Filament\Sentinel\SentinelPlugin;
use Filament\Sentinel\Support\Sentinel;
use Illuminate\Support\Facades\Facade;

/**
 * Regression tests for a real-world multi-panel bug: every PanelProvider is
 * booted on every request, so SentinelPlugin::register() — which writes
 * fluent options into the shared sentinel.* config — means the last panel to
 * register silently overrides every other panel's home_url, brand, etc.
 *
 * These tests simulate that by registering two panels with different
 * SentinelPlugin options (so the shared config ends up holding whichever one
 * registered last, here "admin"), then asserting that Sentinel:: still
 * resolves the values belonging to the panel Filament says is actually being
 * visited ("association"), not the one left behind in config.
 *
 * Note: this test suite doesn't register Filament\FilamentServiceProvider (see
 * TestCase::getPackageProviders()), so the 'filament' container binding the
 * Filament facade resolves against doesn't exist by default. Rather than
 * mocking the facade — which needs to resolve a real instance first just to
 * know what class to mock, and fails here with a
 * "Target class [filament] does not exist" error — we bind a minimal stub
 * object directly under the 'filament' key. The facade forwards static calls
 * to whatever is bound there, so this is enough to control what
 * Filament::getCurrentOrDefaultPanel() returns without needing the full
 * Filament panel service provider stack.
 */
function makePanelWithSentinel(string $id, SentinelPlugin $plugin): Panel
{
    return Panel::make()
        ->id($id)
        ->plugin($plugin);
}

/**
 * @param  Closure(): ?Panel  $resolver
 */
function bindCurrentPanel(Closure $resolver): void
{
    app()->instance('filament', new class($resolver)
    {
        public function __construct(private Closure $resolver) {}

        public function getCurrentOrDefaultPanel(): ?Panel
        {
            return ($this->resolver)();
        }
    });

    // The Filament facade caches its resolved instance the first time it's
    // used (Facade::resolveFacadeInstance()), so re-binding 'filament' in the
    // container alone wouldn't be picked up on a second call within the same
    // test — this forces the facade to resolve our new stub instead of the
    // one from a previous bindCurrentPanel() call.
    Facade::clearResolvedInstance('filament');
}

it('prefers the visited panel plugin over another panel left in the shared config', function () {
    // Simulates two PanelProviders booting on the same request: "admin"
    // registers last, so it is what's currently sitting in sentinel.* config.
    makePanelWithSentinel('association', SentinelPlugin::make()->homeUrl('/association')->brand('Association'));
    $adminPanel = makePanelWithSentinel('admin', SentinelPlugin::make()->homeUrl('/admin')->brand('Admin'));

    expect(config('sentinel.home_url'))->toBe('/admin');

    // But the request being served is actually hitting "association"...
    $assoPanel = makePanelWithSentinel('association', SentinelPlugin::make()->homeUrl('/association')->brand('Association'));
    bindCurrentPanel(fn () => $assoPanel);

    // ...so Sentinel:: must resolve association's values, not admin's.
    expect(Sentinel::homeUrl())->toBe('/association')
        ->and(Sentinel::brand())->toBe('Association');

    // Sanity check: the other panel's plugin resolves its own values too.
    bindCurrentPanel(fn () => $adminPanel);

    expect(Sentinel::homeUrl())->toBe('/admin')
        ->and(Sentinel::brand())->toBe('Admin');
});

it('falls back to the shared config when the current panel has no sentinel plugin', function () {
    config(['sentinel.home_url' => '/fallback']);

    $panel = Panel::make()->id('no-plugin-panel');
    bindCurrentPanel(fn () => $panel);

    expect(Sentinel::homeUrl())->toBe('/fallback');
});

it('falls back to the shared config when no panel can be resolved at all', function () {
    config(['sentinel.home_url' => '/fallback-no-panel']);

    bindCurrentPanel(function () {
        throw new RuntimeException('no default panel set');
    });

    expect(Sentinel::homeUrl())->toBe('/fallback-no-panel');
});
