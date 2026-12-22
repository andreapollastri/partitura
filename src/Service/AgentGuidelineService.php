<?php

declare(strict_types=1);

namespace Partitura\Service;

use Partitura\Support\Markdown;

/**
 * What the agents of the project are told before any request: the files
 * they read by themselves (`AGENTS.md`, `CLAUDE.md`, …) and
 * `mate/AGENT_INSTRUCTIONS.md`, where Mate puts what each package has to
 * say.
 *
 * Mate writes a block of its own into the first ones, between two markers,
 * that points at the last. A file is read section by section, so it can be
 * said who put each one there.
 *
 * A file is found by looking its id up in what is on disk. The id in the
 * address is never turned into a path.
 */
class AgentGuidelineService
{
    /** Written by Mate, for itself or an extension of Symfony. */
    public const MATE = 'mate';

    /** Written by Mate, from Partitura. */
    public const PARTITURA = 'partitura';

    /** Written by Mate, from another package. */
    public const PACKAGE = 'package';

    /** Written by hand, by the recipe of Symfony, or by another tool. */
    public const HAND = 'hand';

    public const INSTRUCTIONS = 'mate/AGENT_INSTRUCTIONS.md';

    /**
     * The files an agent reads by itself, and which agent that is.
     *
     * @var array<string, string>
     */
    public const FILES = [
        'AGENTS.md' => 'Cursor, Codex, GitHub Copilot, Junie, and the agents that read AGENTS.md',
        'CLAUDE.md' => 'Claude Code',
        self::INSTRUCTIONS => 'the agents AGENTS.md sends there',
        'GEMINI.md' => 'Gemini CLI',
        '.github/copilot-instructions.md' => 'GitHub Copilot',
        '.junie/guidelines.md' => 'Junie',
        '.windsurfrules' => 'Windsurf',
    ];

    /**
     * The folders that hold one file for each rule.
     *
     * @var array<string, array{reader: string, kind: string}>
     */
    public const FOLDERS = [
        '.cursor/rules' => ['reader' => 'Cursor', 'kind' => 'agent'],
    ];

    protected const MAX_BYTES = 1_048_576;

    protected const MAX_FILES = 80;

    public function __construct(
        protected ConfigService $config,
    ) {
    }

    /**
     * Every file, with who reads it and who wrote what is in it. The text
     * itself is left out.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $files = [];

        foreach ($this->files() as $file) {
            $content = $this->read($file['path']);
            $sections = $this->sections($content, $file['file']);

            $origins = [];

            foreach ($sections as $section) {
                $origins[$section['origin']] = ($origins[$section['origin']] ?? 0) + 1;
            }

            $modified = @filemtime($file['path']);

            $files[] = $file + [
                'bytes' => strlen($content),
                'lines' => $content === '' ? 0 : substr_count($content, "\n") + 1,
                'modified' => $modified === false ? null : $modified,
                'managed' => $this->managed($content),
                'origins' => $origins,
                'sections' => array_map(static fn (array $section): array => [
                    'key' => $section['key'],
                    'origin' => $section['origin'],
                    'source' => $section['source'],
                    'bytes' => $section['bytes'],
                ], $sections),
            ];
        }

        return $files;
    }

    /**
     * One file with its text ready to read, or null when no file carries
     * that id.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,120}$/', $id) !== 1) {
            return null;
        }

        foreach ($this->files() as $file) {
            if ($file['id'] !== $id) {
                continue;
            }

            $content = $this->read($file['path']);
            $sections = [];

            foreach ($this->sections($content, $file['file']) as $index => $section) {
                $text = Markdown::demoteTopLevel($section['markdown']);

                $sections[] = $section + [
                    'id' => 'part-'.($index + 1),
                    'html' => Markdown::toHtml($text),
                ];
            }

            $modified = @filemtime($file['path']);
            // A file Mate wrote nothing in is read as one document.
            $body = $sections === [] ? ltrim($this->body($content)) : '';

            return $file + [
                'content' => $content,
                'html' => $body === '' ? '' : Markdown::toHtml($body),
                'headings' => $body === '' ? [] : Markdown::headings($body),
                'front_matter' => $sections === [] ? $this->frontMatter($content) : [],
                'bytes' => strlen($content),
                'lines' => $content === '' ? 0 : substr_count($content, "\n") + 1,
                'modified' => $modified === false ? null : $modified,
                'managed' => $this->managed($content),
                'sections' => $sections,
            ];
        }

        return null;
    }

    /**
     * @return list<array{id: string, file: string, path: string, reader: string, kind: string}>
     */
    protected function files(): array
    {
        $root = rtrim($this->config->projectRoot(), '/\\');
        $inside = realpath($root);
        $found = [];

        if ($inside === false) {
            return [];
        }

        $candidates = [];

        foreach (self::FILES as $file => $reader) {
            $candidates[] = [$file, $reader, 'agent'];
        }

        foreach (self::FOLDERS as $folder => $about) {
            foreach ($this->within($root.'/'.$folder) as $relative) {
                $candidates[] = [$folder.'/'.$relative, $about['reader'], $about['kind']];
            }
        }

        foreach ($candidates as [$file, $reader, $kind]) {
            if (count($found) >= self::MAX_FILES) {
                break;
            }

            $path = $root.'/'.$file;
            $real = is_file($path) ? realpath($path) : false;
            $id = $this->id($file);

            // A link that leads out of the project is not followed.
            if ($real === false || $id === '' || isset($found[$id]) || !str_starts_with($real, rtrim($inside, '/\\').DIRECTORY_SEPARATOR)) {
                continue;
            }

            $found[$id] = [
                'id' => $id,
                'file' => $file,
                'path' => $path,
                'reader' => $reader,
                'kind' => $kind,
            ];
        }

        return array_values($found);
    }

    /**
     * The Markdown files of a folder, whatever their depth, as paths from
     * that folder on.
     *
     * @return list<string>
     */
    protected function within(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $item): bool => !$item->isLink()
                    && !($item->isDir() && in_array($item->getFilename(), ['skill', 'skills'], true))
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            if (count($files) >= self::MAX_FILES) {
                break;
            }

            if ($item->isFile() && preg_match('/\.mdc?$/i', $item->getFilename()) === 1) {
                $files[] = str_replace('\\', '/', substr($item->getPathname(), strlen(rtrim($folder, '/\\')) + 1));
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The text of a file, cut where Mate cut it: one part for each package
     * in its own file, its block and what is around it in the others.
     *
     * @return list<array{key: string, origin: string, source: string|null, markdown: string, bytes: int}>
     */
    protected function sections(string $content, string $file): array
    {
        if ($file === self::INSTRUCTIONS) {
            return $this->instructions($content);
        }

        if (preg_match('/<!-- BEGIN (AI_MATE_[A-Z_]+) -->(.*?)<!-- END \1 -->/s', $content, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }

        $sections = [];
        $before = trim(substr($content, 0, $match[0][1]));
        $after = trim(substr($content, $match[0][1] + strlen($match[0][0])));

        if ($before !== '') {
            $sections[] = $this->section('Before the block of Mate', self::HAND, null, $before);
        }

        $sections[] = $this->section('What Mate says', self::MATE, MateService::PACKAGE, trim($match[2][0]));

        if ($after !== '') {
            $sections[] = $this->section('After the block of Mate', self::HAND, null, $after);
        }

        return $sections;
    }

    /**
     * The file Mate writes whole: its own words, then a part for each
     * package, with a rule between them.
     *
     * @return list<array{key: string, origin: string, source: string|null, markdown: string, bytes: int}>
     */
    protected function instructions(string $content): array
    {
        $sections = [];

        foreach (preg_split('/\R\R---\R\R(?=#)/', trim($content)) ?: [] as $index => $part) {
            $title = preg_match('/^#+\s+(.+)$/m', $part, $match) === 1 ? trim($match[1]) : 'Part '.($index + 1);

            [$origin, $source] = match (true) {
                $title === 'Partitura' => [self::PARTITURA, MateService::OWN_PACKAGE],
                $index === 0 || preg_match('/\b(Mate|Symfony|Monolog)\b/', $title) === 1 => [self::MATE, MateService::PACKAGE],
                default => [self::PACKAGE, $title],
            };

            $sections[] = $this->section($title, $origin, $source, trim($part));
        }

        return $sections;
    }

    /**
     * @return array{key: string, origin: string, source: string|null, markdown: string, bytes: int}
     */
    protected function section(string $key, string $origin, ?string $source, string $markdown): array
    {
        return [
            'key' => $key,
            'origin' => $origin,
            'source' => $source,
            'markdown' => $markdown,
            'bytes' => strlen($markdown),
        ];
    }

    /**
     * The text without the front matter a rule file opens with.
     */
    protected function body(string $content): string
    {
        return preg_match('/\A\s*---[^\S\r\n]*\R.*?\R---[^\S\r\n]*(?:\R|\z)(.*)\z/s', $content, $match) === 1
            ? $match[1]
            : $content;
    }

    /**
     * What a rule file says about itself: a line for each key, as text.
     *
     * @return array<string, string>
     */
    protected function frontMatter(string $content): array
    {
        if (preg_match('/\A\s*---[^\S\r\n]*\R(.*?)\R---[^\S\r\n]*(?:\R|\z)/s', $content, $match) !== 1) {
            return [];
        }

        $facts = [];

        foreach (preg_split('/\R/', $match[1]) ?: [] as $line) {
            if (preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/', trim($line), $parts) === 1 && trim($parts[2]) !== '') {
                $facts[$parts[1]] = trim($parts[2], " \t\"'");
            }
        }

        return $facts;
    }

    protected function managed(string $content): bool
    {
        return str_contains($content, '<!-- BEGIN AI_MATE_') || str_contains($content, 'AI Mate Agent Instructions');
    }

    protected function id(string $file): string
    {
        return substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($file)), '-'), 0, 120);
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
}
