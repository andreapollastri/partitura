<?php

declare(strict_types=1);

namespace Partitura\Service;

use Carbon\Carbon;
use Composer\Semver\Constraint\ConstraintInterface;
use Composer\Semver\VersionParser;
use Partitura\Service\Stack\VersionPins;
use Partitura\Service\Upgrade\DatabaseScanner;
use Partitura\Service\Upgrade\PackagistClient;
use Partitura\Service\Upgrade\PhpScanner;
use Partitura\Service\Upgrade\SymfonyScanner;
use Partitura\Support\App;
use Partitura\Support\AtomicFile;
use Partitura\Support\ComposerFiles;
use Partitura\Support\ForgetsBetweenRequests;
use Partitura\Support\SupportPolicy;
use Symfony\Contracts\Service\ResetInterface;

/**
 * How ready the project is to move to another Symfony, another PHP, or
 * another database — and what stands in the way.
 *
 * The lock says what is installed and what each package requires; Packagist
 * says which release of a package supports the target; the code and the
 * files around it say what depends on the version of today. Every finding
 * gets a level (`blocker`, `high`, `medium`, `low`, `info`) so the upgrade
 * skills can report the criticalities before a line is changed.
 *
 * This is a readiness check, not a resolver: Composer has the last word,
 * and the report names the dry run that asks it.
 */
class UpgradeService implements ResetInterface
{
    use ForgetsBetweenRequests;

    public const LEVELS = ['blocker', 'high', 'medium', 'low', 'info'];

    /**
     * The `symfony/*` packages with a version of their own. All the others
     * are the components of the framework, and move with it.
     */
    private const INDEPENDENT = '#^symfony/(?:ai-.+|mcp-.+|ux-.+|polyfill(?:-.+)?|(?:.+-)?contracts|.+-pack|.+-meta|flex|maker-bundle|monolog-bundle|webpack-encore-bundle|stimulus-bundle|mercure(?:-bundle)?|panther|acl-bundle|security-acl|swiftmailer-bundle|requirements-checker|thanks|lts|deepclone|models-dev|reprise)$#';

    /**
     * Components that stop before a version: where, and what comes after.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const REMOVED = [
        'symfony/security-guard' => ['6.0', 'Authenticators of symfony/security-http take its place.'],
        'symfony/inflector' => ['6.0', 'EnglishInflector is in symfony/string.'],
        'symfony/nexmo-notifier' => ['6.0', 'Move to symfony/vonage-notifier.'],
        'symfony/proxy-manager-bridge' => ['7.0', 'Remove it: lazy services need no package.'],
        'symfony/templating' => ['7.0', 'Move the templates to Twig.'],
        'symfony/oh-my-smtp-mailer' => ['7.0', 'Move to symfony/mail-pace-mailer.'],
        'symfony/sendinblue-mailer' => ['7.0', 'Move to symfony/brevo-mailer.'],
        'symfony/sendinblue-notifier' => ['7.0', 'Move to symfony/brevo-notifier.'],
        'symfony/gitter-notifier' => ['7.2', 'Remove it: Gitter is closed.'],
        'symfony/sms77-notifier' => ['8.0', 'Move to symfony/sevenio-notifier.'],
    ];

    protected VersionParser $parser;

    /**
     * @var array<string, mixed>
     */
    protected array $constraintCache = [];

    public function __construct(
        protected ConfigService $config,
        protected ProjectStackService $stack,
        protected PackagistClient $packagist,
        protected VersionPins $pins,
        protected DatabaseScanner $databaseScanner,
        protected PhpScanner $phpScanner,
        protected SymfonyScanner $symfonyScanner,
    ) {
        $this->parser = new VersionParser();
    }

    /**
     * @param array{symfony?: string|null, php?: string|null, php_from?: string|null, db?: string|null, db_from?: string|null} $targets
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException
     */
    public function check(array $targets, bool $offline = false): array
    {
        $symfonyTarget = $this->symfonyTarget($targets['symfony'] ?? null);
        $phpTarget = $this->minor($targets['php'] ?? null);
        $dbTarget = $this->database($targets['db'] ?? null);

        if ($symfonyTarget === null && $phpTarget === null && $dbTarget === null) {
            throw new \InvalidArgumentException('Name a target: --symfony='.SupportPolicy::latest('symfony').', --php=8.4, or --db=pgsql:17.');
        }

        $composer = $this->stack->composer();
        $root = $this->stack->root();

        if (!$composer->hasLock() && ($symfonyTarget !== null || $phpTarget !== null)) {
            throw new \InvalidArgumentException('composer.lock is missing: run composer install first, the check reads what is installed.');
        }

        $current = $this->current($composer, $this->minor($targets['php_from'] ?? null), $targets['db_from'] ?? null, $dbTarget !== null);
        $warnings = [];
        $criticalities = [];
        $result = [
            'current' => $current,
            'target' => [
                'symfony' => $symfonyTarget,
                'php' => $phpTarget,
                'database' => $dbTarget,
            ],
            'offline' => $offline,
        ];

        // The PHP every target is measured on: the one asked, else the project's.
        $php = $phpTarget ?? $current['php']['project'];

        if ($symfonyTarget !== null) {
            $result['symfony'] = $this->symfony($composer, $root, $current, $symfonyTarget, $php, $phpTarget !== null, $offline, $warnings);
            $criticalities = array_merge($criticalities, $result['symfony']['criticalities']);
            unset($result['symfony']['criticalities']);
        }

        if ($phpTarget !== null) {
            $result['php'] = $this->php($composer, $root, $current, $phpTarget, $symfonyTarget ?? $current['symfony']['minor'], $offline, $warnings);
            $criticalities = array_merge($criticalities, $result['php']['criticalities']);
            unset($result['php']['criticalities']);
        }

        if ($dbTarget !== null) {
            $result['database'] = $this->databaseCheck($root, $current, $dbTarget);
            $criticalities = array_merge($criticalities, $result['database']['criticalities']);
            unset($result['database']['criticalities']);
        }

        $order = array_flip(self::LEVELS);
        usort($criticalities, static fn (array $a, array $b): int => ($order[$a['level']] ?? 9) <=> ($order[$b['level']] ?? 9));

        $counts = array_fill_keys(self::LEVELS, 0);

        foreach ($criticalities as $item) {
            $counts[$item['level']] = ($counts[$item['level']] ?? 0) + 1;
        }

        $result['criticalities'] = $criticalities;
        $result['counts'] = $counts;
        $result['verdict'] = $counts['blocker'] > 0 ? 'blocked' : ($counts['high'] > 0 ? 'attention' : 'ready');
        $result['warnings'] = array_values(array_unique($warnings));

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    protected function current(ComposerFiles $composer, ?string $phpFrom, ?string $dbFrom, bool $withDatabase): array
    {
        $symfony = $composer->symfonyVersion() ?? ltrim(App::symfonyVersion(), 'v');
        $running = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        [$project, $source] = $this->projectPhp($composer, $phpFrom, $running);
        $database = null;

        if ($withDatabase) {
            $override = $this->database($dbFrom);
            $facts = $this->stack->database(true);
            $database = [
                'engine' => $override['engine'] ?? ($facts['engine'] ?? null),
                'version' => $override['version'] ?? ($facts['version'] ?? null),
                'connection' => $facts['default'],
                'reachable' => $facts['reachable'],
                'from_option' => $override !== null,
            ];
        }

        return [
            'symfony' => ['version' => $symfony, 'minor' => SupportPolicy::cycle('symfony', $symfony), 'require' => $composer->symfonyRequire()],
            'php' => ['running' => PHP_VERSION, 'minor' => $running, 'project' => $project, 'source' => $source, 'constraint' => $composer->phpConstraint(), 'platform' => $composer->platformPhp()],
            'database' => $database,
        ];
    }

    /**
     * The PHP the project is on: the one named, else the platform Composer
     * resolves for, else the floor of `require.php` — the oldest PHP its
     * environments may run — else the one running this check.
     *
     * @return array{0: string, 1: string}
     */
    protected function projectPhp(ComposerFiles $composer, ?string $named, string $running): array
    {
        if ($named !== null) {
            return [$named, 'option'];
        }

        $platform = SupportPolicy::cycle('php', $composer->platformPhp());

        if ($platform !== null) {
            return [$platform, 'platform'];
        }

        $constraint = $composer->phpConstraint();

        if ($constraint !== null) {
            try {
                $floor = $this->parser->parseConstraints($constraint)->getLowerBound()->getVersion();

                if (preg_match('/^(\d+)\.(\d+)/', $floor, $m) === 1 && (int) $m[1] > 0) {
                    return [$m[1].'.'.$m[2], 'constraint'];
                }
            } catch (\Throwable) {
                // an unreadable constraint falls back to the running PHP
            }
        }

        return [$running, 'running'];
    }

    /**
     * @param array<string, mixed> $current
     * @param list<string> $warnings
     *
     * @return array<string, mixed>
     */
    protected function symfony(ComposerFiles $composer, string $root, array $current, string $target, string $php, bool $phpChanges, bool $offline, array &$warnings): array
    {
        // A branch install (`8.3.x-dev`, `dev-main`) has no minor to trust:
        // the framework that runs does.
        $from = (string) ($current['symfony']['minor'] ?? SupportPolicy::cycle('symfony', App::symfonyVersion()));

        if ($from === '') {
            throw new \InvalidArgumentException('The installed Symfony ('.$current['symfony']['version'].') is not a tagged release: install one, then check again.');
        }

        if (version_compare($target, $from, '<=')) {
            throw new \InvalidArgumentException('The project is on Symfony '.$current['symfony']['version'].': name a version newer than '.$from.'.'.(version_compare($target, $from, '==') ? ' The patches of '.$from.' come with composer update "symfony/*".' : ''));
        }

        $criticalities = [];
        $steps = $this->symfonySteps($from, $target);
        $majors = array_values(array_filter($steps, static fn (array $step): bool => $step['kind'] === 'major'));
        $support = SupportPolicy::status('symfony', $target);
        $range = SupportPolicy::symfonyPhpRange($target);

        if ($support['state'] === 'eol') {
            $criticalities[] = $this->item('blocker', 'symfony', 'Symfony '.$target.' is past its end of life ('.$support['security_until'].').', 'Choose Symfony '.$this->symfonyChoices($from).'.');
        } elseif ($support['state'] === 'unknown') {
            $criticalities[] = $this->item('medium', 'symfony', 'Symfony '.$target.' is newer than the support table of this Partitura ('.SupportPolicy::CHECKED.'): its PHP and its end of life are not known here.', 'Read https://symfony.com/releases/'.$target.'.');
        } elseif ($support['ending']) {
            $criticalities[] = $this->item('medium', 'symfony', 'Symfony '.$target.' receives fixes only until '.$support['security_until'].'.', 'Consider Symfony '.$this->symfonyChoices($from).'.');
        } elseif (!$support['lts']) {
            $lts = SupportPolicy::currentLts();
            $criticalities[] = $this->item('info', 'symfony', 'Symfony '.$target.' is a standard release, with fixes until '.$support['security_until'].': the next minors are to be followed, one every six months.', $lts !== null && version_compare($lts, $from, '>=') ? 'A project that cannot follow them stays on '.$lts.' LTS.' : null);
        }

        if ($range !== null && version_compare($php, $range[0], '<')) {
            $running = (string) $current['php']['minor'];

            if (!$phpChanges && $current['php']['source'] === 'constraint' && version_compare($running, $range[0], '>=')) {
                // The floor allows an old PHP; the machine that checks runs a newer one.
                $criticalities[] = $this->item('high', 'php', 'Symfony '.$target.' needs PHP '.$range[0].' or newer; composer.json still allows PHP '.$php.' ('.$current['php']['constraint'].').', 'Raise require.php to >='.$range[0].' and make sure every server, CI job, and image runs PHP '.$range[0].'+ (partitura:upgrade-check --php='.$range[0].' lists the pins).');
            } else {
                $criticalities[] = $this->item('blocker', 'php', 'Symfony '.$target.' needs PHP '.$range[0].' or newer; the project '.($phpChanges ? 'targets' : 'is on').' PHP '.$php.'.', 'Upgrade PHP first: /mate-partitura-php-upgrade to '.$range[0].' or later, then this.');
            }
        }

        if (count($steps) > 1) {
            $criticalities[] = $this->item('medium', 'symfony', 'The move goes in '.count($steps).' steps: '.implode(' → ', array_merge([$from], array_column($steps, 'to'))).'.', 'One step at a time, with the suite green, no deprecation left, and a commit between each.');
        }

        $deprecations = $this->containerDeprecations($root);

        if ($majors !== []) {
            $criticalities = array_merge($criticalities, $this->deprecationItems($composer, (string) $majors[0]['from'], $deprecations));
        }

        $components = $this->symfonyComponents($composer, $target);
        $criticalities = array_merge($criticalities, $this->componentItems($composer, $components, $target));

        // Releases are looked for on the PHP the target needs at least: a
        // project on 8.2 moving to Symfony 8 moves to PHP 8.4 with it.
        $searchPhp = !$phpChanges && $range !== null && version_compare($php, $range[0], '<') ? $range[0] : $php;
        $dependencies = $this->symfonyDependencies($composer, $target, $searchPhp, $offline, $warnings);

        foreach ($dependencies as $dependency) {
            $level = match ($dependency['verdict']) {
                'blocker' => $dependency['dev'] ? 'high' : 'blocker',
                'abandoned' => 'high',
                'private', 'unknown' => 'medium',
                'bump' => 'medium',
                'update' => 'low',
                default => null,
            };

            if ($level !== null) {
                $criticalities[] = $this->item($level, 'dependency', $dependency['name'].': '.$dependency['reason'], $dependency['action']);
            }
        }

        $code = $this->symfonyScanner->scan($root, $from, $target);

        foreach ($code['findings'] as $finding) {
            $criticalities[] = $this->item($finding['level'], 'code', $finding['title'].' — '.$finding['count'].' place(s).', $finding['fix']);
        }

        $rector = $this->rector($composer, $root);

        if ($majors !== [] && !$rector['installed']) {
            $criticalities[] = $this->item('info', 'code', 'Rector is not installed: it rewrites most of what a major changes.', 'composer require --dev rector/rector, then the configuration of the report.');
        }

        $pins = $this->pins->scan($root, ['symfony']);

        foreach ($pins as $pin) {
            // composer.json has its own line above.
            if ($pin['file'] !== 'composer.json' && !$this->allows([$pin['value']], $target.'.*')) {
                $criticalities[] = $this->item('medium', 'pin', $pin['file'].':'.$pin['line'].' holds Symfony to '.$pin['value'].'.', 'Change it to '.$target.'.* in the same change.');
            }
        }

        $counts = array_count_values(array_column($dependencies, 'verdict'));

        return [
            'from' => $current['symfony']['version'],
            'to' => $target,
            'steps' => $steps,
            'support' => $support,
            'php_range' => $range,
            'components' => $components,
            'dependencies' => array_values(array_filter($dependencies, static fn (array $d): bool => $d['verdict'] !== 'agnostic')),
            'agnostic' => $counts['agnostic'] ?? 0,
            'summary' => $counts,
            'deprecations' => $deprecations,
            'code' => $code,
            'rector' => $rector,
            'pins' => $pins,
            'commands' => $this->symfonyCommands($composer, $components, $dependencies, $target),
            'criticalities' => $criticalities,
        ];
    }

    /**
     * The way there: to the last minor of the branch first — the one that
     * says what the next major removes — then one major at a time, each time
     * to its last minor or to the target.
     *
     * @return list<array{from: string, to: string, kind: string, php: array{0: string, 1: string|null}|null, guide: string, guides: list<string>}>
     */
    protected function symfonySteps(string $from, string $target): array
    {
        [$major, $minor] = array_map('intval', explode('.', $from));
        [$targetMajor, $targetMinor] = array_map('intval', explode('.', $target));
        $steps = [];
        $at = $from;

        $add = static function (int $toMajor, int $toMinor, int $first) use (&$steps, &$at): void {
            $to = $toMajor.'.'.$toMinor;
            $guides = [];

            for ($crossed = $first; $crossed <= $toMinor; ++$crossed) {
                $guides[] = 'https://github.com/symfony/symfony/blob/'.$toMajor.'.'.$crossed.'/UPGRADE-'.$toMajor.'.'.$crossed.'.md';
            }

            $steps[] = [
                'from' => $at,
                'to' => $to,
                'kind' => $first === 0 ? 'major' : 'minor',
                'php' => SupportPolicy::symfonyPhpRange($to),
                'guide' => 'https://symfony.com/doc/'.$to.'/setup/upgrade_'.($first === 0 ? 'major' : 'minor').'.html',
                'guides' => $guides,
            ];
            $at = $to;
        };

        // The last minor of a branch is always X.4.
        $last = $major === $targetMajor ? $targetMinor : 4;

        if ($minor < $last) {
            $add($major, $last, $minor + 1);
        }

        for ($next = $major + 1; $next <= $targetMajor; ++$next) {
            $add($next, $next === $targetMajor ? $targetMinor : 4, 0);
        }

        return $steps;
    }

    /**
     * The releases worth moving to from here: the newest, and the one with
     * long-term support.
     */
    protected function symfonyChoices(string $from): string
    {
        $choices = [(string) SupportPolicy::latest('symfony')];
        $lts = SupportPolicy::currentLts();

        if ($lts !== null && version_compare($lts, $from, '>')) {
            $choices[] = $lts.' LTS';
        }

        return implode(', or ', $choices);
    }

    /**
     * What the container of the development environment said was deprecated
     * the last time it was built. Null when it has not been.
     *
     * @return array{count: int, messages: list<string>}|null
     */
    protected function containerDeprecations(string $root): ?array
    {
        $logs = glob($root.'/var/cache/dev/*Deprecations.log') ?: [];

        if ($logs === [] || filesize($logs[0]) > 8 * 1024 * 1024) {
            return null;
        }

        $entries = @unserialize((string) file_get_contents($logs[0]), ['allowed_classes' => false]);

        if (!is_array($entries)) {
            return null;
        }

        $messages = [];

        foreach ($entries as $entry) {
            if (is_array($entry) && is_string($entry['message'] ?? null)) {
                $messages[mb_substr(trim($entry['message']), 0, 300)] = true;
            }
        }

        return ['count' => count($messages), 'messages' => array_slice(array_keys($messages), 0, 50)];
    }

    /**
     * @param array{count: int, messages: list<string>}|null $deprecations
     *
     * @return list<array{level: string, area: string, message: string, hint: string|null}>
     */
    protected function deprecationItems(ComposerFiles $composer, string $last, ?array $deprecations): array
    {
        $phpunit = $composer->version('phpunit/phpunit');
        $suite = $phpunit === null || version_compare($phpunit, '10.0', '<') || $composer->package('symfony/phpunit-bridge') !== null && version_compare($phpunit, '11.0', '<')
            ? 'the suite with SYMFONY_DEPRECATIONS_HELPER="max[total]=0" (symfony/phpunit-bridge)'
            : 'the suite with --display-deprecations';

        $items = [$this->item('info', 'deprecations', 'What Symfony '.$last.' calls deprecated is what the next major removes.', 'Empty the list on '.$last.' first: php bin/console debug:container --deprecations, '.$suite.', and the deprecations in the log of the application.')];

        if ($deprecations !== null && $deprecations['count'] > 0) {
            $items[] = $this->item('medium', 'deprecations', 'The container of the dev environment reports '.$deprecations['count'].' deprecation'.($deprecations['count'] === 1 ? '' : 's').'.', 'php bin/console debug:container --deprecations lists them, with the package each comes from.');
        }

        return $items;
    }

    /**
     * Whether a package is a component of the framework, versioned with it.
     */
    public static function isSymfonyComponent(string $name): bool
    {
        $name = strtolower($name);

        return str_starts_with($name, 'symfony/') && preg_match(self::INDEPENDENT, $name) !== 1;
    }

    /**
     * The components composer.json asks for, against the target.
     *
     * @return array{count: int, require: string|null, require_allows: bool|null, to_change: list<array{name: string, constraint: string, dev: bool}>, removed: list<array{name: string, since: string, instead: string, direct: bool}>}
     */
    protected function symfonyComponents(ComposerFiles $composer, string $target): array
    {
        $count = 0;
        $change = [];
        $removed = [];
        $direct = $composer->direct();

        foreach (self::REMOVED as $name => [$since, $instead]) {
            if (version_compare($target, $since, '>=') && (isset($direct[$name]) || $composer->package($name) !== null)) {
                $removed[] = ['name' => $name, 'since' => $since, 'instead' => $instead, 'direct' => isset($direct[$name])];
            }
        }

        foreach ($direct as $name => $package) {
            if (!self::isSymfonyComponent($name)) {
                continue;
            }

            ++$count;
            $installed = SupportPolicy::cycle('symfony', $composer->version($name));

            // PHPUnit Bridge is often ahead of the rest: nothing to change there.
            if ($installed !== null && version_compare($installed, $target, '>=')) {
                continue;
            }

            if (!in_array($name, array_column($removed, 'name'), true) && !$this->allows([$package['constraint']], $target.'.*')) {
                $change[] = ['name' => $name, 'constraint' => $package['constraint'], 'dev' => $package['dev']];
            }
        }

        $require = $composer->symfonyRequire();

        return [
            'count' => $count,
            'require' => $require,
            'require_allows' => $require !== null ? $this->allows([$require], $target.'.*') : null,
            'to_change' => $change,
            'removed' => $removed,
        ];
    }

    /**
     * @param array<string, mixed> $components
     *
     * @return list<array{level: string, area: string, message: string, hint: string|null}>
     */
    protected function componentItems(ComposerFiles $composer, array $components, string $target): array
    {
        $items = [];

        if ($components['require_allows'] === false) {
            $items[] = $this->item('high', 'composer', 'composer.json holds every symfony/* package to '.$components['require'].' (extra.symfony.require).', 'composer config extra.symfony.require "'.$target.'.*"');
        } elseif ($components['require'] === null && $composer->package('symfony/flex') !== null) {
            $items[] = $this->item('low', 'composer', 'extra.symfony.require is not set: the components may end up on different minors.', 'composer config extra.symfony.require "'.$target.'.*"');
        }

        foreach ($components['removed'] as $package) {
            $items[] = $this->item($package['direct'] ? 'high' : 'medium', 'composer', $package['name'].' has no release for Symfony '.$package['since'].' and later.', $package['instead']);
        }

        if ($components['to_change'] !== []) {
            $names = array_column($components['to_change'], 'name');
            $items[] = $this->item('low', 'composer', count($names).' of the '.$components['count'].' Symfony components in composer.json exclude '.$target.': '.implode(', ', array_slice($names, 0, 6)).(count($names) > 6 ? ', …' : '').'.', 'Write "'.$target.'.*" for all of them, then composer update "symfony/*" --with-all-dependencies.');
        }

        return $items;
    }

    /**
     * What to run to ask Composer. The components refuse to be on two
     * branches, so composer.json is written whole — development packages too —
     * before the dry run: nothing is installed until it passes.
     *
     * @param array<string, mixed> $components
     * @param list<array<string, mixed>> $dependencies
     *
     * @return list<string>
     */
    protected function symfonyCommands(ComposerFiles $composer, array $components, array $dependencies, string $target): array
    {
        $require = [[], []];
        $update = ['"symfony/*"'];

        foreach ($components['to_change'] as $package) {
            $require[(int) $package['dev']][] = $package['name'].':'.$target.'.*';
        }

        foreach ($dependencies as $dependency) {
            if ($dependency['verdict'] === 'bump' && $dependency['candidate'] !== null) {
                $require[(int) $dependency['dev']][] = $dependency['name'].':^'.$this->caret($dependency['candidate']);
            }

            if (in_array($dependency['verdict'], ['bump', 'update'], true) && !str_starts_with((string) $dependency['name'], 'symfony/')) {
                $update[] = $dependency['name'];
            }
        }

        $carrier = 'symfony/framework-bundle';

        foreach (['symfony/framework-bundle', 'symfony/http-kernel', 'symfony/console'] as $name) {
            if ($composer->package($name) !== null) {
                $carrier = $name;
                break;
            }
        }

        $quote = static fn (array $packages): string => implode(' ', array_map(static fn (string $package): string => str_contains($package, '*') ? '"'.$package.'"' : $package, $packages));

        return array_values(array_filter([
            'composer why-not '.$carrier.' '.$target.'.0',
            $components['require_allows'] === false ? 'composer config extra.symfony.require "'.$target.'.*"' : null,
            $require[0] !== [] ? 'composer require --no-update '.$quote($require[0]) : null,
            $require[1] !== [] ? 'composer require --dev --no-update '.$quote($require[1]) : null,
            'composer update '.implode(' ', $update).' --with-all-dependencies --dry-run',
            // Flex: the files the recipes changed since they were installed.
            $composer->package('symfony/flex') !== null ? 'composer recipes:update' : null,
        ]));
    }

    /**
     * Whether Rector is there, and the sets that carry this upgrade. The
     * Symfony set follows the version installed, so it runs once on the
     * last minor and again after each step.
     *
     * @return array{installed: bool, version: string|null, configured: bool, sets: list<string>, command: string}
     */
    protected function rector(ComposerFiles $composer, string $root): array
    {
        $sets = ['symfony: true'];

        foreach (['doctrine/orm' => 'doctrine: true', 'twig/twig' => 'twig: true', 'phpunit/phpunit' => 'phpunit: true'] as $package => $set) {
            if ($composer->package($package) !== null) {
                $sets[] = $set;
            }
        }

        return [
            'installed' => $composer->package('rector/rector') !== null,
            'version' => $composer->version('rector/rector'),
            'configured' => is_file($root.'/rector.php'),
            'sets' => [
                'withComposerBased('.implode(', ', $sets).')',
                'withAttributesSets('.implode(', ', array_values(array_filter($sets, static fn (string $set): bool => $set !== 'twig: true'))).')',
                "withSymfonyContainerXml(__DIR__.'/var/cache/dev/App_KernelDevDebugContainer.xml')",
            ],
            'command' => 'vendor/bin/rector process --dry-run',
        ];
    }

    /**
     * Each direct dependency against a Symfony, the components aside; and
     * those further down that refuse it.
     *
     * @param list<string> $warnings
     *
     * @return list<array<string, mixed>>
     */
    protected function symfonyDependencies(ComposerFiles $composer, string $target, string $php, bool $offline, array &$warnings): array
    {
        $symfonyConstraint = $target.'.*';
        $phpConstraint = $php.'.*';
        $installed = $composer->installed();
        $direct = $composer->direct();
        $whyNot = 'composer why-not symfony/framework-bundle '.$target.'.0';
        $names = array_keys($direct);
        $rows = [];

        // A package nobody named can stop the move as well: those the lock
        // says refuse the target.
        foreach ($installed as $name => $package) {
            $own = self::symfonyConstraintsOf($package['require']);

            if (!isset($direct[$name]) && !self::isSymfonyComponent($name) && $own !== [] && !$this->allows($own, $symfonyConstraint)) {
                $names[] = $name;
            }
        }

        foreach ($names as $name) {
            if (self::isSymfonyComponent($name)) {
                continue;
            }

            $package = $installed[$name] ?? null;
            $asked = $direct[$name] ?? null;

            if ($package === null) {
                // A path repository not installed, a replaced package, a stale
                // lock: not a verdict, but not a silence either.
                $rows[] = [
                    'name' => $name,
                    'installed' => null,
                    'constraint' => $asked['constraint'],
                    'dev' => $asked['dev'],
                    'direct' => true,
                    'required_by' => [],
                    'verdict' => 'unknown',
                    'reason' => 'Required by composer.json but not in composer.lock.',
                    'action' => 'Run composer install (or composer update '.$name.') and check again.',
                    'candidate' => null,
                    'source' => 'composer.json',
                ];

                continue;
            }

            $own = $this->lockSymfonyConstraints($installed, $name);
            $row = [
                'name' => (string) $package['name'],
                'installed' => (string) $package['version'],
                'constraint' => $asked['constraint'] ?? null,
                'dev' => (bool) ($asked['dev'] ?? $package['dev']),
                'direct' => $asked !== null,
                'required_by' => $asked !== null ? [] : array_slice($composer->dependents($name), 0, 5),
                'verdict' => 'agnostic',
                'reason' => 'Does not depend on Symfony.',
                'action' => null,
                'candidate' => null,
                'source' => 'lock',
            ];

            if ($package['abandoned'] !== false) {
                $row['verdict'] = 'abandoned';
                $row['reason'] = 'Abandoned by its maintainers'.(is_string($package['abandoned']) ? '; the suggested replacement is '.$package['abandoned'] : '').'.';
                $row['action'] = is_string($package['abandoned']) ? 'Move to '.$package['abandoned'].' before or during the upgrade.' : 'Find a maintained replacement, or fork it.';
                $rows[] = $row;

                continue;
            }

            if ($own === null) {
                $rows[] = $row;

                continue;
            }

            if ($this->allows($own, $symfonyConstraint)) {
                $row['verdict'] = 'ok';
                $row['reason'] = 'The installed '.$package['version'].' already supports Symfony '.$target.'.';
                $rows[] = $row;

                continue;
            }

            if ($offline) {
                $row['verdict'] = 'unknown';
                $row['reason'] = 'The installed '.$package['version'].' does not support Symfony '.$target.'; Packagist was not asked (offline).';
                $row['action'] = 'Run the check online, or '.$whyNot.'.';
                $rows[] = $row;

                continue;
            }

            try {
                $candidate = $this->candidate((string) $package['name'], $symfonyConstraint, $phpConstraint);
            } catch (\RuntimeException $e) {
                $warnings[] = $e->getMessage();
                $row['verdict'] = 'unknown';
                $row['reason'] = 'The installed '.$package['version'].' does not support Symfony '.$target.', and Packagist could not be asked.';
                $row['action'] = $whyNot;
                $rows[] = $row;

                continue;
            }

            $row['source'] = 'packagist';

            if ($candidate === false) {
                $row['verdict'] = 'private';
                $row['reason'] = 'Not on Packagist (a private repository), and the installed '.$package['version'].' does not support Symfony '.$target.'.';
                $row['action'] = 'Check the vendor\'s release notes for Symfony '.$target.' support.';
            } elseif ($candidate === null) {
                $row['verdict'] = 'blocker';
                $row['reason'] = 'No stable release supports Symfony '.$target.' on PHP '.$php.' yet.'.($row['required_by'] !== [] ? ' Required by '.implode(', ', $row['required_by']).'.' : '');
                $row['action'] = 'Wait for a release, look for a fork or an alternative, or replace it. Check the package\'s issues for a Symfony '.$target.' pull request.';
            } else {
                $row['candidate'] = $candidate['version'];

                if ($asked === null) {
                    $row['verdict'] = 'update';
                    $row['reason'] = $candidate['version'].' supports Symfony '.$target.'; it comes with '.($row['required_by'] !== [] ? implode(', ', $row['required_by']) : 'another package').'.';
                    $row['action'] = 'composer update '.$package['name'].' --with-all-dependencies';
                } elseif ($this->satisfies($candidate['version'], $asked['constraint'])) {
                    $row['verdict'] = 'update';
                    $row['reason'] = $candidate['version'].' supports Symfony '.$target.' and fits the constraint '.$asked['constraint'].'.';
                    $row['action'] = 'composer update '.$package['name'].' --with-all-dependencies';
                } else {
                    $major = $this->majorOf($candidate['version']) !== $this->majorOf((string) $package['version']);
                    $row['verdict'] = 'bump';
                    $row['reason'] = $candidate['version'].' supports Symfony '.$target.'; the constraint '.$asked['constraint'].' does not allow it'.($major ? ' (a new major: read its upgrade guide)' : '').'.';
                    $row['action'] = 'composer require '.($asked['dev'] ? '--dev ' : '').$package['name'].':^'.$this->caret($candidate['version']).' --with-all-dependencies';
                }
            }

            $rows[] = $row;
        }

        $order = ['blocker' => 0, 'abandoned' => 1, 'private' => 2, 'unknown' => 3, 'bump' => 4, 'update' => 5, 'ok' => 6, 'agnostic' => 7];
        usort($rows, static fn (array $a, array $b): int => [$order[$a['verdict']] ?? 9, $a['name']] <=> [$order[$b['verdict']] ?? 9, $b['name']]);

        return $rows;
    }

    /**
     * The constraints on Symfony an installed package carries, its own or
     * those of the packages of its vendor it requires (`sylius/sylius`
     * leaves some to its bundles). Null when it has none.
     *
     * @param array<string, array<string, mixed>> $installed
     *
     * @return list<string>|null
     */
    protected function lockSymfonyConstraints(array $installed, string $name, int $depth = 0): ?array
    {
        $package = $installed[$name] ?? null;

        if ($package === null) {
            return null;
        }

        $own = self::symfonyConstraintsOf($package['require']);

        if ($own !== [] || $depth >= 2) {
            return $own !== [] ? $own : null;
        }

        $vendor = explode('/', $name)[0];
        $found = [];

        foreach (array_keys($package['require']) as $required) {
            $required = strtolower((string) $required);

            if (!str_starts_with($required, $vendor.'/') || $required === $name) {
                continue;
            }

            $found = array_merge($found, $this->lockSymfonyConstraints($installed, $required, $depth + 1) ?? []);
        }

        return $found !== [] ? array_values(array_unique($found)) : null;
    }

    /**
     * @param array<string, string> $require
     *
     * @return list<string>
     */
    public static function symfonyConstraintsOf(array $require): array
    {
        $constraints = [];

        foreach ($require as $name => $constraint) {
            if (self::isSymfonyComponent((string) $name)) {
                $constraints[] = (string) $constraint;
            }
        }

        return array_values(array_unique($constraints));
    }

    /**
     * The newest stable release of a package that supports a Symfony and a
     * PHP constraint. `false` when Packagist does not know the package, null
     * when no release fits.
     *
     * @return array{version: string, normalized: string}|false|null
     *
     * @throws \RuntimeException
     */
    protected function candidate(string $package, ?string $symfony, ?string $php): array|false|null
    {
        $releases = $this->packagist->releases($package);

        if ($releases === null) {
            return false;
        }

        foreach ($releases as $release) {
            $require = $release['require'];

            if ($php !== null && isset($require['php']) && !$this->allows([$require['php']], $php)) {
                continue;
            }

            if ($symfony !== null) {
                $constraints = $this->releaseSymfonyConstraints($package, $release);

                // A release that does not constrain Symfony cannot refuse it.
                if ($constraints !== null && !$this->allows($constraints, $symfony)) {
                    continue;
                }
            }

            return ['version' => $release['version'], 'normalized' => $release['normalized']];
        }

        return null;
    }

    /**
     * The Symfony constraints of one release, following `self.version` and
     * same-vendor requirements one level down.
     *
     * @param array{version: string, normalized: string, require: array<string, string>} $release
     *
     * @return list<string>|null
     *
     * @throws \RuntimeException
     */
    protected function releaseSymfonyConstraints(string $package, array $release): ?array
    {
        $own = self::symfonyConstraintsOf($release['require']);

        if ($own !== []) {
            return $own;
        }

        $vendor = explode('/', strtolower($package))[0];
        $found = [];

        foreach ($release['require'] as $required => $constraint) {
            $required = strtolower((string) $required);

            if (!str_starts_with($required, $vendor.'/') || $required === strtolower($package)) {
                continue;
            }

            $siblings = $this->packagist->releases($required) ?? [];

            foreach ($siblings as $sibling) {
                $matches = $constraint === 'self.version'
                    ? $sibling['normalized'] === $release['normalized']
                    : $this->satisfies($sibling['version'], (string) $constraint);

                if ($matches) {
                    $found = array_merge($found, self::symfonyConstraintsOf($sibling['require']));
                    break;
                }
            }
        }

        return $found !== [] ? array_values(array_unique($found)) : null;
    }

    /**
     * @param array<string, mixed> $current
     * @param list<string> $warnings
     *
     * @return array<string, mixed>
     */
    protected function php(ComposerFiles $composer, string $root, array $current, string $target, ?string $symfony, bool $offline, array &$warnings): array
    {
        $from = (string) $current['php']['project'];
        $criticalities = [];
        $phpConstraint = $target.'.*';

        if (version_compare($target, $from, '<')) {
            $criticalities[] = $this->item('high', 'php', 'PHP '.$target.' is older than the PHP the project is on ('.$from.', from '.$current['php']['source'].').', 'A downgrade is rarely what is wanted: check the target, or pass --php-from.');
        }

        if (version_compare((string) $current['php']['minor'], $target, '<')) {
            $criticalities[] = $this->item('info', 'php', 'This check runs on PHP '.$current['php']['minor'].': the code scan is a first pass, the test suite on PHP '.$target.' is the proof.', 'Run the suite on PHP '.$target.' (the Symfony CLI, Docker, or CI) before merging.');
        }

        $support = SupportPolicy::status('php', $target);

        if ($support['state'] === 'eol') {
            $criticalities[] = $this->item('blocker', 'php', 'PHP '.$target.' is past its end of life ('.$support['security_until'].').', 'Choose PHP '.SupportPolicy::latest('php').'.');
        } elseif ($support['ending']) {
            $criticalities[] = $this->item('medium', 'php', 'PHP '.$target.' receives security fixes only until '.$support['security_until'].'.', 'Consider PHP '.SupportPolicy::latest('php').' to avoid a second upgrade soon.');
        } elseif ($support['state'] === 'unknown') {
            $criticalities[] = $this->item('medium', 'php', 'PHP '.$target.' is not in the support table of this Partitura ('.SupportPolicy::CHECKED.').', 'Check php.net/supported-versions.');
        }

        $range = $symfony !== null ? SupportPolicy::symfonyPhpRange($symfony) : null;

        if ($range !== null && version_compare($target, $range[0], '<')) {
            $criticalities[] = $this->item('blocker', 'symfony', 'Symfony '.$symfony.' asks for PHP '.$range[0].' or newer, not '.$target.'.', 'Choose PHP '.$range[0].' or newer.');
        }

        $constraint = $composer->phpConstraint();

        if ($constraint !== null && !$this->allows([$constraint], $phpConstraint)) {
            $criticalities[] = $this->item('high', 'composer', 'composer.json requires PHP '.$constraint.', which excludes '.$target.'.', 'Change require.php, e.g. "^'.$target.'".');
        } elseif ($constraint !== null && $current['php']['source'] === 'constraint' && version_compare($from, $target, '<')) {
            $criticalities[] = $this->item('info', 'composer', 'composer.json still allows PHP '.$from.' ('.$constraint.').', 'Raise require.php to ^'.$target.' once every environment runs it, so nobody installs on an older PHP.');
        }

        $platform = $composer->platformPhp();

        if ($platform !== null && SupportPolicy::cycle('php', $platform) !== $target) {
            $criticalities[] = $this->item('high', 'composer', 'composer.json pins config.platform.php to '.$platform.': Composer resolves for that PHP, whatever runs it.', 'composer config platform.php '.$target.'.0');
        }

        // Every installed package, transitive ones included: any of them can stop the move.
        $packages = [];
        $direct = $composer->direct();
        $symfonyConstraint = $symfony !== null ? $symfony.'.*' : null;

        foreach ($composer->installed() as $name => $package) {
            $requires = $package['require']['php'] ?? null;

            if ($requires === null || $this->allows([$requires], $phpConstraint)) {
                continue;
            }

            $row = [
                'name' => (string) $package['name'],
                'installed' => (string) $package['version'],
                'requires_php' => $requires,
                'direct' => isset($direct[$name]),
                'dev' => (bool) $package['dev'],
                'required_by' => isset($direct[$name]) ? [] : array_slice($composer->dependents($name), 0, 5),
                'candidate' => null,
                'verdict' => 'update',
                'action' => null,
            ];

            if (!$offline) {
                try {
                    $candidate = $this->candidate((string) $package['name'], $symfonyConstraint !== null && $this->lockSymfonyConstraints($composer->installed(), $name) !== null ? $symfonyConstraint : null, $phpConstraint);
                } catch (\RuntimeException $e) {
                    $warnings[] = $e->getMessage();
                    $candidate = null;
                    $row['verdict'] = 'unknown';
                }

                if ($candidate === false) {
                    $row['verdict'] = 'private';
                } elseif (is_array($candidate)) {
                    $row['candidate'] = $candidate['version'];
                } elseif ($row['verdict'] !== 'unknown') {
                    $row['verdict'] = 'blocker';
                }
            } else {
                $row['verdict'] = 'unknown';
            }

            $row['action'] = match ($row['verdict']) {
                'blocker' => 'No stable release supports PHP '.$target.': replace it, or wait.',
                'private' => 'Not on Packagist: check the vendor for PHP '.$target.' support.',
                'unknown' => 'composer why-not php '.$target,
                default => $row['direct']
                    ? 'composer require '.($row['dev'] ? '--dev ' : '').$row['name'].':^'.$this->caret((string) $row['candidate']).' --with-all-dependencies'
                    : 'Update what requires it'.($row['required_by'] !== [] ? ' ('.implode(', ', $row['required_by']).')' : '').': composer update '.$row['name'].' --with-all-dependencies',
            };

            $packages[] = $row;

            $level = match ($row['verdict']) {
                'blocker' => $row['dev'] ? 'high' : 'blocker',
                'private', 'unknown' => 'medium',
                default => 'low',
            };

            $criticalities[] = $this->item($level, 'dependency', $row['name'].' '.$row['installed'].' requires PHP '.$requires.'.', $row['action']);
        }

        $pins = $this->pins->scan($root, ['php']);
        $behind = VersionPins::behind($pins, 'php', $target);

        foreach ($behind as $pin) {
            if ($pin['file'] === 'composer.json') {
                continue;
            }

            $criticalities[] = $this->item('high', 'pin', $pin['file'].':'.$pin['line'].' pins PHP '.$pin['value'].'.', 'Change it to '.$target.' in the same change.');
        }

        $code = $this->phpScanner->scan($root, $from, $target);

        foreach ($code['findings'] as $finding) {
            $criticalities[] = $this->item($finding['level'], 'code', $finding['title'].' — '.$finding['count'].' place(s).', $finding['fix']);
        }

        $removed = [];

        if (version_compare($from, '8.4', '<') && version_compare($target, '8.4', '>=')) {
            // What the project declares: the extensions of this machine say nothing of its servers.
            foreach (['imap', 'pspell', 'oci8', 'pdo_oci'] as $extension) {
                if (isset($composer->json()['require']['ext-'.$extension]) || isset($composer->json()['require-dev']['ext-'.$extension])) {
                    $removed[] = $extension;
                    $criticalities[] = $this->item('high', 'extension', 'ext-'.$extension.' left PHP core in 8.4.', 'Install it from PECL on every server and image, or drop its use.');
                }
            }
        }

        return [
            'from' => $from,
            'to' => $target,
            'support' => $support,
            'symfony_range' => $range,
            'constraint' => $constraint,
            'platform' => $platform,
            'packages' => $packages,
            'pins' => $pins,
            'pins_behind' => $behind,
            'code' => $code,
            'extensions_removed' => $removed,
            'guides' => array_values(array_map(
                static fn (string $version): string => 'https://www.php.net/manual/en/migration'.str_replace('.', '', $version).'.php',
                array_filter(array_keys(PhpScanner::rules()), static fn (string $version): bool => version_compare($version, $from, '>') && version_compare($version, $target, '<='))
            )),
            'commands' => array_values(array_filter([
                'composer why-not php '.$target,
                $platform !== null ? 'composer config platform.php '.$target.'.0' : null,
                'composer update --with-all-dependencies --dry-run',
            ])),
            'criticalities' => $criticalities,
        ];
    }

    /**
     * @param array<string, mixed> $current
     * @param array{engine: string, version: string|null} $target
     *
     * @return array<string, mixed>
     */
    protected function databaseCheck(string $root, array $current, array $target): array
    {
        $engine = (string) ($current['database']['engine'] ?? '');
        $version = $current['database']['version'] ?? null;
        $criticalities = [];

        if ($engine === '') {
            $criticalities[] = $this->item('medium', 'database', 'The engine of today is not known.', 'Pass it: --db-from=mysql:8.0.');
            $engine = 'mysql';
        }

        if ($version === null) {
            $criticalities[] = $this->item('medium', 'database', 'The version of the database of today is not known (the server did not answer).', 'Pass it with --db-from='.$engine.':'.($engine === 'mysql' ? '8.0' : SupportPolicy::latest($engine) ?? '1').' for the rules that depend on it.');
        }

        $support = $target['engine'] !== 'sqlite' && $target['version'] !== null ? SupportPolicy::status($target['engine'], $target['version']) : null;

        if ($support !== null && $support['state'] === 'eol') {
            $criticalities[] = $this->item('blocker', 'database', SupportPolicy::label($target['engine']).' '.$target['version'].' is past its end of life.', 'Choose '.SupportPolicy::label($target['engine']).' '.SupportPolicy::latest($target['engine']).'.');
        } elseif ($support !== null && $support['ending']) {
            $criticalities[] = $this->item('medium', 'database', SupportPolicy::label($target['engine']).' '.$target['version'].' is supported only until '.$support['security_until'].'.', 'Consider '.SupportPolicy::latest($target['engine']).'.');
        }

        $scan = $this->databaseScanner->scan($root, $engine, $version, $target['engine'], $target['version']);

        foreach ($scan['findings'] as $finding) {
            $criticalities[] = $this->item($finding['level'], 'database', $finding['title'].' — '.$finding['count'].' place(s).', $finding['fix']);
        }

        foreach ($scan['checklist'] as $item) {
            if (($item['raise'] ?? false) === true) {
                $criticalities[] = $this->item($item['level'], 'operations', $item['title'].'.', $item['detail']);
            }
        }

        $kinds = [DatabaseScanner::family($engine), DatabaseScanner::family($target['engine'])];
        $pins = array_values(array_filter($this->pins->scan($root, ['mysql', 'mariadb', 'pgsql']), static fn (array $pin): bool => in_array($pin['kind'], $kinds, true)));

        foreach ($pins as $pin) {
            if ($pin['kind'] !== $target['engine'] || ($target['version'] !== null && SupportPolicy::cycle($target['engine'], $pin['value']) !== SupportPolicy::cycle($target['engine'], $target['version']))) {
                $criticalities[] = $this->item('medium', 'pin', $pin['file'].':'.$pin['line'].' runs '.SupportPolicy::label($pin['kind']).' '.$pin['value'].'.', 'Point it to '.SupportPolicy::label($target['engine']).($target['version'] ? ' '.$target['version'] : '').' in the same change.');
            }
        }

        return [
            'from' => ['engine' => $engine, 'version' => $version, 'connection' => $current['database']['connection'] ?? null],
            'to' => $target,
            'kind' => $scan['kind'],
            'support' => $support,
            'scan' => $scan,
            'pins' => $pins,
            'driver_extension' => match ($target['engine']) {
                'pgsql' => ['name' => 'pdo_pgsql', 'loaded' => extension_loaded('pdo_pgsql')],
                'sqlite' => ['name' => 'pdo_sqlite', 'loaded' => extension_loaded('pdo_sqlite')],
                'sqlsrv' => ['name' => 'pdo_sqlsrv', 'loaded' => extension_loaded('pdo_sqlsrv')],
                default => ['name' => 'pdo_mysql', 'loaded' => extension_loaded('pdo_mysql')],
            },
            'criticalities' => $criticalities,
        ];
    }

    /**
     * Write the check as Markdown under `paths.upgrades`.
     *
     * @param array<string, mixed> $check
     */
    public function writeReport(array $check): string
    {
        $directory = rtrim((string) $this->config->setupInfo()['paths']['upgrades'], '/');
        $path = $directory.'/'.Carbon::now()->format('Y-m-d').'-readiness-'.$this->slug($check).'.md';

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        AtomicFile::write($path, $this->markdown($check));

        return $path;
    }

    /**
     * @param array<string, mixed> $check
     */
    public function markdown(array $check): string
    {
        $lines = ['# Upgrade readiness — '.$this->title($check), ''];
        $lines[] = 'Checked on '.Carbon::now()->format('Y-m-d H:i').' by `php bin/console partitura:upgrade-check`. Verdict: **'.strtoupper((string) $check['verdict']).'**.';
        $lines[] = '';
        $lines[] = '| Level | Count |';
        $lines[] = '| --- | ---: |';

        foreach (self::LEVELS as $level) {
            $lines[] = '| '.ucfirst($level).' | '.($check['counts'][$level] ?? 0).' |';
        }

        if ($check['warnings'] !== []) {
            $lines[] = '';
            $lines[] = '> '.implode("\n> ", $check['warnings']);
        }

        $lines[] = '';
        $lines[] = '## Criticalities';
        $lines[] = '';

        if ($check['criticalities'] === []) {
            $lines[] = '_None found. Composer still has the last word: run the dry run below._';
        } else {
            $lines[] = '| Level | Area | Finding | What to do |';
            $lines[] = '| --- | --- | --- | --- |';

            foreach ($check['criticalities'] as $item) {
                $lines[] = '| '.ucfirst($item['level']).' | '.$item['area'].' | '.$this->cell($item['message']).' | '.$this->cell((string) $item['hint']).' |';
            }
        }

        if (isset($check['symfony'])) {
            $symfony = $check['symfony'];
            $lines[] = '';
            $lines[] = '## Symfony '.$symfony['from'].' → '.$symfony['to'];
            $lines[] = '';
            $lines[] = '- Support: '.SupportPolicy::stateLabel($symfony['support']['state']).($symfony['support']['lts'] ? ', long-term support' : '').($symfony['support']['security_until'] ? ', security fixes until '.$symfony['support']['security_until'] : '').'.';

            foreach ($symfony['steps'] as $step) {
                $lines[] = '- Symfony '.$step['from'].' → '.$step['to'].($step['php'] ? ' (PHP '.$step['php'][0].'+)' : '').': '.$step['guide'];

                foreach ($step['guides'] as $guide) {
                    $lines[] = '  - '.$guide;
                }
            }

            $lines[] = '';
            $lines[] = '### Dependencies';
            $lines[] = '';
            $lines[] = '| Package | Installed | Constraint | Verdict | Candidate | Why |';
            $lines[] = '| --- | --- | --- | --- | --- | --- |';

            foreach ($symfony['dependencies'] as $dependency) {
                $lines[] = '| '.$dependency['name'].($dependency['dev'] ? ' _(dev)_' : '').' | '.($dependency['installed'] ?? '—').' | '.($dependency['constraint'] !== null ? '`'.$this->cell($dependency['constraint']).'`' : '_transitive_').' | '.$dependency['verdict'].' | '.($dependency['candidate'] ?? '—').' | '.$this->cell($dependency['reason']).' |';
            }

            $lines[] = '';
            $lines[] = $symfony['agnostic'].' other direct dependencies do not depend on Symfony; its '.$symfony['components']['count'].' components in composer.json move together.';

            if ($symfony['deprecations'] !== null && $symfony['deprecations']['messages'] !== []) {
                $lines[] = '';
                $lines[] = '### Deprecations of the container';
                $lines[] = '';

                foreach ($symfony['deprecations']['messages'] as $message) {
                    $lines[] = '- '.str_replace("\n", ' ', $message);
                }
            }

            $lines = array_merge($lines, $this->occurrences('Code to change', $symfony['code']['findings']));
            $lines[] = '';
            $lines[] = '### Rector';
            $lines[] = '';
            $lines[] = 'Before each step, on the version installed'.($symfony['rector']['configured'] ? ' (rector.php is there: check it has these)' : '').':';
            $lines[] = '';
            $lines[] = '```php';
            $lines[] = 'return RectorConfig::configure()';
            $lines[] = "    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])";

            foreach ($symfony['rector']['sets'] as $index => $set) {
                $lines[] = '    ->'.$set.($index === count($symfony['rector']['sets']) - 1 ? ';' : '');
            }

            $lines[] = '```';
            $lines[] = '';
            $lines[] = '### Ask Composer';
            $lines[] = '';
            $lines[] = 'On a branch: some of these write composer.json. The dry run installs nothing, and has to pass before the same line without --dry-run.';
            $lines[] = '';
            $lines[] = '```bash';
            $lines = array_merge($lines, $symfony['commands']);
            $lines[] = '```';
        }

        if (isset($check['php'])) {
            $php = $check['php'];
            $lines[] = '';
            $lines[] = '## PHP '.$php['from'].' → '.$php['to'];
            $lines[] = '';
            $lines[] = '- Support: '.SupportPolicy::stateLabel($php['support']['state']).($php['support']['security_until'] ? ', security fixes until '.$php['support']['security_until'] : '').'.';

            if ($php['symfony_range']) {
                $lines[] = '- Symfony asks for PHP '.$php['symfony_range'][0].' or newer.';
            }

            foreach ($php['guides'] as $guide) {
                $lines[] = '- Migration guide: '.$guide;
            }

            if ($php['packages'] !== []) {
                $lines[] = '';
                $lines[] = '### Packages that exclude PHP '.$php['to'];
                $lines[] = '';
                $lines[] = '| Package | Installed | Requires PHP | Candidate | What to do |';
                $lines[] = '| --- | --- | --- | --- | --- |';

                foreach ($php['packages'] as $package) {
                    $lines[] = '| '.$package['name'].' | '.$package['installed'].' | `'.$this->cell($package['requires_php']).'` | '.($package['candidate'] ?? '—').' | '.$this->cell((string) $package['action']).' |';
                }
            }

            $lines[] = '';
            $lines[] = '### Files that pin PHP';
            $lines[] = '';

            foreach ($php['pins'] === [] ? [] : $php['pins'] as $pin) {
                $lines[] = '- `'.$pin['file'].':'.$pin['line'].'` — '.$pin['value'];
            }

            if ($php['pins'] === []) {
                $lines[] = '_None found._';
            }

            $lines = array_merge($lines, $this->occurrences('Code to change', $php['code']['findings']));
        }

        if (isset($check['database'])) {
            $database = $check['database'];
            $lines[] = '';
            $lines[] = '## Database '.$database['scan']['transition'];
            $lines[] = '';
            $lines[] = 'Kind: '.$database['kind'].'. '.$database['scan']['files_scanned'].' files read.';
            $lines = array_merge($lines, $this->occurrences('Code to change', $database['scan']['findings']));
            $lines[] = '';
            $lines[] = '### Checklist';
            $lines[] = '';

            foreach ($database['scan']['checklist'] as $item) {
                $lines[] = '- [ ] **'.$item['title'].'** ('.$item['level'].') — '.$item['detail'];
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param list<array<string, mixed>> $findings
     *
     * @return list<string>
     */
    protected function occurrences(string $heading, array $findings): array
    {
        $lines = ['', '### '.$heading, ''];

        if ($findings === []) {
            $lines[] = '_Nothing found by the scan._';

            return $lines;
        }

        foreach ($findings as $finding) {
            $lines[] = '#### '.$finding['title'].' — '.$finding['level'].', '.$finding['count'].' place(s)';
            $lines[] = '';
            $lines[] = $finding['fix'];
            $lines[] = '';

            foreach ($finding['occurrences'] as $occurrence) {
                $lines[] = '- `'.$occurrence['file'].':'.$occurrence['line'].'` — `'.str_replace('`', "'", $occurrence['text']).'`';
            }

            if ($finding['count'] > count($finding['occurrences'])) {
                $lines[] = '- … and '.($finding['count'] - count($finding['occurrences'])).' more.';
            }

            $lines[] = '';
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $check
     */
    protected function title(array $check): string
    {
        $parts = [];

        if (isset($check['symfony'])) {
            $parts[] = 'Symfony '.$check['symfony']['from'].' → '.$check['symfony']['to'];
        }

        if (isset($check['php'])) {
            $parts[] = 'PHP '.$check['php']['from'].' → '.$check['php']['to'];
        }

        if (isset($check['database'])) {
            $parts[] = 'Database '.$check['database']['scan']['transition'];
        }

        return implode(' · ', $parts);
    }

    /**
     * @param array<string, mixed> $check
     */
    protected function slug(array $check): string
    {
        $parts = [];

        if (isset($check['symfony'])) {
            $parts[] = 'symfony-'.$this->caret((string) $check['symfony']['from']).'-to-'.$check['symfony']['to'];
        }

        if (isset($check['php'])) {
            $parts[] = 'php-'.$check['php']['from'].'-to-'.$check['php']['to'];
        }

        if (isset($check['database'])) {
            $parts[] = 'db-'.$check['database']['from']['engine'].'-to-'.$check['database']['to']['engine'].($check['database']['to']['version'] ? '-'.$check['database']['to']['version'] : '');
        }

        return (string) preg_replace('/[^a-z0-9.-]+/', '-', strtolower(implode('-', $parts)));
    }

    /**
     * @return array{level: string, area: string, message: string, hint: string|null}
     */
    protected function item(string $level, string $area, string $message, ?string $hint = null): array
    {
        return ['level' => $level, 'area' => $area, 'message' => $message, 'hint' => $hint];
    }

    /**
     * Whether every constraint allows at least one version of the target.
     *
     * @param list<string> $constraints
     */
    public function allows(array $constraints, string $target): bool
    {
        $wanted = $this->constraint($target);

        if ($wanted === null) {
            return false;
        }

        foreach ($constraints as $constraint) {
            $parsed = $this->constraint($constraint);

            // A constraint Composer cannot read (`self.version`) decides nothing.
            if ($parsed === null) {
                continue;
            }

            if (!$parsed->matches($wanted)) {
                return false;
            }
        }

        return true;
    }

    public function satisfies(string $version, string $constraint): bool
    {
        $parsed = $this->constraint($constraint);

        if ($parsed === null) {
            return false;
        }

        try {
            $provided = $this->parser->parseConstraints($this->parser->normalize($version));
        } catch (\Throwable) {
            return false;
        }

        return $parsed->matches($provided);
    }

    protected function constraint(string $constraint): ?ConstraintInterface
    {
        if (array_key_exists($constraint, $this->constraintCache)) {
            return $this->constraintCache[$constraint];
        }

        try {
            return $this->constraintCache[$constraint] = $this->parser->parseConstraints($constraint);
        } catch (\Throwable) {
            return $this->constraintCache[$constraint] = null;
        }
    }

    protected function caret(string $version): string
    {
        return preg_match('/^(\d+)\.(\d+)/', $version, $m) === 1 ? $m[1].'.'.$m[2] : $version;
    }

    protected function majorOf(string $version): string
    {
        return preg_match('/^v?(\d+)/', $version, $m) === 1 ? $m[1] : $version;
    }

    /**
     * `8.2`, `7.4.*`; `8` alone is the newest minor of that branch.
     */
    protected function symfonyTarget(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        if (preg_match('/^[v^~]?(\d{1,2})(?:\.(\d{1,2}|x|\*))?(?:\.(?:\d+|x|\*))?$/i', trim($value), $m) !== 1) {
            throw new \InvalidArgumentException('--symfony takes a version, like '.SupportPolicy::latest('symfony').', or a major, like '.$this->majorOf((string) SupportPolicy::latest('symfony')).'.');
        }

        if (!isset($m[2]) || !ctype_digit($m[2])) {
            return SupportPolicy::latestOfBranch($m[1]) ?? $m[1].'.0';
        }

        // Every branch ends at its fourth minor, and the next one starts.
        if ((int) $m[2] > 4) {
            throw new \InvalidArgumentException('There is no Symfony '.$m[1].'.'.$m[2].': the last minor of a branch is '.$m[1].'.4.');
        }

        return $m[1].'.'.$m[2];
    }

    protected function minor(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        if (preg_match('/^(\d)\.(\d{1,2})(?:\.\d+)?$/', trim($value), $m) !== 1) {
            throw new \InvalidArgumentException('--php takes a version like 8.4.');
        }

        return $m[1].'.'.$m[2];
    }

    /**
     * `pgsql:17`, `postgres`, `mysql:8.4`, `mariadb:11.4`, `sqlite`.
     *
     * @return array{engine: string, version: string|null}|null
     */
    protected function database(?string $value): ?array
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        // Up to a patch: `partitura:stack` reports `8.0.36`, and the skill feeds it back.
        if (preg_match('/^([a-z]+)(?:[:@ ]v?(\d+(?:\.\d+){0,2}))?$/i', trim($value), $m) !== 1) {
            throw new \InvalidArgumentException('--db takes an engine and a version, like pgsql:17, mysql:8.4, or mariadb:11.4.');
        }

        $engine = DatabaseScanner::family($m[1]);

        if (!in_array(strtolower($m[1]), ['mysql', 'mariadb', 'pgsql', 'postgres', 'postgresql', 'sqlite', 'sqlsrv', 'mssql', 'sqlserver'], true)) {
            throw new \InvalidArgumentException('Unknown database engine "'.$m[1].'": use mysql, mariadb, pgsql, sqlite, or sqlsrv.');
        }

        $version = $m[2] ?? null;

        // MySQL and MariaDB are versioned by minor: `mysql:8` would read as 8.0,
        // the cycle past its end of life, when 8.4 is probably what is meant.
        if ($version !== null && !str_contains($version, '.') && in_array($engine, ['mysql', 'mariadb'], true)) {
            throw new \InvalidArgumentException(SupportPolicy::label($engine).' is versioned by minor: name it, like '.$engine.':'.SupportPolicy::latest($engine).'.');
        }

        return ['engine' => $engine, 'version' => $version];
    }

    protected function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $text);
    }
}
