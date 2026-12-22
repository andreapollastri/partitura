<?php

declare(strict_types=1);

namespace Partitura\Service;

use Partitura\Support\Markdown;
use Symfony\Component\Yaml\Yaml;

/**
 * Every skill the agents of the project can run, to be read on the
 * dashboard, whoever brought it: the project, Partitura, another package,
 * Symfony itself, or a hand that dropped it into the folder of an agent.
 *
 * Mate installs the skill `plan` of a package as `mate-plan`: that is the
 * name shown here, since it is the one an agent and a person call it by.
 *
 * A skill is found by looking its name up in what is on disk. The name in
 * the address is never turned into a path.
 */
class SkillLibraryService
{
    /** Written for this project, in `.partitura/skills/`. */
    public const CUSTOM = 'custom';

    /** Ships with Partitura. */
    public const PACKAGED = 'packaged';

    /** Declared by the project for Mate, in `extra.ai-mate.skills`. */
    public const PROJECT = 'project';

    /** Brought by another package of the project. */
    public const PACKAGE = 'package';

    /** Brought by Mate and the extensions Symfony maintains. */
    public const SYMFONY = 'symfony';

    /** In the folder of an agent, and nowhere else. */
    public const AGENT = 'agent';

    /**
     * When one name is carried by several skills, the first of these wins.
     *
     * @var list<string>
     */
    public const ORIGINS = [self::CUSTOM, self::PACKAGED, self::PROJECT, self::PACKAGE, self::SYMFONY, self::AGENT];

    /**
     * Where an agent reads its skills from, and which agent that is.
     *
     * @var array<string, string>
     */
    public const AGENT_FOLDERS = [
        '.claude/skills' => 'Claude Code',
        '.cursor/skills' => 'Cursor',
        '.github/skills' => 'GitHub Copilot',
        '.agents/skills' => 'Codex, Amp, OpenCode, Zed',
        '.junie/skills' => 'Junie',
        '.kiro/skills' => 'Kiro',
        '.factory/skills' => 'Factory Droid',
        '.grok/skills' => 'Grok Build',
        '.pi/skills' => 'Pi',
        '.codex/skills' => 'Codex',
        '.gemini/skills' => 'Gemini CLI',
        '.opencode/skills' => 'OpenCode',
        '.windsurf/skills' => 'Windsurf',
    ];

    protected const OWN_PACKAGE = MateService::OWN_PACKAGE;

    /** A file above this is not compared nor read: it is not a skill. */
    protected const MAX_BYTES = 1_048_576;

    public function __construct(
        protected ConfigService $config,
        protected CustomSkillService $custom,
        protected MateService $mate,
    ) {
    }

    public function packagedDirectory(): string
    {
        return MateService::skillsDirectory();
    }

    /**
     * Where Composer installs the packages: `vendor`, unless the project
     * says otherwise in `composer.json`.
     */
    public function vendorDirectory(): string
    {
        $manifest = $this->manifest('composer.json');
        $folder = is_string($manifest['config']['vendor-dir'] ?? null) && trim($manifest['config']['vendor-dir']) !== ''
            ? trim($manifest['config']['vendor-dir'])
            : 'vendor';

        return rtrim($this->config->absolutePath($folder), '/\\');
    }

    /**
     * @return array{
     *     custom: list<array<string, mixed>>,
     *     packaged: list<array<string, mixed>>,
     *     project: list<array<string, mixed>>,
     *     packages: list<array<string, mixed>>,
     *     symfony: list<array<string, mixed>>,
     *     agent: list<array<string, mixed>>,
     *     agents: list<array{folder: string, agent: string, skills: int}>,
     *     mate: array{installed: bool, initialized: bool, version: string|null, invocation: string}
     * }
     */
    public function all(): array
    {
        $root = rtrim($this->config->projectRoot(), '/\\');

        $custom = $this->scan($this->folders(rtrim($this->custom->directory(), '/\\')), self::CUSTOM, '.partitura/skills', $root);
        $packaged = $this->scan($this->folders($this->packagedDirectory()), self::PACKAGED, self::OWN_PACKAGE, $this->packagedDirectory());
        [$packages, $symfony] = $this->fromPackages();
        $project = $this->fromProject($root);

        $folders = $this->agentFolders($root);
        $agent = $this->fromAgents($folders, $this->names($custom, $packaged, $packages, $symfony, $project), $root);

        $library = [
            'custom' => $custom,
            'packaged' => $packaged,
            'project' => $project,
            'packages' => $packages,
            'symfony' => $symfony,
            'agent' => $agent,
        ];

        foreach ($library as $group => $skills) {
            foreach ($skills as $index => $skill) {
                $library[$group][$index] = $this->placed($skill, $folders, $root);
            }
        }

        $agents = [];

        foreach ($folders as $folder => $label) {
            $agents[] = [
                'folder' => $folder,
                'agent' => $label,
                'skills' => count($this->folders($root.'/'.$folder)),
            ];
        }

        return $library + ['agents' => $agents, 'mate' => [
            'installed' => $this->mate->installed(),
            'initialized' => $this->mate->initialized(),
            'version' => $this->mate->version(),
            'invocation' => $this->mate->invocation(),
        ]];
    }

    /**
     * One skill with its text ready to read, or null when no skill carries
     * that name. With several skills of one name the first origin wins,
     * unless `$from` names the one that is meant.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $name, ?string $from = null): ?array
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $name) !== 1) {
            return null;
        }

        if ($from !== null && preg_match('/^[a-z0-9][a-z0-9.-]{0,160}$/', $from) !== 1) {
            return null;
        }

        $library = $this->all();
        $same = [];

        foreach (['custom', 'packaged', 'project', 'packages', 'symfony', 'agent'] as $group) {
            foreach ($library[$group] as $skill) {
                if (strcasecmp($skill['name'], $name) === 0 || strcasecmp($skill['folder'], $name) === 0) {
                    $same[] = $skill;
                }
            }
        }

        if ($same === []) {
            return null;
        }

        $skill = null;

        foreach ($same as $candidate) {
            if ($from === null ? $candidate['published'] : $candidate['id'] === $from) {
                $skill = $candidate;

                break;
            }
        }

        // Nothing published carries the name: the first one is read.
        $skill ??= $from === null ? $same[0] : null;

        if ($skill === null) {
            return null;
        }

        $content = $this->read($skill['path']);
        $body = ltrim($this->custom->body(str_replace('##MATE_INVOCATION##', $this->mate->invocation(), $content)));
        $others = [];

        foreach ($same as $candidate) {
            if ($candidate['id'] !== $skill['id']) {
                $others[] = [
                    'id' => $candidate['id'],
                    'origin' => $candidate['origin'],
                    'source' => $candidate['source'],
                    'published' => $candidate['published'],
                    'relative_path' => $candidate['relative_path'],
                ];
            }
        }

        return array_merge($skill, [
            'content' => $content,
            'html' => Markdown::toHtml($body),
            'headings' => Markdown::headings($body),
            'front_matter' => $this->frontMatter($content),
            'lines' => substr_count($content, "\n") + 1,
            'files' => $this->companions(dirname($skill['path'])),
            'others' => $others,
            'agents' => $library['agents'],
        ]);
    }

    /**
     * The folders of agents that are in the project, with the agent that
     * reads each one.
     *
     * @return array<string, string>
     */
    public function agentFolders(?string $root = null): array
    {
        $root ??= rtrim($this->config->projectRoot(), '/\\');

        return array_filter(self::AGENT_FOLDERS, static fn (string $folder): bool => is_dir($root.'/'.$folder), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The skills of the other packages, and those of the extensions Symfony
     * maintains.
     *
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    protected function fromPackages(): array
    {
        $packages = [];
        $symfony = [];

        foreach ($this->packageFolders() as $package => $found) {
            foreach ($found['skills'] as $folder) {
                $ours = str_starts_with($package, 'symfony/');

                foreach ($this->scan($this->folders($folder), $ours ? self::SYMFONY : self::PACKAGE, $package, $found['path']) as $skill) {
                    $ours ? $symfony[] = $skill : $packages[] = $skill;
                }
            }
        }

        $sort = static fn (array $a, array $b): int => [$a['source'], $a['name']] <=> [$b['source'], $b['name']];
        usort($packages, $sort);
        usort($symfony, $sort);

        return [$packages, $symfony];
    }

    /**
     * Every installed package that brings skills for Mate: what its
     * composer.json says under `extra.ai-mate.skills`, `skills` by default.
     *
     * @return array<string, array{path: string, skills: list<string>}>
     */
    public function packageFolders(): array
    {
        $file = $this->vendorDirectory().'/composer/installed.json';
        $installed = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $found = [];

        foreach (is_array($installed) ? ($installed['packages'] ?? $installed) : [] as $package) {
            $mate = is_array($package) ? ($package['extra']['ai-mate'] ?? null) : null;

            if (!is_array($mate) || ($mate['extension'] ?? true) === false || !is_string($package['name'] ?? null) || $package['name'] === self::OWN_PACKAGE) {
                continue;
            }

            $path = realpath($this->vendorDirectory().'/composer/'.($package['install-path'] ?? '../'.$package['name']));

            if ($path === false) {
                continue;
            }

            $folders = $this->declared($mate, $path);

            if ($folders !== []) {
                $found[$package['name']] = ['path' => $path, 'skills' => $folders];
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * @param array<string, mixed> $mate
     *
     * @return list<string>
     */
    protected function declared(array $mate, string $root): array
    {
        $folders = [];

        foreach ($this->strings($mate['skills'] ?? ['skills']) as $folder) {
            if (!str_contains($folder, '..') && is_dir($root.'/'.trim($folder, '/'))) {
                $folders[] = $root.'/'.trim($folder, '/');
            }
        }

        return $folders;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function fromProject(string $root): array
    {
        $mate = $this->manifest('composer.json')['extra']['ai-mate'] ?? null;

        if (!is_array($mate) || !isset($mate['skills'])) {
            return [];
        }

        $skills = [];

        foreach ($this->declared($mate, $root) as $folder) {
            $relative = ltrim(substr($folder, strlen($root)), '/');
            array_push($skills, ...$this->scan($this->folders($folder), self::PROJECT, $relative, $root));
        }

        usort($skills, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $skills;
    }

    /**
     * The skills that are in the folder of an agent and that nothing
     * accounts for: added by hand, or by a tool Partitura does not know.
     *
     * @param array<string, string> $folders
     * @param array<string, true> $known
     *
     * @return list<array<string, mixed>>
     */
    protected function fromAgents(array $folders, array $known, string $root): array
    {
        $skills = [];

        foreach ($folders as $folder => $agent) {
            foreach ($this->scan($this->folders($root.'/'.$folder), self::AGENT, $folder, $root) as $skill) {
                $key = strtolower($skill['name']);

                if (isset($known[$key]) || isset($known[strtolower($skill['folder'])]) || isset($skills[$key])) {
                    continue;
                }

                $skills[$key] = $skill;
            }
        }

        ksort($skills);

        return array_values($skills);
    }

    /**
     * The folders of skills inside one folder.
     *
     * @return list<string>
     */
    protected function folders(string $root): array
    {
        if (!is_dir($root)) {
            return [];
        }

        return array_values(array_filter(
            glob(rtrim($root, '/\\').'/*', GLOB_ONLYDIR) ?: [],
            fn (string $folder): bool => $this->skillFile($folder) !== null
        ));
    }

    protected function skillFile(string $folder): ?string
    {
        return is_file($folder.'/SKILL.md') ? $folder.'/SKILL.md' : null;
    }

    /**
     * @param list<string> $folders
     * @param string $within what a skill has to stay inside of, once its links are followed
     *
     * @return list<array<string, mixed>>
     */
    protected function scan(array $folders, string $origin, string $source, string $within): array
    {
        $skills = [];
        $inside = realpath($within);

        foreach ($folders as $directory) {
            $file = $this->skillFile($directory);
            $real = $file === null ? false : realpath($file);

            // A link that leads out of the project, or of the package, is
            // not followed.
            if ($file === null || $real === false || $inside === false || !str_starts_with($real, rtrim($inside, '/\\').DIRECTORY_SEPARATOR)) {
                continue;
            }

            $content = $this->read($file);
            $meta = $this->frontMatter($content);
            $folder = basename($directory);
            $name = is_string($meta['name'] ?? null) && trim($meta['name']) !== '' ? trim($meta['name']) : $folder;

            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $name) !== 1) {
                $name = $folder;
            }

            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $name) !== 1) {
                continue;
            }

            $description = is_string($meta['description'] ?? null) && trim($meta['description']) !== ''
                ? trim((string) preg_replace('/\s+/', ' ', $meta['description']))
                : null;
            $title = $this->custom->parseTitle($content);
            $modified = @filemtime($file);

            // The name it is called by once Mate has installed it.
            if (!in_array($origin, [self::CUSTOM, self::AGENT], true)) {
                $name = MateService::PREFIX.$folder;
            }

            $skills[] = [
                'id' => $this->id($origin, $source),
                'name' => $name,
                'folder' => $folder,
                'origin' => $origin,
                'source' => $source,
                'path' => $file,
                'relative_path' => $this->shownPath($file, $origin, $source, $within),
                'title' => $title !== null && strcasecmp($title, $name) !== 0 ? $title : null,
                'description' => $description ?? $this->custom->parseSummary($content),
                'trigger' => '/'.$name,
                // Only a skill of the team is copied by Partitura: Mate
                // installs the others.
                'registered' => $origin === self::CUSTOM ? $this->custom->isRegistered($folder) : null,
                'bytes' => strlen($content),
                'modified' => $modified === false ? null : $modified,
                'author' => is_string($meta['metadata']['author'] ?? null) ? $meta['metadata']['author'] : null,
                'license' => is_string($meta['license'] ?? null) ? $meta['license'] : null,
            ];
        }

        usort($skills, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $skills;
    }

    /**
     * Where the agents find the skill, and whether what they find is what
     * the source says.
     *
     * @param array<string, mixed> $skill
     * @param array<string, string> $folders
     *
     * @return array<string, mixed>
     */
    protected function placed(array $skill, array $folders, string $root): array
    {
        $source = $this->read($skill['path']);
        $installed = [];

        foreach ($folders as $folder => $agent) {
            foreach (array_unique([$skill['name'], $skill['folder']]) as $name) {
                $copy = $this->skillFile($root.'/'.$folder.'/'.$name);

                if ($copy === null) {
                    continue;
                }

                $installed[] = [
                    'folder' => $folder,
                    'agent' => $agent,
                    'path' => $copy,
                    'relative_path' => $folder.'/'.$name.'/'.basename($copy),
                    'state' => realpath($copy) === realpath($skill['path']) || $this->mate->sameSkill($source, $this->read($copy)) ? 'same' : 'differs',
                ];

                break;
            }
        }

        // The project can write its own version of a skill of a package:
        // Mate installs that one in its place. Or it can turn it off.
        $kept = $this->mate->stateOf($skill['source'])['skills'][$skill['folder']] ?? [];
        $skill['override'] = ($kept['mode'] ?? null) === 'override' ? 'mate/skills/'.$skill['folder'].'/SKILL.md' : null;
        $skill['disabled'] = ($kept['enabled'] ?? true) === false || ($this->mate->stateOf($skill['source'])['enabled'] ?? true) === false;
        $skill['installed'] = $installed;
        $skill['published'] = $installed !== [] || $skill['origin'] === self::AGENT;

        return $skill;
    }

    /**
     * What sits beside the skill in its folder: templates, checklists,
     * scripts the skill refers to.
     *
     * @return list<array{path: string, bytes: int}>
     */
    protected function companions(string $folder): array
    {
        $files = [];
        $base = rtrim($folder, '/\\');

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            if (count($files) >= 50) {
                break;
            }

            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));

            if ($item->isLink() || !$item->isFile() || $relative === 'SKILL.md' || in_array($item->getFilename(), ['.gitkeep', '.DS_Store', CustomSkillService::MARKER], true)) {
                continue;
            }

            $files[] = ['path' => $relative, 'bytes' => (int) $item->getSize()];
        }

        usort($files, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $files;
    }

    /**
     * The front matter as YAML, which some skills write in full: quoted
     * text, nested keys. What is not YAML is read line by line.
     *
     * @return array<string, mixed>
     */
    protected function frontMatter(string $content): array
    {
        if (preg_match('/^\s*---[^\S\r\n]*\R(.*?)\R---[^\S\r\n]*(?:\R|$)/s', $content, $matches) === 1) {
            try {
                $parsed = Yaml::parse($matches[1]);

                if (is_array($parsed)) {
                    return $parsed;
                }
            } catch (\Throwable) {
                // read line by line below
            }
        }

        return $this->custom->parseFrontMatter($content);
    }

    protected function read(string $file): string
    {
        $size = @filesize($file);

        if ($size === false || $size > self::MAX_BYTES) {
            return '';
        }

        $content = @file_get_contents($file);

        return $content === false ? '' : $content;
    }

    /**
     * @param list<array<string, mixed>> ...$groups
     *
     * @return array<string, true>
     */
    protected function names(array ...$groups): array
    {
        $names = [];

        foreach ($groups as $skills) {
            foreach ($skills as $skill) {
                $names[strtolower($skill['name'])] = true;
                $names[strtolower($skill['folder'])] = true;
            }
        }

        return $names;
    }

    /**
     * What names one skill among the ones that carry its name: made of
     * where it comes from, and looked up, never opened.
     */
    protected function id(string $origin, string $source): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($source)), '-');

        return substr($origin.($slug === '' ? '' : '.'.$slug), 0, 160);
    }

    protected function shownPath(string $file, string $origin, string $source, string $within): string
    {
        $root = rtrim($this->config->projectRoot(), '/\\').'/';
        $file = str_replace('\\', '/', $file);

        if ($origin === self::PACKAGED) {
            return 'partitura/skills/'.basename(dirname($file)).'/'.basename($file);
        }

        if (str_starts_with($file, $root)) {
            return substr($file, strlen($root));
        }

        // A package linked from elsewhere on the machine: said from its own
        // folder on, not with the path of this machine.
        return $source.'/'.ltrim(substr($file, strlen(rtrim(str_replace('\\', '/', $within), '/'))), '/');
    }

    /**
     * @return array<string, mixed>
     */
    protected function manifest(string $file): array
    {
        $path = rtrim($this->config->projectRoot(), '/\\').'/'.$file;

        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode($this->read($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return list<string>
     */
    protected function strings(mixed $value): array
    {
        return is_array($value)
            ? array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && $item !== ''))
            : [];
    }
}
