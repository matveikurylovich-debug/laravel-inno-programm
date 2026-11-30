<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\StartBrowserSession;
use Ecommerce\PlatformKit\Laravel\ProblemJson;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: ['172.28.0.0/16', '172.20.0.0/12'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->trustHosts(at: static function (): array {
            $patterns = ['^localhost$', '^127\.0\.0\.1$', '^auth-nginx$'];
            foreach ([config('app.url'), config('app.frontend_url')] as $url) {
                $host = parse_url((string) $url, PHP_URL_HOST);
                if (is_string($host) && $host !== '') {
                    $patterns[] = '^'.preg_quote($host, '/').'$';
                }
            }

            return array_values(array_unique($patterns));
        });
        $middleware->api(prepend: [StartBrowserSession::class]);
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ProblemJson::register($exceptions);
    })->create();
