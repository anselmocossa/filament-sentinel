<?php

use Filament\Sentinel\Support\Sentinel;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

it('builds a deterministic message number from the error signature', function () {
    $exception = new RuntimeException('boom');

    $first = Sentinel::messageNumber(500, $exception);
    $second = Sentinel::messageNumber(500, $exception);

    expect($first)->toBe($second)
        ->and($first)->toMatch('/^SNT-500-\d{3}$/');
});

it('honours the configured message prefix', function () {
    config(['sentinel.message_number.prefix' => 'ERR']);

    expect(Sentinel::messageNumber(404))->toStartWith('ERR-404-');
});

it('can disable the message number entirely', function () {
    config(['sentinel.message_number.enabled' => false]);

    expect(Sentinel::messageNumber(500))->toBeNull();
});

it('falls back to the app name for the brand', function () {
    config(['sentinel.brand' => null, 'app.name' => 'Acme']);

    expect(Sentinel::brand())->toBe('Acme');
});

it('prefers a configured brand over the app name', function () {
    config(['sentinel.brand' => 'Sentinel Co']);

    expect(Sentinel::brand())->toBe('Sentinel Co');
});

it('never exposes exception details outside debug mode', function () {
    config(['app.debug' => false, 'sentinel.show_exception_details' => null]);

    expect(Sentinel::exceptionDetails(new RuntimeException('x')))->toBeNull();
});

it('can force exception details on even in production', function () {
    config(['app.debug' => false, 'sentinel.show_exception_details' => true]);

    expect(Sentinel::exceptionDetails(new RuntimeException('x')))->not->toBeNull()
        ->and(Sentinel::trace(new RuntimeException('boom'))['message'])->toBe('boom');
});

it('unwraps to the root cause behind a wrapping exception', function () {
    config(['app.debug' => true, 'sentinel.show_exception_details' => true]);

    $root = new RuntimeException('the real cause');
    $wrapped = new HttpException(500, 'the real cause', $root);

    $details = Sentinel::exceptionDetails($wrapped);

    expect($details['class'])->toBe(RuntimeException::class)
        ->and($details['line'])->toBe($root->getLine())
        ->and(Sentinel::trace($wrapped)['message'])->toBe('the real cause');
});

it('can force exception details off even in debug', function () {
    config(['app.debug' => true, 'sentinel.show_exception_details' => false]);

    expect(Sentinel::exceptionDetails(new RuntimeException('x')))->toBeNull()
        ->and(Sentinel::trace(new RuntimeException('x')))->toBeNull();
});

it('exposes exception class, file and line in debug mode', function () {
    config(['app.debug' => true, 'sentinel.show_exception_details' => true]);

    $details = Sentinel::exceptionDetails(new RuntimeException('x'));

    expect($details)->toHaveKeys(['class', 'file', 'line'])
        ->and($details['class'])->toBe(RuntimeException::class);
});

it('exposes the exception message and stack trace only in debug mode', function () {
    $exception = new RuntimeException('boom');

    config(['app.debug' => false]);
    expect(Sentinel::trace($exception))->toBeNull();

    config(['app.debug' => true, 'sentinel.show_exception_details' => true]);
    $trace = Sentinel::trace($exception);

    expect($trace)->toHaveKeys(['message', 'frames'])
        ->and($trace['message'])->toBe('boom')
        ->and($trace['frames'])->toBeArray();
});

it('reuses an assigned request id', function () {
    Sentinel::setRequestId('req-123');

    expect(Sentinel::requestId())->toBe('req-123');
});

it('reports the 500 style from config', function () {
    config(['sentinel.window.style' => 'window']);
    expect(Sentinel::rendersFullPage())->toBeFalse();

    config(['sentinel.window.style' => 'page']);
    expect(Sentinel::rendersFullPage())->toBeTrue();
});

it('validates the window position and falls back to bottom-left', function () {
    config(['sentinel.window.position' => 'center']);
    expect(Sentinel::windowPosition())->toBe('center');

    config(['sentinel.window.position' => 'slide-right']);
    expect(Sentinel::windowPosition())->toBe('slide-right');

    config(['sentinel.window.position' => 'nonsense']);
    expect(Sentinel::windowPosition())->toBe('bottom-left');
});

it('renders the window width as a css length', function () {
    config(['sentinel.window.width' => 460]);
    expect(Sentinel::windowWidth())->toBe('460px');

    config(['sentinel.window.width' => '28rem']);
    expect(Sentinel::windowWidth())->toBe('28rem');
});

it('reads Retry-After from an exception with headers', function () {
    $exception = new ServiceUnavailableHttpException(90);

    expect(Sentinel::retryAfter($exception))->toBe(90);
});

/**
 * Stands in for Spatie's UnauthorizedException, which the plugin does not depend
 * on — detection is by method, not by class.
 */
final class FakeUnauthorized extends RuntimeException
{
    /** @param array<int, string> $permissions @param array<int, string> $roles */
    public function __construct(private array $permissions = [], private array $roles = [])
    {
        parent::__construct('User does not have the right permissions.');
    }

    /** @return array<int, string> */
    public function getRequiredPermissions(): array
    {
        return $this->permissions;
    }

    /** @return array<int, string> */
    public function getRequiredRoles(): array
    {
        return $this->roles;
    }
}

it('reads the required permissions off an exception that carries them', function () {
    $exception = new FakeUnauthorized(['View:Launchpad', 'Update:Product']);

    expect(Sentinel::requiredPermissions($exception))
        ->toBe(['View:Launchpad', 'Update:Product']);
});

it('reports nothing required when the exception cannot say', function () {
    expect(Sentinel::requiredPermissions(new RuntimeException('This action is unauthorized.')))->toBe([])
        ->and(Sentinel::requiredPermissions(null))->toBe([]);
});

it('treats every required permission as missing when nobody is signed in', function () {
    expect(Sentinel::missingPermissions(new FakeUnauthorized(['View:Launchpad'])))
        ->toBe(['View:Launchpad']);
});

it('surfaces the missing permission instead of the roles held', function () {
    $auth = Sentinel::authorization(new FakeUnauthorized(['View:Launchpad']));

    expect($auth)->toHaveKey('missing_permissions')
        ->and($auth['missing_permissions'])->toBe(['View:Launchpad'])
        ->and($auth)->not->toHaveKey('roles');
});

it('classifies underscore-style page and widget permissions', function () {
    expect(Sentinel::permissionKind('page_Launchpad'))->toBe('page')
        ->and(Sentinel::permissionKind('widget_StatsOverview'))->toBe('widget');
});

it('calls a permission custom when no panel claims its subject', function () {
    expect(Sentinel::permissionKind('AccessModulePos'))->toBe('custom')
        ->and(Sentinel::permissionKind('View:Launchpad'))->toBe('custom');
});

it('has no Filament target outside a panel route', function () {
    expect(Sentinel::deniedTarget())->toBeNull();
});

it('infers nothing without Shield to say how permissions are spelled', function () {
    expect(Sentinel::inferredPermission())->toBeNull();
});

it('still prefers what the exception carried over anything inferred', function () {
    expect(Sentinel::requiredPermissions(new FakeUnauthorized(['View:Launchpad'])))
        ->toBe(['View:Launchpad']);
});

it('says nothing about a held page permission outside a panel route', function () {
    expect(Sentinel::heldPagePermission())->toBeNull();
});

it('keeps naming the missing permission ahead of anything held', function () {
    $auth = Sentinel::authorization(new FakeUnauthorized(['View:Launchpad']));

    expect($auth['missing_permissions'])->toBe(['View:Launchpad'])
        ->and($auth)->not->toHaveKey('held_permission');
});
