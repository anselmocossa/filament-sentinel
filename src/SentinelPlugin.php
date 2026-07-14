<?php

namespace Filament\Sentinel;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;

class SentinelPlugin implements Plugin
{
    protected bool $enabled = true;

    protected string|Closure|null $brand = null;

    protected string|Closure|null $messagePrefix = null;

    protected bool|Closure|null $messageNumbers = null;

    protected bool|Closure|null $requestId = null;

    protected bool|Closure|null $showExceptionDetails = null;

    protected bool|Closure|null $livewireOverlay = null;

    protected string|Closure|null $supportUrl = null;

    protected string|Closure|null $homeUrl = null;

    /** @var array<int, int>|Closure|null */
    protected array|Closure|null $codes = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'sentinel';
    }

    public function register(Panel $panel): void
    {
        if (! $this->enabled) {
            config(['sentinel.enabled' => false]);

            return;
        }

        $this->applyConfiguration();
    }

    public function boot(Panel $panel): void
    {
        //
    }

    /**
     * Any option set fluently overrides config/sentinel.php, so the views can go
     * on reading config('sentinel.*') without knowing about the plugin.
     */
    protected function applyConfiguration(): void
    {
        $overrides = array_filter([
            'sentinel.brand' => value($this->brand),
            'sentinel.message_number.prefix' => value($this->messagePrefix),
            'sentinel.message_number.enabled' => $this->messageNumbers === null ? null : (bool) value($this->messageNumbers),
            'sentinel.request_id.enabled' => $this->requestId === null ? null : (bool) value($this->requestId),
            'sentinel.show_exception_details' => $this->showExceptionDetails === null ? null : (bool) value($this->showExceptionDetails),
            'sentinel.livewire_overlay' => $this->livewireOverlay === null ? null : (bool) value($this->livewireOverlay),
            'sentinel.support_url' => value($this->supportUrl),
            'sentinel.home_url' => value($this->homeUrl),
            'sentinel.codes' => value($this->codes),
        ], fn ($value): bool => $value !== null);

        if ($overrides !== []) {
            config($overrides);
        }
    }

    public function enabled(bool $enabled = true): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /*
    |--------------------------------------------------------------------------
    | Fluent customization
    |--------------------------------------------------------------------------
    */

    /**
     * Wordmark shown above each page (defaults to the application name).
     */
    public function brand(string|Closure|null $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    /**
     * Prefix of the SAP-style message number, e.g. "SNT" in SNT-500-087.
     */
    public function messagePrefix(string|Closure|null $prefix): static
    {
        $this->messagePrefix = $prefix;

        return $this;
    }

    /**
     * Toggle the stable message-number reference shown on every page.
     */
    public function messageNumbers(bool|Closure|null $condition = true): static
    {
        $this->messageNumbers = $condition;

        return $this;
    }

    /**
     * Toggle the per-request identifier shown on every page.
     */
    public function requestId(bool|Closure|null $condition = true): static
    {
        $this->requestId = $condition;

        return $this;
    }

    /**
     * Show the exception class/file/line on the 500 page. Always suppressed
     * unless the application is in debug mode, whatever this is set to.
     */
    public function showExceptionDetails(bool|Closure|null $condition = true): static
    {
        $this->showExceptionDetails = $condition;

        return $this;
    }

    /**
     * Show a failed panel (Livewire) 500 as a small window over the real page,
     * instead of Livewire's default dark modal.
     */
    public function livewireOverlay(bool|Closure|null $condition = true): static
    {
        $this->livewireOverlay = $condition;

        return $this;
    }

    /**
     * URL or mailto: for the "Contact support" action.
     */
    public function supportUrl(string|Closure|null $url): static
    {
        $this->supportUrl = $url;

        return $this;
    }

    /**
     * Destination of the primary "back to safety" button (defaults to "/").
     */
    public function homeUrl(string|Closure|null $url): static
    {
        $this->homeUrl = $url;

        return $this;
    }

    /**
     * HTTP status codes Sentinel should brand.
     *
     * @param  array<int, int>|Closure|null  $codes
     */
    public function codes(array|Closure|null $codes): static
    {
        $this->codes = $codes;

        return $this;
    }
}
