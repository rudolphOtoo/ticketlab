<?php

declare(strict_types=1);

use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureOrganizationIsActive;
use App\Http\Middleware\EnsureSubdivisionAccess;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\RemovePoweredByHeader;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([])->group(base_path('routes/maintenance.php'));
            Route::middleware('web')->group(base_path('routes/platform.php'));
            Route::middleware('web')->group(base_path('routes/ops.php'));
            Route::middleware('web')->group(base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        // Every response, the machine endpoints outside the web group included.
        $middleware->append(RemovePoweredByHeader::class);
        // Off unless CSP_MODE is "report-only" or "enforce" (config/csp.php).
        $middleware->web(append: [ContentSecurityPolicy::class, EnsureOrganizationIsActive::class]);
        $middleware->encryptCookies(except: [
            'theme',
        ]);
        $middleware->alias([
            'subdivision.access' => EnsureSubdivisionAccess::class,
            'super_admin' => EnsureSuperAdmin::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);
        $middleware->web(append: [\App\Http\Middleware\EnsurePasswordChanged::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn(Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (
            \Illuminate\Http\Exceptions\ThrottleRequestsException $exception,
            Request $request,
        ) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Too many requests. Please wait a moment and try again.',
                ], 429);
            }

            return null;
        });
    })
    ->create();

if (($_SERVER['VERCEL'] ?? $_ENV['VERCEL'] ?? null) !== null) {
    // Never leak stack traces to users on Vercel; errors go to stderr (Vercel dashboard).
    putenv('APP_DEBUG=false');
    $_ENV['APP_DEBUG'] = 'false';
    $_SERVER['APP_DEBUG'] = 'false';
    putenv('LOG_CHANNEL=stack');
    putenv('LOG_STACK=stderr');
    $_ENV['LOG_STACK'] = 'stderr';
    $_SERVER['LOG_STACK'] = 'stderr';
    $app->useStoragePath('/tmp/storage');

    $directories = [
        '/tmp/storage/framework/cache',
        '/tmp/storage/framework/sessions',
        '/tmp/storage/framework/views',
        '/tmp/storage/app/private/livewire-tmp',
        '/tmp/storage/app/public',
        '/tmp/storage/bootstrap/cache',
    ];
    foreach ($directories as $dir) {
        if (is_dir($dir)) {
            continue;
        }

        mkdir($dir, 0o755, true);
    }

    putenv('APP_PACKAGES_CACHE=/tmp/storage/bootstrap/cache/packages.php');
    putenv('APP_SERVICES_CACHE=/tmp/storage/bootstrap/cache/services.php');
    $_ENV['APP_PACKAGES_CACHE'] = '/tmp/storage/bootstrap/cache/packages.php';
    $_ENV['APP_SERVICES_CACHE'] = '/tmp/storage/bootstrap/cache/services.php';
    $_SERVER['APP_PACKAGES_CACHE'] = '/tmp/storage/bootstrap/cache/packages.php';
    $_SERVER['APP_SERVICES_CACHE'] = '/tmp/storage/bootstrap/cache/services.php';
}

\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::except(['/maintenance']);

return $app;
