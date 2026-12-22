<?php

declare(strict_types=1);

namespace Partitura\Tests\Support;

/**
 * The project the suite works in, for this process alone. The tests write
 * into it — `.partitura/`, branches, `.env.local` — so two runs at the same
 * time would undo each other's work if they shared it.
 */
final class ScratchProject
{
    private static ?string $home = null;

    public static function path(): string
    {
        // The project takes its name from its folder.
        return self::home().'/shop';
    }

    public static function cache(): string
    {
        return self::home().'/cache';
    }

    /**
     * The project as every test finds it.
     */
    public static function reset(): void
    {
        self::remove(self::path());

        foreach (['config', 'var/log', 'src', 'bin', 'templates'] as $folder) {
            mkdir(self::path().'/'.$folder, 0755, true);
        }

        self::write('composer.json', (string) json_encode([
            'name' => 'partitura/shop',
            'require' => ['php' => '>=8.2', 'symfony/framework-bundle' => '*'],
            'require-dev' => [
                'friendsofphp/php-cs-fixer' => '^3.0',
                'phpstan/phpstan' => '^2.0',
                'phpstan/phpstan-symfony' => '^2.0',
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        self::write('.env', "APP_ENV=dev\nAPP_SECRET=\n");
        self::write('src/Kernel.php', "<?php\n\nnamespace App;\n\nclass Kernel extends \\Symfony\\Component\\HttpKernel\\Kernel {}\n");
        self::write('config/bundles.php', "<?php\n\nreturn [\n    Partitura\\PartituraBundle::class => ['dev' => true, 'test' => true],\n];\n");
    }

    public static function write(string $file, string $contents): void
    {
        $path = self::path().'/'.$file;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);
    }

    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                self::remove($path.'/'.$item);
            }
        }

        @rmdir($path);
    }

    private static function home(): string
    {
        if (self::$home !== null) {
            return self::$home;
        }

        $home = sys_get_temp_dir().'/partitura-tests/'.getmypid().'-'.bin2hex(random_bytes(3));
        mkdir($home, 0755, true);

        // The process that made it removes it: a child forked by a test has the same handler.
        $owner = getmypid();
        register_shutdown_function(static function () use ($home, $owner): void {
            if (getmypid() === $owner) {
                self::remove($home);
            }
        });

        // Resolved: on macOS the folder for temporary files is behind a link,
        // and the paths the bundle works out are compared with this one.
        return self::$home = (string) realpath($home);
    }
}
