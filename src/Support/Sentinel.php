<?php

namespace Filament\Sentinel\Support;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Filament\Facades\Filament;
use Filament\Panel;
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
        return config('sentinel.window.style', 'window') === 'page';
    }

    /**
     * The docked window placement, validated against {@see static::POSITIONS}.
     */
    public static function windowPosition(): string
    {
        $position = (string) config('sentinel.window.position', 'bottom-left');

        return in_array($position, static::POSITIONS, true) ? $position : 'bottom-left';
    }

    /**
     * The docked window width as a CSS length. A numeric config value is treated
     * as pixels; a string (e.g. "28rem") is used as-is.
     */
    public static function windowWidth(): string
    {
        $width = config('sentinel.window.width', 400);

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
        if (! config('sentinel.request_id.enabled', true)) {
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
     * The default Filament panel, if one is registered. Error pages render
     * outside a panel, so this is resolved defensively.
     */
    public static function panel(): ?Panel
    {
        try {
            return Filament::getDefaultPanel();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * A named panel, falling back to the default one. Used when a route tells us
     * which panel a request belonged to.
     */
    public static function panelById(?string $id): ?Panel
    {
        if ($id === null || $id === '') {
            return static::panel();
        }

        try {
            return Filament::getPanel($id);
        } catch (Throwable) {
            return static::panel();
        }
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
        if (! config('sentinel.message_number.enabled', true)) {
            return null;
        }

        $prefix = (string) config('sentinel.message_number.prefix', 'SNT');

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
        $configured = config('sentinel.show_exception_details');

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

        $missingPermissions = static::missingPermissions($exception);
        $missingRoles = static::missingRoles($exception);

        // Nothing missing, but we still know which permission this page wanted?
        // Then say the user holds it — that eliminates the obvious suspect.
        $held = ($missingPermissions === [] && $missingRoles === [])
            ? static::heldPagePermission()
            : null;

        $roles = null;

        // What the user already holds only helps when we can say nothing sharper
        // — otherwise it is noise on an otherwise actionable page.
        if ($missingPermissions === [] && $missingRoles === [] && $held === null
            && $user && method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames()->all();
        }

        return array_filter([
            'guard' => static::currentGuard(),
            'user' => $user?->getAuthIdentifier(),
            'missing_permissions' => $missingPermissions ?: null,
            'kind' => $missingPermissions !== []
                ? static::permissionKind($missingPermissions[0])
                : ($held !== null ? static::permissionKind($held) : null),
            'missing_roles' => $missingRoles ?: null,
            'held_permission' => $held,
            'roles' => $roles ?: null,
            'reason' => $exception && $exception->getMessage() !== ''
                ? $exception->getMessage()
                : null,
        ], fn ($value): bool => $value !== null);
    }

    /**
     * Route segment -> the ability that page needs. Filament names its resource
     * routes after the page, which is the only clue a bare AuthorizationException
     * leaves behind.
     */
    protected const ROUTE_ABILITIES = [
        'index' => 'ViewAny',
        'create' => 'Create',
        'edit' => 'Update',
        'view' => 'View',
        'delete' => 'Delete',
    ];

    /**
     * The permissions the denied request required. Spatie's UnauthorizedException
     * carries them; a bare AuthorizationException does not, in which case we fall
     * back to what the Filament route was reaching for — a candidate that is
     * verified against the user before it is ever shown.
     *
     * @return array<int, string>
     */
    public static function requiredPermissions(?Throwable $exception): array
    {
        $carried = static::requiredFrom($exception, 'getRequiredPermissions');

        if ($carried !== []) {
            return $carried;
        }

        $inferred = static::inferredPermission();

        return $inferred === null ? [] : [$inferred];
    }

    /**
     * The Filament entity the request was reaching for, read off the current
     * route: Filament denials say only "forbidden", but the route still names
     * the resource or page and the page still names the ability.
     *
     * @return array{kind: 'resource'|'page', entity: string, ability: string}|null
     */
    public static function deniedTarget(): ?array
    {
        try {
            $name = request()?->route()?->getName();
        } catch (Throwable) {
            return null;
        }

        if (! $name || ! Str::startsWith($name, 'filament.')) {
            return null;
        }

        // An app can have several panels, and the error page renders outside the
        // panel middleware — so take the id from the route rather than assuming
        // the default panel, which would search the wrong registry.
        $panel = static::panelById(Str::before(Str::after($name, 'filament.'), '.'));

        if (! $panel) {
            return null;
        }

        try {
            foreach ($panel->getResources() as $resource) {
                if (! Str::startsWith($name, $resource::getRouteBaseName().'.')) {
                    continue;
                }

                $page = Str::afterLast($name, '.');

                return [
                    'kind' => 'resource',
                    'entity' => (string) $resource,
                    'ability' => static::ROUTE_ABILITIES[$page] ?? 'View',
                ];
            }

            foreach ($panel->getPages() as $page) {
                if ($page::getRouteName() === $name) {
                    return ['kind' => 'page', 'entity' => (string) $page, 'ability' => 'View'];
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * The permission this page needs, whether or not the user holds it. Only
     * Shield knows how an application spells its permissions, so without it we
     * say nothing.
     */
    public static function inferredPermission(): ?string
    {
        $target = static::deniedTarget();

        if ($target === null || ! class_exists(FilamentShield::class)) {
            return null;
        }

        try {
            $keys = FilamentShield::getDefaultPermissionKeys(
                $target['entity'],
                $target['ability'],
            );

            $permission = array_key_first((array) $keys);
        } catch (Throwable) {
            return null;
        }

        return is_string($permission) && $permission !== '' ? $permission : null;
    }

    /**
     * The page's permission when the user actually holds it. That is worth
     * saying out loud: it rules out the obvious suspect and tells whoever is
     * debugging to look at the other gates — a plan, a module, a tenant scope.
     */
    public static function heldPagePermission(): ?string
    {
        $permission = static::inferredPermission();
        $user = auth()->user();

        if ($permission === null || ! $user) {
            return null;
        }

        try {
            return $user->can($permission) ? $permission : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, string>
     */
    public static function requiredRoles(?Throwable $exception): array
    {
        return static::requiredFrom($exception, 'getRequiredRoles');
    }

    /**
     * Of the required permissions, only the ones the user does not hold. A
     * denial can name several while the user is short of just one.
     *
     * @return array<int, string>
     */
    public static function missingPermissions(?Throwable $exception): array
    {
        $user = auth()->user();

        return array_values(array_filter(
            static::requiredPermissions($exception),
            static function (string $permission) use ($user): bool {
                if (! $user) {
                    return true;
                }

                try {
                    return ! $user->can($permission);
                } catch (Throwable) {
                    return true;
                }
            },
        ));
    }

    /**
     * @return array<int, string>
     */
    public static function missingRoles(?Throwable $exception): array
    {
        $user = auth()->user();

        return array_values(array_filter(
            static::requiredRoles($exception),
            static function (string $role) use ($user): bool {
                if (! $user || ! method_exists($user, 'hasRole')) {
                    return true;
                }

                try {
                    return ! $user->hasRole($role);
                } catch (Throwable) {
                    return true;
                }
            },
        ));
    }

    /**
     * Classify what a permission guards, so the page can say "page" instead of
     * only echoing a string. The subject is matched against the panel's own
     * registry, so it stays right as resources come and go; anything unmatched
     * is reported as a custom permission rather than guessed at.
     *
     * @return 'resource'|'page'|'widget'|'custom'
     */
    public static function permissionKind(string $permission): string
    {
        // Shield's underscore style names the kind outright.
        if (Str::startsWith($permission, 'page_')) {
            return 'page';
        }

        if (Str::startsWith($permission, 'widget_')) {
            return 'widget';
        }

        $subject = static::permissionSubject($permission);

        if ($subject === null) {
            return 'custom';
        }

        // When the route already told us what was being reached for, trust it:
        // it names the panel too, which a bare subject match cannot.
        $target = static::deniedTarget();

        if ($target !== null && static::subjectMatchesClass($subject, $target['entity'])) {
            return $target['kind'];
        }

        $panel = static::panel();

        if (! $panel) {
            return 'custom';
        }

        foreach (['resource' => 'getResources', 'page' => 'getPages', 'widget' => 'getWidgets'] as $kind => $method) {
            try {
                $classes = (array) $panel->{$method}();
            } catch (Throwable) {
                continue;
            }

            foreach ($classes as $class) {
                if (static::subjectMatchesClass($subject, (string) $class)) {
                    return $kind;
                }
            }
        }

        return 'custom';
    }

    /**
     * Pull a required-* list off an exception that offers one, defensively: the
     * method may exist and still throw.
     *
     * @return array<int, string>
     */
    protected static function requiredFrom(?Throwable $exception, string $method): array
    {
        if (! $exception || ! method_exists($exception, $method)) {
            return [];
        }

        try {
            $values = (array) $exception->{$method}();
        } catch (Throwable) {
            return [];
        }

        $values = array_map(static fn ($value): string => trim((string) $value), $values);

        return array_values(array_unique(array_filter($values, static fn (string $value): bool => $value !== '')));
    }

    /**
     * The thing a permission is about: "View:Launchpad" and "page_Launchpad"
     * both yield "Launchpad".
     */
    protected static function permissionSubject(string $permission): ?string
    {
        if (str_contains($permission, ':')) {
            $subject = Str::afterLast($permission, ':');
        } elseif (Str::startsWith($permission, ['page_', 'widget_'])) {
            $subject = Str::after($permission, '_');
        } else {
            $subject = Str::afterLast($permission, '_');
        }

        $subject = trim($subject);

        return $subject === '' ? null : $subject;
    }

    /**
     * Whether a permission subject names a given resource/page/widget class,
     * ignoring case, separators, the "Resource" suffix and pluralisation.
     */
    protected static function subjectMatchesClass(string $subject, string $class): bool
    {
        $needle = Str::lower(str_replace(['_', '-', ' '], '', $subject));

        if ($needle === '') {
            return false;
        }

        $basename = class_basename($class);

        foreach (array_unique([$basename, Str::before($basename, 'Resource')]) as $candidate) {
            $candidate = Str::lower($candidate);

            if ($candidate === '') {
                continue;
            }

            if ($candidate === $needle || Str::plural($candidate) === $needle || $candidate === Str::plural($needle)) {
                return true;
            }
        }

        return false;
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

    public static function homeUrl(): string
    {
        return (string) config('sentinel.home_url', '/');
    }

    public static function supportUrl(): ?string
    {
        $url = config('sentinel.support_url');

        return $url ? (string) $url : null;
    }
}
