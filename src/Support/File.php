<?php

declare(strict_types=1);

namespace Partitura\Support;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

final class File
{
    public static function get(string $path): string
    {
        return is_file($path) ? (string) file_get_contents($path) : throw new \RuntimeException('There is no file at '.$path.'.');
    }

    /**
     * @return list<SplFileInfo>
     */
    public static function allFiles(string $directory, bool $hidden = false): array
    {
        return array_values(iterator_to_array(
            Finder::create()->files()->ignoreDotFiles(!$hidden)->ignoreVCS(false)->in($directory)->sortByName(),
            false,
        ));
    }

    public static function ensureDirectoryExists(string $path): void
    {
        (new Filesystem())->mkdir($path);
    }

    public static function move(string $from, string $to): void
    {
        (new Filesystem())->rename($from, $to, true);
    }

    public static function copyDirectory(string $from, string $to): void
    {
        (new Filesystem())->mirror($from, $to, null, ['override' => true]);
    }
}
