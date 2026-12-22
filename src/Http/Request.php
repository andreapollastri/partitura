<?php

declare(strict_types=1);

namespace Partitura\Http;

use Partitura\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request as HttpRequest;

/**
 * The request as the pages of Partitura read it: a value comes from the
 * body — a form or JSON — else from the query string, trimmed, and an empty
 * one is null. A controller asks for this class and gets the current one.
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $body = null;

    private function __construct(public readonly HttpRequest $http)
    {
    }

    public static function of(HttpRequest $request): self
    {
        return new self($request);
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $all = $this->body() + $this->http->query->all();

        return $key === null ? $all : ($all[$key] ?? $default);
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        $all = self::clean($this->http->query->all());

        return $key === null ? $all : ($all[$key] ?? $default);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->input($key, $default);
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->body()[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body() + $this->http->query->all());
    }

    public function boolean(string $key, bool $default = false): bool
    {
        return filter_var($this->input($key, $default), \FILTER_VALIDATE_BOOLEAN);
    }

    public function integer(string $key, int $default = 0): int
    {
        return is_scalar($value = $this->input($key, $default)) ? (int) $value : $default;
    }

    public function string(string $key, string $default = ''): string
    {
        return is_scalar($value = $this->input($key, $default)) ? (string) $value : $default;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function array(string $key): array
    {
        return is_array($value = $this->input($key)) ? $value : [];
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = (array) $this->input();

        return array_intersect_key($all, array_flip($keys));
    }

    /**
     * @return UploadedFile|array<array-key, mixed>|null
     */
    public function file(string $key): UploadedFile|array|null
    {
        return $this->http->files->get($key);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->http->headers->get($name, $default);
    }

    public function headers(): HeaderBag
    {
        return $this->http->headers;
    }

    public function bearerToken(): ?string
    {
        $header = (string) $this->http->headers->get('Authorization', '');

        return preg_match('/^Bearer\s+(.+)$/i', $header, $m) === 1 ? trim($m[1]) : null;
    }

    public function ip(): ?string
    {
        return $this->http->getClientIp();
    }

    public function method(): string
    {
        return $this->http->getMethod();
    }

    public function getMethod(): string
    {
        return $this->http->getMethod();
    }

    public function isMethod(string $method): bool
    {
        return $this->http->isMethod($method);
    }

    public function isMethodSafe(): bool
    {
        return $this->http->isMethodSafe();
    }

    public function isJson(): bool
    {
        $type = (string) $this->http->headers->get('Content-Type', '');

        return str_contains($type, '/json') || str_contains($type, '+json');
    }

    /**
     * Whether the client is a script that wants data and not a page.
     */
    public function expectsJson(): bool
    {
        $accepts = $this->http->getAcceptableContentTypes();

        return ($this->http->isXmlHttpRequest() && ($accepts === [] || $accepts[0] === '*/*'))
            || (isset($accepts[0]) && (str_contains($accepts[0], '/json') || str_contains($accepts[0], '+json')));
    }

    /**
     * @return list<string>
     */
    public function getAcceptableContentTypes(): array
    {
        return $this->http->getAcceptableContentTypes();
    }

    public function path(): string
    {
        return trim($this->http->getPathInfo(), '/') ?: '/';
    }

    public function getHost(): string
    {
        return $this->http->getHost();
    }

    public function getSchemeAndHttpHost(): string
    {
        return $this->http->getSchemeAndHttpHost();
    }

    public function getQueryString(): ?string
    {
        return $this->http->getQueryString();
    }

    public function fullUrl(): string
    {
        return $this->http->getUri();
    }

    public function routeName(): ?string
    {
        $route = $this->http->attributes->get('_route');

        return is_string($route) ? $route : null;
    }

    /**
     * A variable of the path.
     */
    public function route(string $variable): mixed
    {
        return $this->http->attributes->get($variable);
    }

    public function routeIs(string ...$patterns): bool
    {
        return $this->routeName() !== null && Str::is($patterns, $this->routeName());
    }

    public function hasSession(): bool
    {
        return $this->http->hasSession();
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }

        if ($this->isJson()) {
            $decoded = json_decode($this->http->getContent(), true);

            return $this->body = self::clean(is_array($decoded) ? $decoded : []);
        }

        return $this->body = $this->http->isMethodSafe() ? [] : self::clean($this->http->request->all());
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function clean(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::clean($value);
            } elseif (is_string($value) && !in_array($key, ['password', 'password_confirmation', 'current_password'], true)) {
                $values[$key] = trim($value) === '' ? null : trim($value);
            }
        }

        return $values;
    }
}
