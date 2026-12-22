<?php

declare(strict_types=1);

namespace Partitura\View;

use Partitura\Http\Errors;
use Partitura\Support\App;

/**
 * Draws a page from the PHP templates of `templates/`.
 *
 * They are plain PHP, as the error page of Symfony is, and not Twig: an API
 * with no Twig installed has the dashboard too, and nothing Partitura draws
 * goes through the Twig of the application, with its globals and its
 * strict variables. A template speaks to this class as `$this`, prints with
 * `$this->e()`, which escapes, and can extend a layout and fill its blocks.
 */
final class Renderer
{
    /** @var array{string, array<string, mixed>}|null */
    private ?array $parent = null;

    /** @var array<string, string> */
    private array $blocks = [];

    /** @var list<string> */
    private array $open = [];

    /** @var array<string, list<string>> */
    private array $stacks = [];

    /** @var array<string, true> */
    private array $drawn = [];

    /**
     * A page with its layout around it.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $level = ob_get_level();

        try {
            [$content, $data] = $this->draw($template, $data);

            while ($this->parent !== null) {
                [$parent, $with] = $this->parent;
                $this->parent = null;
                [$content, $data] = $this->draw($parent, $with + $data);
            }

            // What is pushed after its place was passed — by a partial of the
            // layout — is put there now.
            return preg_replace_callback('/<!--stack:([a-z-]+)-->/', fn (array $m): string => implode('', $this->stacks[$m[1]] ?? []), $content) ?? $content;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    public static function path(string $template): string
    {
        return dirname(__DIR__, 2).'/templates/'.$template.'.html.php';
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{string, array<string, mixed>} what it printed, and the variables it leaves to its layout
     */
    private function draw(string $template, array $data): array
    {
        $scope = function (mixed ...$given): array {
            extract(func_get_arg(1), \EXTR_SKIP);
            unset($given);
            ob_start();
            include func_get_arg(0);

            return [(string) ob_get_clean(), get_defined_vars()];
        };

        return $scope->call($this, self::path($template), $data);
    }

    // ---- what a template calls -------------------------------------------

    /**
     * @param array<string, mixed> $data
     */
    public function extend(string $layout, array $data = []): void
    {
        $this->parent = [$layout, $data];
    }

    /**
     * Another template in this place. The variables of this one go along
     * when they are given as the last argument.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $scope
     */
    public function include(string $template, array $data = [], array $scope = []): string
    {
        return $this->draw($template, $data + $scope)[0];
    }

    public function icon(string $name, string $class = ''): string
    {
        return $this->draw('dashboard/partials/icon', ['name' => $name, 'class' => $class])[0];
    }

    /**
     * A block of the layout, in one line of text.
     */
    public function block(string $name, mixed $value): void
    {
        $this->blocks[$name] ??= $this->e($value);
    }

    public function start(string $name): void
    {
        $this->open[] = $name;
        ob_start();
    }

    public function stop(): void
    {
        $this->blocks[(string) array_pop($this->open)] ??= (string) ob_get_clean();
    }

    /**
     * Where the layout puts a block.
     */
    public function yield(string $name, string $default = ''): string
    {
        return $this->blocks[$name] ?? $this->e($default);
    }

    public function push(string $stack): void
    {
        $this->open[] = $stack;
        ob_start();
    }

    public function endPush(): void
    {
        $this->stacks[(string) array_pop($this->open)][] = (string) ob_get_clean();
    }

    /**
     * Where the layout puts what was pushed: styles, scripts.
     */
    public function stack(string $name): string
    {
        return '<!--stack:'.$name.'-->';
    }

    /**
     * True the first time in a page: for the style and the script of a
     * partial that is on it more than once.
     */
    public function once(string $what): bool
    {
        if (isset($this->drawn[$what])) {
            return false;
        }

        return $this->drawn[$what] = true;
    }

    public function e(mixed $value): string
    {
        if ($value instanceof Html) {
            return (string) $value;
        }

        return htmlspecialchars(is_scalar($value) || $value instanceof \Stringable ? (string) $value : '', \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * For a script of the page: nothing in it can close the tag it is in.
     */
    public function json(mixed $value): string
    {
        return json_encode($value, \JSON_HEX_TAG | \JSON_HEX_APOS | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<array-key, string|bool|null> $classes a class, or class => whether it is there
     */
    public function classes(array $classes): string
    {
        return $this->e(implode(' ', self::kept($classes)));
    }

    /**
     * @param array<array-key, string|bool|null> $styles
     */
    public function styles(array $styles): string
    {
        return $this->e(implode(' ', array_map(static fn (string $style): string => rtrim($style, ';').';', self::kept($styles))));
    }

    /**
     * An attribute with no value — `selected`, `checked`, `disabled` — when it applies.
     */
    public function attribute(string $name, mixed $applies): string
    {
        return $applies ? $name : '';
    }

    /**
     * The field that proves a form was sent from a page of ours.
     */
    public function csrf(): string
    {
        return '<input type="hidden" name="_token" value="'.$this->token().'" autocomplete="off">';
    }

    public function token(): string
    {
        return App::session()->token();
    }

    public function url(string $route, mixed $parameters = [], bool $absolute = true): string
    {
        return App::url($route, $parameters, $absolute);
    }

    /**
     * What a form had when it was turned back.
     */
    /**
     * What is wrong with the form the visitor sent.
     */
    public function errors(): Errors
    {
        return App::session()->errors();
    }

    public function old(string $field, mixed $default = null): mixed
    {
        return App::session()->old($field, $default);
    }

    /**
     * What the page before left for this one.
     */
    public function flash(string $key): mixed
    {
        return App::session()->get($key);
    }

    /**
     * A list with where one is in it: `foreach ($this->loop($users) as $loop => $user)`.
     *
     * @param iterable<mixed>|null $items
     *
     * @return \Generator<Loop, mixed>
     */
    public function loop(?iterable $items): \Generator
    {
        $items = $items === null ? [] : (is_array($items) ? $items : iterator_to_array($items, false));
        $loop = new Loop(0, count($items));

        foreach ($items as $item) {
            $loop->first = $loop->index === 0;
            $loop->last = $loop->index === $loop->count - 1;

            yield $loop => $item;

            ++$loop->index;
        }
    }

    /**
     * @param array<array-key, string|bool|null> $values
     *
     * @return list<string>
     */
    private static function kept(array $values): array
    {
        $kept = [];

        foreach ($values as $key => $value) {
            if (is_int($key)) {
                $kept[] = (string) $value;
            } elseif ($value) {
                $kept[] = $key;
            }
        }

        return array_values(array_filter($kept, static fn (string $value): bool => $value !== ''));
    }
}
