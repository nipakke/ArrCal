<?php

declare(strict_types=1);

namespace ArrCal\Kernel;

use ArrCal\Domain\ArrInstance;
use ArrCal\Domain\ArrInstanceType;
use ArrCal\Handler\CalendarApiHandler;
use ArrCal\Handler\CoverApiHandler;
use ArrCal\Service\ArrClient;
use ArrCal\Service\CacheStore;
use ArrCal\Service\CalendarAggregator;
use ArrCal\Service\CalendarSource;
use ArrCal\Service\InstanceConfig;
use ArrCal\Service\IpResolver;
use ArrCal\Service\RadarrMapper;
use ArrCal\Service\RateLimiter;
use ArrCal\Service\SonarrMapper;
use FastRoute;
use FastRoute\RouteCollector;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\Browser;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

/**
 * Application kernel — DI container, route registration, and HTTP server bootstrap.
 *
 * Wires the *arr services (Radarr + Sonarr) with in-memory caching and a
 * unified calendar aggregator. Serves the SPA at / and the calendar and cover API.
 *
 * Infrastructure layers (rate limiting, IP resolution, static file serving)
 * are applied as middleware to every request.
 */
final class ServerKernel
{
    private readonly IpResolver $ipResolver;

    private readonly RateLimiter $rateLimiter;

    private readonly RateLimiter $coverRateLimiter;

    private readonly string $publicDir;

    private readonly bool $isDev;

    /** @var array<string, string> */
    private static array $mimeTypes = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'json' => 'application/json',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'html' => 'text/html',
        'txt' => 'text/plain',
        'xml' => 'application/xml',
    ];

    public function __construct()
    {
        $this->loadEnvironment();
        $this->publicDir = __DIR__.'/../../public';
        $this->ipResolver = new IpResolver;

        $apiLimit = RateLimiter::limitFromEnv();
        $window = RateLimiter::windowFromEnv();
        $this->rateLimiter = new RateLimiter($apiLimit, $window);

        $coverLimit = $apiLimit > 0
            ? RateLimiter::limitFromEnv('COVER_RATE_LIMIT', \max(600, $apiLimit * 5))
            : 0;
        $this->coverRateLimiter = new RateLimiter($coverLimit, $window);

        $this->isDev = ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '') === 'local';
    }

    /**
     * Load environment variables from the .env file (if it exists).
     *
     * Values already present in the environment (getenv or $_ENV) are
     * preserved and not overwritten. Both $_ENV and putenv() are set
     * to ensure compatibility with both getenv() and $_ENV access patterns.
     */
    private function loadEnvironment(): void
    {
        $envFile = __DIR__.'/../../.env';

        if (! file_exists($envFile)) {
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Only set if not already defined by the actual environment
            if (! isset($_ENV[$key]) && getenv($key) === false) {
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }

    private function resolveMime(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return self::$mimeTypes[$ext] ?? 'application/octet-stream';
    }

    /**
     * Serve a static file from the public/ directory with path-traversal protection.
     */
    private function serveStatic(string $requestPath): ?Response
    {
        $filePath = $this->publicDir.$requestPath;
        $realFile = realpath($filePath);

        if ($realFile === false) {
            return null;
        }

        $realPublic = realpath($this->publicDir);

        if ($realPublic === false || ! str_starts_with($realFile, $realPublic.DIRECTORY_SEPARATOR)) {
            return null;
        }

        if (! is_file($realFile) || ! is_readable($realFile)) {
            return null;
        }

        $content = file_get_contents($realFile);

        if ($content === false) {
            return null;
        }

        $mime = $this->resolveMime($realFile);

        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) \strlen($content),
            'Cache-Control' => $this->cacheControl($requestPath, $mime),
        ];

        return new Response(200, $headers, $content);
    }

    private function cacheControl(string $requestPath, string $mime): string
    {
        if ($this->isDev) {
            return 'no-store';
        }

        if ($mime === 'text/html') {
            return 'no-cache';
        }

        if (\preg_match('#^/assets/.+-[A-Za-z0-9_-]{8,}\.[A-Za-z0-9]+$#', $requestPath) === 1) {
            return 'public, max-age=31536000, immutable';
        }

        return 'public, max-age=3600';
    }

    public function run(): void
    {
        $loop = Loop::get();

        // ── Services ────────────────────────────────────────────────

        $browser = (new Browser($loop))->withTimeout(10.0);

        $instances = (new InstanceConfig)->getInstances();

        $client = new ArrClient($browser);
        $cache = new CacheStore;
        $radarrMapper = new RadarrMapper;
        $sonarrMapper = new SonarrMapper;
        $sources = [];

        foreach ($instances as $instance) {
            $mapper = match ($instance->type) {
                ArrInstanceType::Radarr => $radarrMapper,
                ArrInstanceType::Sonarr => $sonarrMapper,
            };

            $sources[] = new CalendarSource($instance, $client, $mapper, $cache);
        }

        $aggregator = new CalendarAggregator($sources);

        $calendarApiHandler = new CalendarApiHandler($aggregator);

        /** @var array<string, ArrInstance> $instancesById */
        $instancesById = [];
        foreach ($instances as $instance) {
            $instancesById[$instance->id] = $instance;
        }

        $coverApiHandler = new CoverApiHandler($client, $instancesById);

        // ── Routes ──────────────────────────────────────────────────

        $dispatcher = FastRoute\simpleDispatcher(
            function (RouteCollector $r) use ($calendarApiHandler, $coverApiHandler): void {
                $r->addRoute('GET', '/api/calendar', $calendarApiHandler);
                $r->addRoute('GET', '/api/covers/{instanceId}/{mediaId}', $coverApiHandler);
                $r->addRoute('GET', '/healthz', static fn (): Response => new Response(
                    200,
                    ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'],
                    "ok\n",
                ));
            },
        );

        // ── HTTP server with middleware ─────────────────────────────

        $http = new HttpServer(function (ServerRequestInterface $request) use ($dispatcher) {
            $path = $request->getUri()->getPath();

            // ── Rate limiting ───────────────────────────────────────
            if (str_starts_with($path, '/api/')) {
                $limiter = str_starts_with($path, '/api/covers/') ? $this->coverRateLimiter : $this->rateLimiter;

                if ($limiter->isEnabled()) {
                    $clientIp = $this->ipResolver->resolve($request);

                    if (! $limiter->isAllowed($clientIp)) {
                        $retryAfter = $limiter->getRetryAfterSeconds($clientIp);

                        return new Response(429, [
                            'Content-Type' => 'application/json',
                            'Cache-Control' => 'no-store',
                            'Retry-After' => (string) $retryAfter,
                        ], \json_encode(['error' => 'Too many requests'], JSON_THROW_ON_ERROR));
                    }
                }
            }

            // ── Routing ─────────────────────────────────────────────
            $routeInfo = $dispatcher->dispatch(
                $request->getMethod(),
                $path,
            );

            if ($routeInfo[0] === FastRoute\Dispatcher::FOUND) {
                return $routeInfo[1]($request, $routeInfo[2]);
            }

            // ── SPA root ────────────────────────────────────────────
            if ($request->getMethod() === 'GET' && $path === '/') {
                $spaResponse = $this->serveStatic('/index.html');

                if ($spaResponse !== null) {
                    return $spaResponse;
                }

                return new Response(
                    200,
                    ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-cache'],
                    'ArrCal — build the SPA with: pnpm build:frontend',
                );
            }

            // ── Static file fallback ────────────────────────────────
            if ($request->getMethod() === 'GET') {
                $staticResponse = $this->serveStatic($path);

                if ($staticResponse !== null) {
                    return $staticResponse;
                }
            }

            return new Response(404, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'], '404 - Not Found');
        });

        // ── Listen ──────────────────────────────────────────────────
        $port = (int) ($_ENV['PORT'] ?? getenv('PORT') ?: 8080);
        $socket = new SocketServer("0.0.0.0:{$port}", []);
        $http->listen($socket);

        echo 'ArrCal running on http://0.0.0.0:'.$port.PHP_EOL;

        $loop->run();
    }
}
