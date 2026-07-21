<?php

namespace Filament\Sentinel\Support;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Sentinel\SentinelPlugin;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Throwable;

class Sentinel
{
    /**
     * Docked-window placements for the 500 window.
     *
     * @var array<int, string>
     */
    public const POSITIONS = [
        'bottom-left', 'bottom-right', 'top-left', 'top-right',
        'top-center', 'bottom-center', 'center',
        'slide-right', 'slide-left',
    ];

    protected static ?string $requestId = null;

    /**
     * Whether the 500 is rendered as a full page (like the other codes) rather
     * than the small docked window.
     */
    public static function rendersFullPage(): bool
    {
        $style = static::currentPlugin()?->getWindowStyle()
            ?? config('sentinel.window.style', 'window');

        return $style === 'page';
    }

    /**
     * The docked window placement, validated against {@see static::POSITIONS}.
     */
    public static function windowPosition(): string
    {
        $position = static::currentPlugin()?->getWindowPosition()
            ?? (string) config('sentinel.window.position', 'bottom-left');

        return in_array($position, static::POSITIONS, true) ? $position : 'bottom-left';
    }

    /**
     * The docked window width as a CSS length. A numeric config value is treated
     * as pixels; a string (e.g. "28rem") is used as-is.
     */
    public static function windowWidth(): string
    {
        $width = static::currentPlugin()?->getWindowWidth()
            ?? config('sentinel.window.width', 400);

        return is_numeric($width) ? $width.'px' : (string) $width;
    }

    /**
     * Generate a fresh, short request identifier.
     */
    public static function newRequestId(): string
    {
        return substr(str_replace('-', '', (string) Str::uuid()), 0, 12);
    }

    public static function setRequestId(?string $id): void
    {
        static::$requestId = $id;
    }

    /**
     * The current request id, generating a fallback if the middleware never ran
     * (e.g. an exception thrown before the stack was reached).
     */
    public static function requestId(): ?string
    {
        $enabled = static::currentPlugin()?->getRequestIdEnabled()
            ?? config('sentinel.request_id.enabled', true);

        if (! $enabled) {
            return null;
        }

        return static::$requestId ??= static::newRequestId();
    }

    /**
     * The wordmark shown on every page — the configured brand, the panel's brand
     * name, or finally the application name.
     */
    public static function brand(): string
    {
        if ($brand = static::currentPlugin()?->getBrand()) {
            return $brand;
        }

        if ($brand = config('sentinel.brand')) {
            return (string) $brand;
        }

        $panel = static::panel();

        if ($panel) {
            try {
                $name = $panel->getBrandName();

                if (filled($name)) {
                    return (string) $name;
                }
            } catch (Throwable) {
                // fall through to the app name
            }
        }

        return (string) config('app.name', 'Laravel');
    }

    /**
     * The panel matching the current request, falling back to the default
     * panel. Error pages can render mid-request inside a panel (e.g. abort(500)
     * from a page/action), in which case Filament has already resolved a
     * "current" panel from the URL — using it instead of always falling back
     * to the default panel is what lets home_url, brand, etc. differ correctly
     * between panels in a multi-panel app. Resolved defensively, since some
     * error pages (e.g. a bare 404) render before any panel is matched.
     */
    public static function panel(): ?Panel
    {
        try {
            return Filament::getCurrentOrDefaultPanel();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The Sentinel plugin instance registered on the panel actually being
     * visited, if any. Each panel keeps its own plugin instance with its own
     * fluent options, so preferring it over the shared sentinel.* config is
     * what makes home_url (and the other per-panel options) correct in a
     * multi-panel app, regardless of which panel's plugin last wrote to the
     * config during this request.
     */
    protected static function currentPlugin(): ?SentinelPlugin
    {
        $panel = static::panel();

        if (! $panel || ! $panel->hasPlugin('sentinel')) {
            return null;
        }

        /** @var SentinelPlugin */
        return $panel->getPlugin('sentinel');
    }

    /**
     * The panel's brand logo (light or dark variant), when configured. Returns a
     * URL string or inline SVG/HTML; null when the panel has no logo.
     */
    public static function brandLogo(bool $dark = false): ?string
    {
        $panel = static::panel();

        if (! $panel) {
            return null;
        }

        try {
            $logo = $panel->getBrandLogo();

            if ($dark) {
                $logo = $panel->getDarkModeBrandLogo() ?: $logo;
            }
        } catch (Throwable) {
            return null;
        }

        if (! $logo) {
            return null;
        }

        return $logo instanceof Htmlable ? $logo->toHtml() : (string) $logo;
    }

    public static function brandLogoHeight(): string
    {
        $panel = static::panel();

        try {
            $height = $panel?->getBrandLogoHeight();
        } catch (Throwable) {
            $height = null;
        }

        return $height ?: '1.5rem';
    }

    /**
     * Render a resolved logo value: inline SVG/HTML as-is, or a URL as an <img>.
     */
    public static function logoHtml(string $logo, string $height, string $alt): string
    {
        if (str_contains($logo, '<')) {
            return $logo;
        }

        return sprintf(
            '<img src="%s" alt="%s" style="height:%s; width:auto; max-width:220px;">',
            e($logo),
            e($alt),
            e($height),
        );
    }

    /**
     * A stable, SAP-style reference such as "SNT-500-087". The three-digit suffix
     * is derived from the error signature, so the same failure always yields the
     * same number — quotable to support without exposing anything sensitive.
     */
    public static function messageNumber(int $code, ?Throwable $exception = null): ?string
    {
        $plugin = static::currentPlugin();

        $enabled = $plugin?->getMessageNumbersEnabled()
            ?? config('sentinel.message_number.enabled', true);

        if (! $enabled) {
            return null;
        }

        $prefix = $plugin?->getMessagePrefix()
            ?? (string) config('sentinel.message_number.prefix', 'SNT');

        return sprintf('%s-%d-%s', $prefix, $code, static::signature($code, $exception));
    }

    protected static function signature(int $code, ?Throwable $exception): string
    {
        $root = $exception ? static::rootException($exception) : null;

        $seed = $root
            ? $root::class.'|'.$root->getFile().'|'.$root->getLine()
            : (string) $code;

        return str_pad((string) (crc32($seed) % 1000), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Whether the real exception may be shown on the 500 page. Defaults to the
     * app's debug flag; `sentinel.show_exception_details` can force it on (for a
     * panel only trusted admins reach) or off.
     */
    public static function showsExceptionDetails(): bool
    {
        $configured = static::currentPlugin()?->getShowExceptionDetails()
            ?? config('sentinel.show_exception_details');

        return $configured === null
            ? (bool) config('app.debug')
            : (bool) $configured;
    }

    /**
     * The underlying cause of an error. Laravel wraps uncaught exceptions in a
     * generic HttpException(500) whose file/line point at the framework handler,
     * so we follow the `previous` chain to the exception that actually threw.
     */
    public static function rootException(Throwable $exception): Throwable
    {
        $root = $exception;

        while ($previous = $root->getPrevious()) {
            $root = $previous;
        }

        return $root;
    }

    /**
     * Exception class / file / line for the 500 page. Only exposed when
     * {@see static::showsExceptionDetails()} allows it.
     *
     * @return array{class: string, file: string, line: int}|null
     */
    public static function exceptionDetails(?Throwable $exception): ?array
    {
        if (! $exception || ! static::showsExceptionDetails()) {
            return null;
        }

        $root = static::rootException($exception);

        return [
            'class' => $root::class,
            'file' => str_replace(base_path().DIRECTORY_SEPARATOR, '', $root->getFile()),
            'line' => $root->getLine(),
        ];
    }

    /**
     * The root exception's class, message and a short, structured stack trace for
     * the 500 "view more" panel — laid out like a framework debugger, with each
     * frame's location split from its call and app frames flagged apart from
     * vendor ones. Only exposed when {@see static::showsExceptionDetails()} allows.
     *
     * @return array{class: string, message: string, frames: array<int, array{file: string|null, line: int|null, call: string, app: bool}>}|null
     */
    public static function trace(?Throwable $exception, int $limit = 12): ?array
    {
        if (! $exception || ! static::showsExceptionDetails()) {
            return null;
        }

        $exception = static::rootException($exception);
        $base = base_path().DIRECTORY_SEPARATOR;
        $vendor = 'vendor'.DIRECTORY_SEPARATOR;

        $frames = collect($exception->getTrace())
            ->take($limit)
            ->map(function (array $frame) use ($base, $vendor): array {
                $file = isset($frame['file'])
                    ? str_replace($base, '', $frame['file'])
                    : null;

                $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '').'()';

                return [
                    'file' => $file,
                    'line' => $frame['line'] ?? null,
                    'call' => $call,
                    'app' => $file !== null && ! str_starts_with($file, $vendor),
                ];
            })
            ->values()
            ->all();

        return [
            'class' => $exception::class,
            'message' => $exception->getMessage(),
            'frames' => $frames,
        ];
    }

    /**
     * Best-effort authorization context for the 403 page. Only real, derivable
     * values are returned; unknown fields are omitted rather than invented.
     *
     * @return array<string, mixed>
     */
    public static function authorization(?Throwable $exception): array
    {
        $user = auth()->user();

        $roles = null;

        if ($user && method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames()->all();
        }

        return array_filter([
            'guard' => static::currentGuard(),
            'user' => $user?->getAuthIdentifier(),
            'roles' => $roles ?: null,
            'reason' => $exception && $exception->getMessage() !== ''
                ? $exception->getMessage()
                : null,
        ], fn ($value): bool => $value !== null);
    }

    protected static function currentGuard(): ?string
    {
        foreach (array_keys((array) config('auth.guards', [])) as $guard) {
            if (auth()->guard($guard)->check()) {
                return $guard;
            }
        }

        return null;
    }

    /**
     * Seconds to wait before retrying, read from an exception's Retry-After
     * header when present (503 / maintenance mode).
     */
    public static function retryAfter(?Throwable $exception): ?int
    {
        $headers = method_exists($exception, 'getHeaders') ? $exception->getHeaders() : [];

        $value = $headers['Retry-After'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Whether a failed panel (Livewire) 500 should show as a small window over
     * the real page, instead of Livewire's default dark modal.
     */
    public static function livewireOverlayEnabled(): bool
    {
        return static::currentPlugin()?->getLivewireOverlay()
            ?? (bool) config('sentinel.livewire_overlay', true);
    }

    public static function homeUrl(): string
    {
        return static::currentPlugin()?->getHomeUrl()
            ?? (string) config('sentinel.home_url', '/');
    }

    public static function supportUrl(): ?string
    {
        $url = static::currentPlugin()?->getSupportUrl()
            ?? config('sentinel.support_url');

        return $url ? (string) $url : null;
    }
}
