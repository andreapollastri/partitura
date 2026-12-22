<?php

declare(strict_types=1);

namespace Partitura\Http;

use Partitura\Support\App;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class Redirect extends RedirectResponse
{
    public static function to(string $url, int $status = 302): self
    {
        return new self($url, $status);
    }

    public static function route(string $name, mixed $parameters = []): self
    {
        return new self(App::url($name, $parameters));
    }

    /**
     * To the page the request came from — of this site, else to the Board.
     */
    public static function back(): self
    {
        $request = App::request();
        $referer = (string) $request->header('Referer', '');

        return new self($referer !== '' && str_starts_with($referer, $request->getSchemeAndHttpHost().'/')
            ? $referer
            : App::url('partitura.dashboard.index'));
    }

    /**
     * To the sign-in, and here again after it.
     */
    public static function guest(string $url): self
    {
        $request = App::request();

        if ($request->isMethod('GET') && !$request->expectsJson()) {
            App::session()->put('intended', $request->fullUrl());
        }

        return new self($url);
    }

    public static function intended(string $default): self
    {
        $intended = App::session()->pull('intended');

        return new self(is_string($intended) && str_starts_with($intended, App::request()->getSchemeAndHttpHost().'/') ? $intended : $default);
    }

    public function with(string $key, mixed $value): self
    {
        App::session()->flash($key, $value);

        return $this;
    }

    /**
     * @param array<string, string> $errors
     */
    public function withErrors(array $errors): self
    {
        App::session()->flash('_errors', $errors);

        return $this;
    }

    /**
     * @param array<string, mixed>|null $input
     */
    public function withInput(?array $input = null): self
    {
        $input ??= (array) App::request()->input();
        App::session()->flash('_old', array_diff_key($input, array_flip(['password', 'password_confirmation', 'current_password', '_token'])));

        return $this;
    }
}
