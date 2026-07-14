<?php

use Filament\Sentinel\SentinelPlugin;

function applyPlugin(SentinelPlugin $plugin): void
{
    (function (): void {
        $this->applyConfiguration();
    })->call($plugin);
}

it('exposes a stable id and is enabled by default', function () {
    $plugin = SentinelPlugin::make();

    expect($plugin->getId())->toBe('sentinel')
        ->and($plugin->isEnabled())->toBeTrue();
});

it('pushes fluent options into config', function () {
    applyPlugin(
        SentinelPlugin::make()
            ->brand('Acme')
            ->messagePrefix('ACM')
            ->supportUrl('mailto:help@acme.test')
            ->homeUrl('/admin')
            ->codes([500, 404]),
    );

    expect(config('sentinel.brand'))->toBe('Acme')
        ->and(config('sentinel.message_number.prefix'))->toBe('ACM')
        ->and(config('sentinel.support_url'))->toBe('mailto:help@acme.test')
        ->and(config('sentinel.home_url'))->toBe('/admin')
        ->and(config('sentinel.codes'))->toBe([500, 404]);
});

it('leaves unset options untouched', function () {
    config(['sentinel.brand' => 'Original']);

    applyPlugin(SentinelPlugin::make()->messagePrefix('X'));

    expect(config('sentinel.brand'))->toBe('Original');
});

it('pushes the window style, position and width into config', function () {
    applyPlugin(
        SentinelPlugin::make()
            ->fullPage()
            ->windowPosition('center')
            ->windowWidth('30rem'),
    );

    expect(config('sentinel.window.style'))->toBe('page')
        ->and(config('sentinel.window.position'))->toBe('center')
        ->and(config('sentinel.window.width'))->toBe('30rem');
});

it('maps fullPage(false) back to the window style', function () {
    applyPlugin(SentinelPlugin::make()->fullPage(false));

    expect(config('sentinel.window.style'))->toBe('window');
});

it('wraps a support email as a mailto support url', function () {
    applyPlugin(SentinelPlugin::make()->email('help@acme.test'));

    expect(config('sentinel.support_url'))->toBe('mailto:help@acme.test');
});

it('can toggle message numbers, request id and exception details off', function () {
    applyPlugin(
        SentinelPlugin::make()
            ->messageNumbers(false)
            ->requestId(false)
            ->showExceptionDetails(false),
    );

    expect(config('sentinel.message_number.enabled'))->toBeFalse()
        ->and(config('sentinel.request_id.enabled'))->toBeFalse()
        ->and(config('sentinel.show_exception_details'))->toBeFalse();
});
