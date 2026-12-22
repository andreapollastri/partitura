<?php

declare(strict_types=1);

namespace Partitura\Service\Stack;

/**
 * `importmap.php`: the packages AssetMapper serves to the browser without
 * Node, each with its exact version.
 */
class ImportMap
{
    /**
     * The npm packages of the file, by name. The entries with a `path` are
     * the project's own files, or come with a bundle: they are no package.
     *
     * @return array<string, string>
     */
    public static function packages(string $root): array
    {
        $path = rtrim($root, '/').'/importmap.php';

        if (!is_file($path)) {
            return [];
        }

        try {
            // As AssetMapper itself reads it.
            $entries = (static fn (string $file): mixed => include $file)($path);
        } catch (\Throwable) {
            return [];
        }

        $packages = [];

        foreach (is_array($entries) ? $entries : [] as $name => $entry) {
            $version = is_array($entry) ? ($entry['version'] ?? null) : null;

            if (!is_string($version) || $version === '' || isset($entry['path'])) {
                continue;
            }

            $specifier = is_string($entry['package_specifier'] ?? null) ? $entry['package_specifier'] : (string) $name;

            // `bootstrap/dist/css/bootstrap.min.css` is a file of `bootstrap`.
            if (preg_match('#^(@[^/]+/[^/]+|[^@/][^/]*)#', $specifier, $match) === 1) {
                $packages[$match[1]] = $version;
            }
        }

        ksort($packages);

        return $packages;
    }
}
