<?php

use Filament\Sentinel\Support\Sentinel;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

it('adds its views to the finder so Laravel resolves the branded error pages', function () {
    // Laravel's handler maps every view path to its "/errors" folder when it
    // renders an aborted request, so appending our dir makes it the default.
    $normalized = array_map('realpath', config('view.paths'));

    expect($normalized)->toContain(realpath(__DIR__.'/../../resources/views'));
});

it('serves the branded page for an aborted request', function () {
    Route::get('/sentinel-boom', fn () => abort(404));

    $response = $this->get('/sentinel-boom');

    $response->assertStatus(404)
        ->assertSee(__('sentinel::sentinel.404.title'))
        ->assertSee('SNT-404-');
});

it('renders each branded page with its title and message number', function (int $code) {
    Sentinel::setRequestId('req-test');

    $html = view("filament-sentinel::errors.{$code}", [
        'exception' => new NotFoundHttpException,
    ])->render();

    expect($html)
        ->toContain(__("sentinel::sentinel.{$code}.title"))
        ->toContain("SNT-{$code}-")
        ->toContain('req-test')
        ->toContain('Acme'); // brand from app.name
})->with([500, 403, 404, 419, 503]);

it('never leaks exception details when not in debug', function () {
    config(['app.debug' => false]);

    $html = view('filament-sentinel::errors.500', [
        'exception' => new RuntimeException('secret-detail'),
    ])->render();

    expect($html)->not->toContain('secret-detail');
});

it('ships self-contained eject views with no plugin or Filament dependency', function (string $file) {
    $source = file_get_contents(__DIR__."/../../resources/eject/errors/{$file}");

    expect($source)
        ->not->toContain('Sentinel::')
        ->not->toContain('filament-sentinel::')
        ->not->toContain('x-filament')
        ->not->toContain('@filamentStyles')
        ->not->toContain('@filamentScripts');
})->with(['sentinel-layout.blade.php', '500.blade.php', '403.blade.php', '404.blade.php', '419.blade.php', '503.blade.php']);

it('assigns a request id header via middleware', function () {
    Route::middleware('web')->get('/sentinel-ping', fn () => 'ok');

    $response = $this->get('/sentinel-ping');

    $response->assertOk();
    expect($response->headers->get('X-Request-Id'))->not->toBeEmpty();
});

it('names the missing permission on the 403 instead of the roles held', function () {
    $exception = new class extends RuntimeException
    {
        public function __construct()
        {
            parent::__construct('User does not have the right permissions.');
        }

        /** @return array<int, string> */
        public function getRequiredPermissions(): array
        {
            return ['page_Launchpad'];
        }
    };

    $html = view('filament-sentinel::errors.403', ['exception' => $exception])->render();

    expect($html)
        ->toContain('page_Launchpad')
        ->toContain(__('sentinel::sentinel.kinds.page'))
        ->not->toContain(__('sentinel::sentinel.labels.roles'));
});

it('still shows the roles held when the denial does not name a permission', function () {
    $html = view('filament-sentinel::errors.403', [
        'exception' => new RuntimeException('This action is unauthorized.'),
    ])->render();

    expect($html)->not->toContain(__('sentinel::sentinel.labels.missing_permissions'));
});
