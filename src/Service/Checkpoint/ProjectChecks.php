<?php

declare(strict_types=1);

namespace Partitura\Service\Checkpoint;

use Partitura\Service\ConfigService;
use Partitura\Service\GitService;
use Partitura\Service\Stack\PackageConfig;
use Partitura\Support\ComposerFiles;
use Partitura\Support\SupportPolicy;
use Symfony\Component\Finder\Finder;

/**
 * What the taint analysis does not look at: the configuration production
 * will run with, the files git keeps, the versions, and a few calls that
 * have no place in a release.
 *
 * Each check reads files and starts nothing. It says something only where
 * the file itself shows it, and always which file; the value of a variable
 * is never quoted, only its name.
 *
 * @phpstan-type Finding array{text: string, level: string}
 */
class ProjectChecks
{
    /**
     * The checks, in order, and the area of each.
     *
     * @var array<string, string>
     */
    public const AREAS = [
        'Debug in Production' => 'Configuration',
        'Files Kept out of Git' => 'Configuration',
        'Secrets in Committed Files' => 'Configuration',
        'Firewalls' => 'Configuration',
        'Password Hashing' => 'Configuration',
        'CSRF Protection' => 'Configuration',
        'Session and Cookies' => 'Configuration',
        'CORS' => 'Configuration',
        'TLS Certificate Verification' => 'Configuration',
        'Unescaped Twig Output' => 'Code',
        'Debug Calls' => 'Code',
        'End-of-Life Versions' => 'Dependencies',
    ];

    /**
     * What the checks read as "production": the environment the recipes and
     * the hosts of Symfony use.
     */
    private const ENVIRONMENT = 'prod';

    /**
     * Bundles that show the inside of the application to whoever asks.
     */
    private const DEBUG_BUNDLES = [
        'WebProfilerBundle' => ['fail', 'the profiler shows requests, queries, and configuration to every visitor'],
        'DebugBundle' => ['fail', 'dump() prints into the pages'],
        'MakerBundle' => ['warn', 'a generator of code has no use there'],
    ];

    /**
     * Files that hold keys. The dev and test keys of the vault are left out:
     * Symfony wants those two committed.
     */
    private const PRIVATE_FILES = [
        '.env.local',
        '.env.local.php',
        '.env.*.local',
        'auth.json',
        'config/secrets/prod/prod.decrypt.private.php',
        'config/jwt/private*.pem',
    ];

    /**
     * What a firewall without security may cover: the tools of dev and the
     * files a web server would send by itself.
     */
    private const OPEN_PATHS = [
        '_profiler', '_wdt', '_error', 'assets', 'build', 'bundles', 'css', 'dist', 'favicon', 'fonts', 'icons',
        'ico', 'images', 'img', 'js', 'manifest', 'media', 'robots', 'static', 'txt', 'json', 'webmanifest', 'png', 'svg',
    ];

    public function __construct(
        private readonly ConfigService $config,
        private readonly PackageConfig $settings,
        private readonly GitService $git,
    ) {
    }

    /**
     * Run the checks named, or all of them.
     *
     * @param list<string>|null $names
     *
     * @return list<array{check: string, status: string, message: string, details: list<array{text: string, rule: string|null}>, area: string}>
     */
    public function run(?array $names = null): array
    {
        $checks = [];

        foreach (array_keys(self::AREAS) as $name) {
            if ($names !== null && !in_array($name, $names, true)) {
                continue;
            }

            [$findings, $good] = match ($name) {
                'Debug in Production' => [$this->debug(), 'Neither the profiler nor debug mode is on in prod.'],
                'Files Kept out of Git' => [$this->privateFiles(), $this->git->isRepository() ? 'No file with keys is in git.' : 'This is not a git repository.'],
                'Secrets in Committed Files' => [$this->committedSecrets(), 'The committed .env files hold no secret.'],
                'Firewalls' => [$this->firewalls(), 'No firewall leaves pages without security.'],
                'Password Hashing' => [$this->hashers(), 'No weak password hasher.'],
                'CSRF Protection' => [$this->csrf(), 'Nothing turns the CSRF tokens off.'],
                'Session and Cookies' => [$this->cookies(), 'The session cookie keeps the safe defaults.'],
                'CORS' => [$this->cors(), 'No origin is a wildcard.'],
                'TLS Certificate Verification' => [$this->tls(), 'No call skips the check of the certificate.'],
                'Unescaped Twig Output' => [$this->twig(), 'No template turns the escaping of Twig off.'],
                'Debug Calls' => [$this->debugCalls(), 'No dump() was left behind.'],
                'End-of-Life Versions' => [$this->versions(), 'PHP and Symfony still get security fixes.'],
            };

            $levels = array_column($findings, 'level');
            $checks[] = [
                'check' => $name,
                'status' => in_array('fail', $levels, true) ? 'fail' : ($levels !== [] ? 'warn' : 'pass'),
                'message' => $findings === [] ? $good : count($findings).(count($findings) === 1 ? ' thing' : ' things').' to look at.',
                'details' => array_map(static fn (array $finding): array => ['text' => $finding['text'], 'rule' => null], $findings),
                'area' => self::AREAS[$name],
            ];
        }

        return $checks;
    }

    /**
     * `APP_ENV=dev` in `.env` is not reported: it is what the recipe writes,
     * and the server sets its own.
     *
     * @return list<Finding>
     */
    private function debug(): array
    {
        $findings = [];

        foreach ($this->environmentFiles() as $file => $variables) {
            if (in_array(strtolower($variables['APP_DEBUG'] ?? ''), ['1', 'true', 'on', 'yes'], true)) {
                $findings[] = $this->finding('fail', $file, 'APP_DEBUG is on, for prod too: errors show the code and the variables');
            }
        }

        foreach ($this->bundles() as $class => $environments) {
            $name = basename(str_replace('\\', '/', $class));

            if (isset(self::DEBUG_BUNDLES[$name]) && ($environments[self::ENVIRONMENT] ?? $environments['all'] ?? false)) {
                $findings[] = $this->finding(self::DEBUG_BUNDLES[$name][0], 'config/bundles.php', $name.' is enabled in prod: '.self::DEBUG_BUNDLES[$name][1]);
            }
        }

        foreach ($this->where('framework.profiler') as $found) {
            $value = $found['value'];

            if ($value === true || (is_array($value) && ($value['enabled'] ?? true) === true && ($value['collect'] ?? true) !== false)) {
                $findings[] = $this->finding('warn', $found['file'], 'framework.profiler is on in prod: it keeps every request');
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function privateFiles(): array
    {
        $findings = [];
        $list = fn (string ...$options): array => array_values(array_filter(explode("\0", (string) $this->git->raw(['ls-files', '-z', ...$options, '--', ...self::PRIVATE_FILES]))));

        foreach ($list('--cached') as $file) {
            $findings[] = $this->finding('fail', $file, 'it is in git: take it out (git rm --cached), ignore it, and change the keys it holds');
        }

        foreach ($list('--others', '--exclude-standard') as $file) {
            $findings[] = $this->finding('warn', $file, 'git does not ignore it: the next git add takes it');
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function committedSecrets(): array
    {
        $findings = [];

        foreach ($this->environmentFiles() as $file => $variables) {
            foreach ($variables as $name => $value) {
                if (preg_match('/(?:SECRET|PASSWORD|PASSPHRASE|TOKEN|API_?KEY|PRIVATE_KEY|ACCESS_KEY|SECRET_KEY)$/', $name) !== 1 || !$this->looksReal($value)) {
                    continue;
                }

                $findings[] = $file === '.env'
                    ? $this->finding('warn', $file, $name.' has a value: prod uses it unless the server sets its own (secrets:set keeps it encrypted)')
                    : $this->finding('fail', $file, $name.' of prod is in a committed file (secrets:set keeps it encrypted)');
            }
        }

        return $findings;
    }

    /**
     * A value somebody could use: not empty, not a path, a reference to
     * another variable, or the `!ChangeMe!` of a recipe.
     */
    private function looksReal(string $value): bool
    {
        return strlen($value) >= 12
            && preg_match('/[%$\s]|change[-_ ]?me|change[-_ ]?this|example|placeholder|your[-_]|replace|^x+$|^\*+$/i', $value) !== 1
            && preg_match('#^\.{0,2}/#', $value) !== 1;
    }

    /**
     * @return list<Finding>
     */
    private function firewalls(): array
    {
        $findings = [];

        foreach ($this->where('security.firewalls') as $found) {
            foreach (is_array($found['value']) ? $found['value'] : [] as $name => $firewall) {
                if (!is_array($firewall) || ($firewall['security'] ?? true) !== false) {
                    continue;
                }

                $pattern = $firewall['pattern'] ?? null;

                if ($pattern === null && !isset($firewall['request_matcher']) && !isset($firewall['host'])) {
                    $findings[] = $this->finding('fail', $found['file'], 'the firewall "'.$name.'" turns security off, and has no pattern: it covers every page');

                    continue;
                }

                $closed = array_values(array_filter(is_array($pattern) ? $pattern : [(string) $pattern], fn (mixed $path): bool => !$this->isOpenPath((string) $path)));

                if ($closed !== []) {
                    $findings[] = $this->finding('warn', $found['file'], 'the firewall "'.$name.'" turns security off on '.($pattern === null ? 'its paths' : implode(', ', $closed)).': no user, no access_control there');
                }
            }
        }

        return $findings;
    }

    private function isOpenPath(string $pattern): bool
    {
        preg_match_all('/[A-Za-z_][A-Za-z_-]*/', str_replace('\\', ' ', $pattern), $words);

        return $words[0] !== [] && array_diff(array_map('strtolower', $words[0]), self::OPEN_PATHS) === [];
    }

    /**
     * @return list<Finding>
     */
    private function hashers(): array
    {
        $findings = [];
        $found = $this->where('security.password_hashers');
        $legacy = [];

        // A weak one that only reads the old passwords, to hash them again.
        foreach ($found as $entry) {
            foreach (is_array($entry['value']) ? $entry['value'] : [] as $hasher) {
                $legacy = array_merge($legacy, is_array($hasher) ? (array) ($hasher['migrate_from'] ?? []) : []);
            }
        }

        foreach ($found as $entry) {
            foreach (is_array($entry['value']) ? $entry['value'] : [] as $name => $hasher) {
                $algorithm = is_array($hasher) ? ($hasher['algorithm'] ?? null) : $hasher;

                if (is_string($algorithm) && in_array(strtolower($algorithm), ['plaintext', 'md5', 'sha1', 'sha256', 'sha512'], true) && !in_array($name, $legacy, true)) {
                    $findings[] = $this->finding('fail', $entry['file'], 'the hasher of '.$name.' is '.$algorithm.': use auto, with migrate_from for the passwords already there');
                }
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function csrf(): array
    {
        $findings = [];

        foreach (['framework.csrf_protection', 'framework.form.csrf_protection'] as $path) {
            foreach ($this->where($path) as $found) {
                if ($found['value'] === false || (is_array($found['value']) && ($found['value']['enabled'] ?? null) === false)) {
                    $findings[] = $this->finding('warn', $found['file'], $path.' is off: no form has a token');
                }
            }
        }

        foreach ($this->where('security.firewalls') as $found) {
            foreach (is_array($found['value']) ? $found['value'] : [] as $name => $firewall) {
                $login = is_array($firewall) ? ($firewall['form_login'] ?? false) : false;

                if ($login !== false && ($login === true || !is_array($login) || ($login['enable_csrf'] ?? false) === false)) {
                    $findings[] = $this->finding('warn', $found['file'], 'form_login of the firewall "'.$name.'" has no enable_csrf: true: another site can sign a visitor in');
                }
            }
        }

        foreach ($this->code('/[\'"]csrf_protection[\'"]\s*=>\s*false\b/') as [$place]) {
            $findings[] = $this->finding('warn', $place, 'this form has no CSRF token');
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function cookies(): array
    {
        $findings = [];

        foreach ([
            'framework.session.cookie_secure' => [static fn (mixed $value): bool => $value === false, 'the session cookie travels over HTTP too'],
            'framework.session.cookie_httponly' => [static fn (mixed $value): bool => $value === false, 'the scripts of the page can read the session cookie'],
            'framework.session.cookie_samesite' => [static fn (mixed $value): bool => is_string($value) && strtolower($value) === 'none', 'other sites can send the session cookie'],
        ] as $path => [$bad, $reason]) {
            foreach ($this->where($path) as $found) {
                if ($bad($found['value'])) {
                    $findings[] = $this->finding('warn', $found['file'], $path.': '.$reason);
                }
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function cors(): array
    {
        $findings = [];

        foreach ($this->where('nelmio_cors') as $found) {
            $defaults = is_array($found['value']['defaults'] ?? null) ? $found['value']['defaults'] : [];
            $rules = ['defaults' => $defaults];

            foreach (is_array($found['value']['paths'] ?? null) ? $found['value']['paths'] : [] as $path => $rule) {
                $rules[(string) $path] = (is_array($rule) ? $rule : []) + $defaults;
            }

            foreach ($rules as $path => $rule) {
                $origins = (array) ($rule['allow_origin'] ?? []);

                if (!in_array('*', $origins, true) && !in_array(true, $origins, true)) {
                    continue;
                }

                $findings[] = ($rule['allow_credentials'] ?? false) === true
                    ? $this->finding('fail', $found['file'], $path.': any site, with the cookies of the visitor (allow_origin * and allow_credentials)')
                    : $this->finding('warn', $found['file'], $path.': any site can read the answers (allow_origin *)');
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function tls(): array
    {
        $findings = [];

        foreach ($this->where('framework.http_client') as $found) {
            $clients = ['default_options' => $found['value']['default_options'] ?? []] + (is_array($found['value']['scoped_clients'] ?? null) ? $found['value']['scoped_clients'] : []);

            foreach ($clients as $name => $options) {
                foreach (['verify_peer', 'verify_host'] as $option) {
                    if (is_array($options) && ($options[$option] ?? true) === false) {
                        $findings[] = $this->finding('fail', $found['file'], $option.' is off in '.$name.' of framework.http_client');
                    }
                }
            }
        }

        foreach ($this->environmentFiles() as $file => $variables) {
            foreach ($variables as $name => $value) {
                if (preg_match('/[?&]verify_peer=(?:0|false)\b/i', $value) === 1) {
                    $findings[] = $this->finding('warn', $file, $name.' has verify_peer=0');
                }
            }
        }

        foreach ($this->code('/[\'"]verify_(?:peer|host|peer_name)[\'"]\s*=>\s*false\b|\bCURLOPT_SSL_VERIFY(?:PEER|HOST)\s*(?:,|=>)\s*(?:false|0)\b/i') as [$place]) {
            $findings[] = $this->finding('warn', $place, 'this call accepts any certificate');
        }

        return $findings;
    }

    /**
     * Psalm reads PHP: what a template prints unescaped is only listed.
     * `json_encode|raw` is left out, as PHP escapes the slash that would
     * close a script.
     *
     * @return list<Finding>
     */
    private function twig(): array
    {
        $findings = [];

        foreach ($this->templates() as $file => $source) {
            foreach (explode("\n", $source) as $index => $line) {
                if (preg_match('/\{%-?~?\s*autoescape\s+false\b/', $line) === 1) {
                    $findings[] = $this->finding('warn', $file.':'.($index + 1), 'autoescape false: nothing is escaped up to endautoescape');
                }

                foreach ($this->expressions($line) as $expression) {
                    if (preg_match('/\|\s*raw\b/', $expression) === 1 && preg_match('/\|\s*json_encode\b[^|]*\|\s*raw\b/', $expression) !== 1) {
                        $findings[] = $this->finding('warn', $file.':'.($index + 1), trim($expression).' prints HTML as it is: no text of a user may get there');
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function debugCalls(): array
    {
        $findings = [];
        $functions = ['dump', 'dd', 'var_dump', 'phpinfo', 'debug_print_backtrace'];

        foreach ($this->sources() as $file => $source) {
            if (preg_match('/\b(?:'.implode('|', $functions).')\s*\(/', $source) !== 1) {
                continue;
            }

            $tokens = array_values(array_filter(\PhpToken::tokenize($source), static fn (\PhpToken $token): bool => !$token->isIgnorable()));

            foreach ($tokens as $index => $token) {
                $name = strtolower(ltrim($token->text, '\\'));

                if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || !in_array($name, $functions, true) || ($tokens[$index + 1]->text ?? '') !== '(') {
                    continue;
                }

                // A method, or a function, of that name is somebody else's.
                if (!isset($tokens[$index - 1]) || !$tokens[$index - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, '&'])) {
                    $findings[] = $this->finding('warn', $file.':'.$token->line, $name.'() was left in the code');
                }
            }
        }

        foreach ($this->templates() as $file => $source) {
            foreach (explode("\n", $source) as $index => $line) {
                if (preg_match('/\{\{-?~?\s*dump\s*\(|\{%-?~?\s*dump\b/', $line) === 1) {
                    $findings[] = $this->finding('warn', $file.':'.($index + 1), 'dump was left in the template');
                }
            }
        }

        return $findings;
    }

    /**
     * The dependencies have a check of their own (`partitura:vendor-audit`):
     * here only the two everything stands on.
     *
     * @return list<Finding>
     */
    private function versions(): array
    {
        $findings = [];

        foreach (['php' => PHP_VERSION, 'symfony' => (new ComposerFiles($this->root()))->symfonyVersion()] as $product => $version) {
            $status = SupportPolicy::status($product, $version);

            if ($status['state'] === 'eol') {
                $findings[] = $this->finding('warn', $product === 'php' ? 'PHP of this machine' : 'composer.lock', $status['label'].' '.$status['cycle'].' has had no security fix since '.$status['security_until'].' (php bin/console partitura:upgrade-check)');
            }
        }

        return $findings;
    }

    /**
     * @return Finding
     */
    private function finding(string $level, string $place, string $text): array
    {
        return ['text' => $place.' — '.$text, 'level' => $level];
    }

    /**
     * @return list<array{file: string, environment: string|null, value: mixed}>
     */
    private function where(string $path): array
    {
        return $this->settings->where($this->root(), self::ENVIRONMENT, $path);
    }

    /**
     * The committed `.env` files prod reads, with their variables. Read line
     * by line: Dotenv itself would run the commands a value may hold.
     *
     * @return array<string, array<string, string>>
     */
    private function environmentFiles(): array
    {
        $files = [];

        foreach (['.env', '.env.'.self::ENVIRONMENT] as $file) {
            $path = $this->root().'/'.$file;

            // A project may keep `.env` to itself: then nobody else reads it.
            if (!is_file($path) || trim((string) $this->git->read('ls-files', '--others', '--ignored', '--exclude-standard', '--', $file)) !== '') {
                continue;
            }

            $files[$file] = [];

            foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
                if (preg_match('/^\s*(?:export\s+)?([A-Za-z_]\w*)=(?:"([^"]*)"|\'([^\']*)\'|([^#]*?))\s*(?:#.*)?$/', $line, $match) === 1) {
                    $files[$file][$match[1]] = trim(($match[2] ?? '').($match[3] ?? '').($match[4] ?? ''));
                }
            }
        }

        return $files;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function bundles(): array
    {
        $path = $this->root().'/config/bundles.php';

        try {
            $bundles = is_file($path) ? (static fn (string $file): mixed => require $file)($path) : [];
        } catch (\Throwable) {
            return [];
        }

        return is_array($bundles) ? array_filter($bundles, 'is_array') : [];
    }

    /**
     * Where a pattern is in the PHP of the project, comments aside.
     *
     * @return list<array{0: string}>
     */
    private function code(string $pattern): array
    {
        $found = [];

        foreach ($this->sources() as $file => $source) {
            if (preg_match($pattern, $source) !== 1) {
                continue;
            }

            // Comments go, their lines stay: the numbers must not move.
            $code = implode('', array_map(
                static fn (\PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? str_repeat("\n", substr_count($token->text, "\n")) : $token->text,
                \PhpToken::tokenize($source)
            ));

            preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [, $offset]) {
                $found[] = [$file.':'.(substr_count($code, "\n", 0, (int) $offset) + 1)];
            }
        }

        return $found;
    }

    /**
     * What a line of Twig prints.
     *
     * @return list<string>
     */
    private function expressions(string $line): array
    {
        preg_match_all('/\{\{.*?\}\}/', $line, $matches);

        return $matches[0];
    }

    /**
     * @return \Generator<string, string>
     */
    private function sources(): \Generator
    {
        yield from $this->files('src', '*.php');
    }

    /**
     * @return \Generator<string, string>
     */
    private function templates(): \Generator
    {
        foreach ($this->files('templates', '*.twig') as $file => $source) {
            yield $file => (string) preg_replace_callback('/\{#.*?#\}/s', static fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")), $source);
        }
    }

    /**
     * @return \Generator<string, string>
     */
    private function files(string $folder, string $name): \Generator
    {
        if (!is_dir($this->root().'/'.$folder)) {
            return;
        }

        foreach ((new Finder())->files()->in($this->root().'/'.$folder)->name($name)->size('<= 1M')->sortByName() as $file) {
            yield $folder.'/'.str_replace('\\', '/', $file->getRelativePathname()) => $file->getContents();
        }
    }

    private function root(): string
    {
        return rtrim($this->config->projectRoot(), '/');
    }
}
