<?php

declare(strict_types=1);

namespace Partitura\Service\Symfony;

use Carbon\Carbon;
use Closure;
use Partitura\Service\ConfigService;
use Partitura\Support\App;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Symfony\Component\VarDumper\VarDumper;
use Twig\Template;

/**
 * Keeps what `dump()` and `dd()` print, to be read on the Symfony page:
 * the value as text, the file and line that dumped it, and the request or
 * command it happened in. It stands in front of the handler that was there
 * and hands every value on to it, so a dump still shows where it did.
 */
class DumpRecorder
{
    /** The most that is kept of one dump, in bytes. */
    protected const TEXT = 65536;

    protected static ?\Closure $handler = null;

    /** @var callable|null */
    protected static $previous;

    protected RecordStore $store;

    public function __construct(protected ConfigService $config)
    {
        $this->store = new RecordStore('dumps');
    }

    public function store(): RecordStore
    {
        return $this->store;
    }

    public function recording(): bool
    {
        return $this->config->symfonyViewerRecords('dumps');
    }

    /**
     * Stand in front of the dump handler in place. One closure for the life
     * of the process, whatever kernel is running in it.
     *
     * The bundles set their own when they boot, and the console when a
     * command starts: this is called again after both of them.
     */
    #[AsEventListener(KernelEvents::REQUEST, priority: 4096)]
    #[AsEventListener('console.command', priority: 1000)]
    public static function install(): void
    {
        self::$handler ??= static function (mixed $var, ?string $label = null): mixed {
            self::keep($var, $label);

            if (self::$previous === null) {
                // Nothing was there: let the component choose its own.
                VarDumper::setHandler(null);
            }

            try {
                return self::$previous !== null ? (self::$previous)($var, $label) : VarDumper::dump($var, $label);
            } finally {
                // The first dump is when the component, and DebugBundle,
                // put the handler they really want in place of this one.
                self::stand();
            }
        };

        self::stand();
    }

    protected static function stand(): void
    {
        $previous = VarDumper::setHandler(self::$handler);

        if ($previous !== self::$handler) {
            self::$previous = $previous;
        }
    }

    /**
     * Who takes the dumps before any handler sees them, when someone does.
     * Laravel Herd, while its Dumps window is watching, puts a class of
     * its own in the place of the component's: `dump()` then goes to that
     * window, and a handler set here is never called.
     */
    public static function takenBy(): ?string
    {
        try {
            $class = (new \ReflectionClass(VarDumper::class))->getName();
        } catch (\Throwable) {
            return null;
        }

        if ($class === 'Symfony\\Component\\VarDumper\\VarDumper') {
            return null;
        }

        return str_starts_with($class, 'Herd\\') ? 'Laravel Herd' : $class;
    }

    /**
     * Never throws: a dump that cannot be kept is still shown.
     */
    protected static function keep(mixed $var, ?string $label): void
    {
        try {
            if (!App::booted()) {
                return;
            }

            $recorder = App::get(self::class);

            if ($recorder->recording()) {
                $recorder->record($var, $label, debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS, 30));
            }
        } catch (\Throwable) {
        }
    }

    /**
     * @param list<array<string, mixed>> $trace
     */
    public function record(mixed $var, ?string $label, array $trace = []): void
    {
        $cloner = new VarCloner();
        $cloner->setMaxItems(500);
        $cloner->setMaxString(4000);

        $dumper = new CliDumper();
        $dumper->setColors(false);

        $text = rtrim((string) $dumper->dump($cloner->cloneVar($var), true));
        [$file, $line] = $this->source($trace);

        $this->store->put([
            'at' => Carbon::now()->toAtomString(),
            'label' => $label !== null && $label !== '' ? mb_substr($label, 0, 200) : null,
            'file' => $file,
            'line' => $line,
            'context' => RunContext::describe(),
            'text' => substr($text, 0, self::TEXT),
            'cut' => strlen($text) > self::TEXT,
        ]);
    }

    /**
     * Where the dump was written: the first file of the trace that is not
     * a package's — `dump()` and `dd()` live under `vendor/` — as a path of
     * the project. A `{% dump %}` runs in the class Twig compiled the
     * template to, which knows the template and its lines.
     *
     * @param list<array<string, mixed>> $trace
     *
     * @return array{0: string|null, 1: int|null}
     */
    protected function source(array $trace): array
    {
        $vendor = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;

        foreach ($trace as $position => $frame) {
            $line = $trace[$position - 1]['line'] ?? null;

            if (($frame['object'] ?? null) instanceof Template) {
                return $this->template($frame['object'], is_int($line) ? $line : 0);
            }

            $file = $frame['file'] ?? null;

            // The frame after a file under the cache is the template itself.
            if (!is_string($file) || $file === __FILE__ || str_contains($file, $vendor) || str_starts_with($file, App::cachePath())) {
                continue;
            }

            return [$this->relative($file), is_int($frame['line'] ?? null) ? $frame['line'] : null];
        }

        return [null, null];
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    protected function template(Template $template, int $compiled): array
    {
        $source = $template->getSourceContext();
        $path = $source->getPath();

        // The lines of the compiled class that start one of the template.
        foreach ($template->getDebugInfo() as $starts => $line) {
            if ($starts <= $compiled) {
                return [$path !== '' ? $this->relative($path) : $source->getName(), (int) $line];
            }
        }

        return [$path !== '' ? $this->relative($path) : $source->getName(), null];
    }

    protected function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', App::path()), '/').'/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
