<?php

declare(strict_types=1);

namespace Partitura\EventListener;

use Partitura\Http\Request;
use Partitura\Http\Session;
use Partitura\Service\ApiAuditService;
use Partitura\Service\ConfigService;
use Partitura\Support\App;
use Partitura\Support\RateLimiter;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Profiler\Profiler;

/**
 * What stands before every page of Partitura, and after it.
 *
 * A route says what it asks for in its `_partitura` default (see
 * `config/routes.php`): the part of Partitura it belongs to, which can be
 * off; the door — of the dashboard or of the API — that lets the visitor
 * in; how many requests a minute it takes; and whether a write must carry
 * the token of the form. A route of the application has no such default,
 * and is left alone.
 */
final class DoorListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly DashboardDoor $dashboard,
        private readonly ApiDoor $api,
        private readonly ApiAuditService $audit,
        private readonly ?Profiler $profiler = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After the router (32), before the firewall (8).
            KernelEvents::REQUEST => ['onRequest', 12],
            KernelEvents::RESPONSE => ['onResponse', -100],
            // Once it is logged (0), before Symfony makes a page of it (-128).
            KernelEvents::EXCEPTION => ['onException', -64],
        ];
    }

    /**
     * Whether the part of Partitura a route belongs to is served here.
     *
     * @param array<string, mixed> $defaults
     */
    public static function answers(array $defaults): bool
    {
        $part = is_array($defaults['_partitura'] ?? null) ? (string) ($defaults['_partitura']['part'] ?? 'dashboard') : null;
        $config = App::get(ConfigService::class);

        return match ($part) {
            // The setting and the token of the link decide, in the controller.
            null, 'roadmap' => true,
            'mockups' => $config->mockupsBrowsable(),
            'mockup-assets' => $config->mockupAssetsBrowsable(),
            'mcp' => $config->dashboardBrowsable() && filter_var(App::option('mcp.http', true), \FILTER_VALIDATE_BOOL),
            default => $config->dashboardBrowsable(),
        };
    }

    public function onRequest(RequestEvent $event): void
    {
        $route = $this->routeOf($event);

        if ($route === null) {
            return;
        }

        // The debug toolbar is for the pages of the application: here it would
        // cover the foot of the page, and sit inside every mockup.
        $this->profiler?->disable();

        if (!self::answers($event->getRequest()->attributes->all())) {
            throw new NotFoundHttpException();
        }

        $request = Request::of($event->getRequest());
        $session = App::session();

        if ($event->isMainRequest() && ($route['csrf'] ?? true)) {
            // Only a page takes what the last one left: not a script of it
            // that asks for something in the background.
            if (!$request->expectsJson() && $event->getRequest()->hasPreviousSession()) {
                $session->age();
            }

            if (!$request->isMethodSafe() && !$this->fromOurPage($request, $session)) {
                $event->setResponse($this->expired($request));

                return;
            }
        }

        $response = $this->tooMany($request, $route['throttle'] ?? null) ?? match ($route['door'] ?? null) {
            'dashboard' => $this->dashboard->answer($request),
            'api' => $this->api->answer($request),
            default => null,
        };

        if ($response !== null) {
            $event->setResponse($response);
        }
    }

    /**
     * A program asked: it is told what is wrong in the format it reads, and
     * not with the error page of the application.
     */
    public function onException(ExceptionEvent $event): void
    {
        $route = $this->routeOf($event);

        if ($route === null || (($route['surface'] ?? null) !== 'api' && !Request::of($event->getRequest())->expectsJson())) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        // What went wrong inside is for the log, unless a developer is looking.
        $told = $exception instanceof HttpExceptionInterface || App::runtime()->debug ? $exception->getMessage() : '';

        $event->setResponse(new JsonResponse(
            ['message' => $told !== '' ? $told : (Response::$statusTexts[$status] ?? 'Error')],
            $status,
            $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [],
        ));
    }

    public function onResponse(ResponseEvent $event): void
    {
        $route = $this->routeOf($event);

        if ($route === null) {
            return;
        }

        $surface = $route['surface'] ?? 'dashboard';
        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'no-referrer');

        // The design viewer shows the mockups in a frame of the dashboard:
        // that one surface allows its own origin. These headers replace what
        // the application set — of two X-Frame-Options a browser takes the
        // stricter — while policies are all enforced, so ours is added.
        if ($surface === 'embed') {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'", false);
        } elseif ($surface !== 'api') {
            $headers->set('X-Frame-Options', 'DENY');
        }

        if ($surface === 'api') {
            try {
                $this->audit->record(Request::of($event->getRequest()), $event->getResponse());
            } catch (\Throwable) {
                // The audit never breaks an answer.
            }
        }
    }

    /**
     * @return array<string, mixed>|null null for a route of the application
     */
    private function routeOf(RequestEvent|ResponseEvent|ExceptionEvent $event): ?array
    {
        $route = $event->getRequest()->attributes->get('_partitura');

        return is_array($route) ? $route : null;
    }

    /**
     * The token every form and script of the dashboard sends. An application
     * with no session has nowhere to keep one: there the browser says where
     * the request comes from.
     */
    private function fromOurPage(Request $request, Session $session): bool
    {
        $token = (string) ($request->header('X-CSRF-TOKEN') ?? $request->string('_token'));

        if ($token !== '' && $session->tokenMatches($token)) {
            return true;
        }

        if ($session->available()) {
            return false;
        }

        $site = strtolower((string) $request->header('Sec-Fetch-Site', ''));

        return $site === 'same-origin' || ($site === '' && $request->header('Origin') === $request->getSchemeAndHttpHost());
    }

    private function expired(Request $request): Response
    {
        $message = 'This page was open for too long, or in another session. Reload it and try again.';

        return $request->expectsJson() || $request->isJson()
            ? new JsonResponse(['message' => $message], 419)
            : throw new AccessDeniedHttpException($message);
    }

    /**
     * `max,minutes` for one address, on one route; `api` for the limit all
     * of the API shares, from the options.
     */
    private function tooMany(Request $request, ?string $limit): ?Response
    {
        if ($limit === null) {
            return null;
        }

        $shared = $limit === 'api';
        [$max, $minutes] = array_pad(array_map(intval(...), explode(',', $shared ? trim((string) App::option('api.rate_limit', '120,1')) : $limit, 2)), 2, 1);

        if ($max <= 0) {
            return null;
        }

        $key = 'route:'.($shared ? 'api' : (string) $request->routeName()).':'.$request->ip();

        if (!RateLimiter::tooManyAttempts($key, $max)) {
            RateLimiter::hit($key, max(1, $minutes) * 60);

            return null;
        }

        $seconds = max(1, RateLimiter::availableIn($key));
        $message = 'Too many requests. Try again in '.$seconds.' seconds.';
        $headers = ['Retry-After' => (string) $seconds];

        return $request->expectsJson() || $shared
            ? new JsonResponse(['message' => $message], 429, $headers)
            : new Response($message, 429, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
