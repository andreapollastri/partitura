<?php

declare(strict_types=1);

namespace Partitura\Service;

use Composer\InstalledVersions;
use Partitura\Support\ForgetsBetweenRequests;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Symfony AI Mate, which brings the skills of Partitura to the agents.
 *
 * Mate finds the packages that say they have something for an agent —
 * `extra.ai-mate` in their composer.json — and installs their skills into
 * `.agents/skills/`, with a link from `.claude/skills/`, and their
 * instructions into `mate/AGENT_INSTRUCTIONS.md`, which `AGENTS.md` points
 * at. What it installed, and what the project turned off or made its own,
 * is in `mate/extensions.php`. Partitura asks Mate to do that work and
 * reads that file; it never writes in those folders itself.
 */
class MateService implements ResetInterface
{
    use ForgetsBetweenRequests;

    public const PACKAGE = 'symfony/ai-mate';

    public const OWN_PACKAGE = 'andreapollastri/partitura';

    /** What Mate puts before the name of every skill it installs. */
    public const PREFIX = 'mate-';

    public const BINARY = 'vendor/bin/mate';

    /** @var array<string, mixed>|null */
    private ?array $state = null;

    public function __construct(
        protected ConfigService $config,
    ) {
    }

    public function installed(): bool
    {
        return is_file($this->root().'/'.self::BINARY);
    }

    public function version(): ?string
    {
        return InstalledVersions::isInstalled(self::PACKAGE) ? InstalledVersions::getPrettyVersion(self::PACKAGE) : null;
    }

    /**
     * Whether `mate init` was run here.
     */
    public function initialized(): bool
    {
        return is_file($this->root().'/mate/extensions.php');
    }

    /**
     * How an agent runs Mate in this project: `vendor/bin/mate`, or the
     * wrapper `mate init` was told (`ddev exec vendor/bin/mate`).
     */
    public function invocation(): string
    {
        $file = $this->root().'/mate/config.php';
        $config = is_file($file) ? (string) file_get_contents($file) : '';

        return preg_match('/^(?!\s*(?:\/\/|#|\*)).*[\'"]mate\.invocation[\'"]\s*,\s*([\'"])(.+?)\1/m', $config, $match) === 1
            ? trim($match[2])
            : self::BINARY;
    }

    /**
     * The skills Partitura ships, by the name an agent knows them under.
     *
     * @return list<string>
     */
    public function skillNames(): array
    {
        return array_map(
            static fn (string $file): string => self::PREFIX.basename(dirname($file)),
            glob(self::skillsDirectory().'/*/SKILL.md') ?: [],
        );
    }

    public static function skillsDirectory(): string
    {
        return dirname(__DIR__, 2).'/skills';
    }

    /**
     * What `mate/extensions.php` says of one package.
     *
     * @return array<string, mixed>
     */
    public function stateOf(string $package): array
    {
        if ($this->state === null) {
            $file = $this->root().'/mate/extensions.php';

            try {
                // Written a moment ago by the command below, maybe.
                function_exists('opcache_invalidate') && @opcache_invalidate($file, true);
                $state = is_file($file) ? require $file : [];
            } catch (\Throwable) {
                $state = [];
            }

            $this->state = is_array($state) ? $state : [];
        }

        return is_array($this->state[$package] ?? null) ? $this->state[$package] : [];
    }

    /**
     * Whether the agents have the skills as Partitura wrote them, and which
     * ones the project turned off or wrote its own version of.
     *
     * @return array{installed: bool, initialized: bool, enabled: bool, missing: list<string>, stale: list<string>, disabled: list<string>, overridden: list<string>, ok: bool}
     */
    public function check(): array
    {
        $state = $this->stateOf(self::OWN_PACKAGE);
        $skills = is_array($state['skills'] ?? null) ? $state['skills'] : [];
        $found = ['missing' => [], 'stale' => [], 'disabled' => [], 'overridden' => []];

        foreach (glob(self::skillsDirectory().'/*/SKILL.md') ?: [] as $file) {
            $name = basename(dirname($file));
            $kept = is_array($skills[$name] ?? null) ? $skills[$name] : [];

            if (($kept['enabled'] ?? true) === false) {
                $found['disabled'][] = self::PREFIX.$name;

                continue;
            }

            if (($kept['mode'] ?? 'managed') === 'override') {
                $found['overridden'][] = self::PREFIX.$name;
            }

            $copy = $this->root().'/.agents/skills/'.self::PREFIX.$name.'/SKILL.md';

            if (!is_file($copy)) {
                $found['missing'][] = self::PREFIX.$name;
            } elseif (($kept['mode'] ?? 'managed') !== 'override' && !$this->sameSkill((string) file_get_contents($file), (string) file_get_contents($copy))) {
                $found['stale'][] = self::PREFIX.$name;
            }
        }

        $enabled = ($state['enabled'] ?? true) !== false;

        return [
            'installed' => $this->installed(),
            'initialized' => $this->initialized(),
            'enabled' => $enabled,
        ] + $found + [
            'ok' => $this->initialized() && $enabled && $found['missing'] === [] && $found['stale'] === [],
        ];
    }

    /**
     * Whether a copy says what its source says: Mate writes its own name
     * and its command into the copy.
     */
    public function sameSkill(string $source, string $copy): bool
    {
        $plain = fn (string $text): string => trim((string) preg_replace(
            '/^name:.*$/m',
            '',
            str_replace('##MATE_INVOCATION##', $this->invocation(), str_replace("\r\n", "\n", $text)),
            1,
        ));

        return $plain($source) === $plain($copy);
    }

    /**
     * The first time in a project: the files of Mate, then the skills and
     * the instructions of every package that has some.
     *
     * @return array{ok: bool, output: string}
     */
    public function initialize(): array
    {
        if (!$this->initialized()) {
            $init = $this->run(['init', '--no-interaction']);

            if (!$init['ok']) {
                return $init;
            }
        }

        return $this->discover();
    }

    /**
     * What Composer does by itself after an install or an update, in a
     * project with the recipe of Mate.
     *
     * @return array{ok: bool, output: string}
     */
    public function discover(): array
    {
        return $this->run(['discover', '--no-interaction']);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{ok: bool, output: string}
     */
    protected function run(array $arguments): array
    {
        $this->state = null;

        if (!$this->installed()) {
            return ['ok' => false, 'output' => 'Mate is not installed: composer require --dev '.self::PACKAGE];
        }

        $process = new Process(
            [(new PhpExecutableFinder())->find(false) ?: 'php', $this->root().'/'.self::BINARY, ...$arguments],
            $this->root(),
            ['NO_COLOR' => '1'],
            null,
            120,
        );

        try {
            $process->run();
        } catch (ExceptionInterface $exception) {
            return ['ok' => false, 'output' => $exception->getMessage()];
        }

        return ['ok' => $process->isSuccessful(), 'output' => trim($process->getOutput()."\n".$process->getErrorOutput())];
    }

    protected function root(): string
    {
        return rtrim(str_replace('\\', '/', $this->config->projectRoot()), '/');
    }
}
