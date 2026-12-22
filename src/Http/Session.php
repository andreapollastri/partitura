<?php

declare(strict_types=1);

namespace Partitura\Http;

use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The session of the visitor, as the pages of Partitura use it: who is
 * signed in, what the last page left for this one, and the token a form
 * sends back. Everything is under a key of ours, next to what the
 * application keeps.
 */
final class Session
{
    private const BAG = '_partitura';

    private const FLASH = '_partitura_flash';

    private const TOKEN = '_partitura_token';

    public function __construct(private readonly RequestStack $requests)
    {
    }

    /**
     * Whether the application has sessions at all: one that is an API alone
     * may not.
     */
    public function available(): bool
    {
        return $this->store() !== null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $flashed = $this->flashed();

        // What was left last is the news, also before the next page is opened.
        return $flashed['next'][$key] ?? $flashed['now'][$key] ?? $this->bag()[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->store()?->set(self::BAG, [$key => $value] + $this->bag());
    }

    /**
     * @param string|list<string> $keys
     */
    public function forget(string|array $keys): void
    {
        $this->store()?->set(self::BAG, array_diff_key($this->bag(), array_flip((array) $keys)));
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    /**
     * For the next page only.
     */
    public function flash(string $key, mixed $value): void
    {
        $flashed = $this->flashed();
        $flashed['next'][$key] = $value;
        $this->store()?->set(self::FLASH, $flashed);
    }

    /**
     * A new page: what was left for it is there, what it had is gone.
     */
    public function age(): void
    {
        $flashed = $this->flashed();

        if ($flashed['now'] !== [] || $flashed['next'] !== []) {
            $this->store()?->set(self::FLASH, ['now' => $flashed['next'], 'next' => []]);
        }
    }

    /**
     * What a form sent when it was turned back.
     */
    public function old(string $key, mixed $default = null): mixed
    {
        return ((array) $this->get('_old', []))[$key] ?? $default;
    }

    public function errors(): Errors
    {
        /** @var array<string, string> $errors */
        $errors = (array) $this->get('_errors', []);

        return new Errors($errors);
    }

    public function token(): string
    {
        $store = $this->store();

        if ($store === null) {
            return '';
        }

        $token = $store->get(self::TOKEN);

        if (!is_string($token) || $token === '') {
            $store->set(self::TOKEN, $token = bin2hex(random_bytes(20)));
        }

        return $token;
    }

    public function tokenMatches(string $token): bool
    {
        $kept = $this->store()?->get(self::TOKEN);

        return is_string($kept) && $kept !== '' && hash_equals($kept, $token);
    }

    public function regenerateToken(): void
    {
        $this->store()?->set(self::TOKEN, bin2hex(random_bytes(20)));
    }

    /**
     * A new id with the same content: nobody who had the old one goes on.
     */
    public function regenerate(): bool
    {
        return $this->store()?->migrate(true) ?? false;
    }

    /**
     * The end of the visit to Partitura. What the application keeps in the
     * same session — a user signed in on the site — is not ours to end.
     */
    public function invalidate(): bool
    {
        $store = $this->store();

        foreach ([self::BAG, self::FLASH, self::TOKEN] as $key) {
            $store?->remove($key);
        }

        return $store?->migrate(true) ?? false;
    }

    public function id(): string
    {
        return $this->store()?->getId() ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    private function bag(): array
    {
        $bag = $this->store()?->get(self::BAG);

        return is_array($bag) ? $bag : [];
    }

    /**
     * @return array{now: array<string, mixed>, next: array<string, mixed>}
     */
    private function flashed(): array
    {
        $flashed = $this->store()?->get(self::FLASH);

        return is_array($flashed) && isset($flashed['now'], $flashed['next']) ? $flashed : ['now' => [], 'next' => []];
    }

    private function store(): ?SessionInterface
    {
        try {
            return $this->requests->getSession();
        } catch (SessionNotFoundException) {
            return null;
        }
    }
}
