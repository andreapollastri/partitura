<?php

declare(strict_types=1);

namespace Partitura\Support;

use Symfony\Component\Dotenv\Dotenv;

/**
 * What the `.env` files put in the environment of this process, and how to
 * keep it out of a command started from here.
 *
 * Symfony loads `.env`, `.env.local`, and the files of the environment in
 * use into `$_ENV`, and a process started from here inherits that. A test
 * run started that way finds the `DATABASE_URL` and the `APP_ENV` of
 * development already set, and a test that boots a kernel may empty the
 * database the developer works on. Started without those variables, the
 * command reads the files itself, those of `test` when it is a test, as it
 * does in a terminal.
 */
final class DotenvVariables
{
    /** Where Symfony lists the names it took from the files. */
    private const LIST = 'SYMFONY_DOTENV_VARS';

    /** What makes a command run where it is: never taken away. */
    private const KEPT = ['PATH', 'HOME', 'USERPROFILE', 'APPDATA', 'LANG', 'TERM'];

    /**
     * The names the files set. Symfony leaves out those the shell or the CI
     * job had already set: a real variable wins over a file.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        $names = array_filter(explode(',', self::current(self::LIST) ?? ''), static fn (string $name): bool => $name !== '');

        return array_values(array_diff(array_unique($names), self::KEPT));
    }

    /**
     * The environment that takes them away from a Symfony process (`false`
     * unsets a variable).
     *
     * @return array<string, false>
     */
    public static function withheld(): array
    {
        $names = self::names();

        return $names === [] ? [] : array_fill_keys([...$names, self::LIST], false);
    }

    /**
     * A variable the shell or the CI job set, not a file — or null.
     */
    public static function outside(string $name): ?string
    {
        return in_array($name, self::names(), true) ? null : self::current($name);
    }

    /**
     * What a dotenv file sets, or an empty list when it cannot be read. A
     * file that asks for a command to run — `$(…)`, which Symfony would run
     * — is read without that value.
     *
     * @return array<string, string>
     */
    public static function values(?string $file = null): array
    {
        $file ??= App::environmentFile();
        $contents = is_file($file) && is_readable($file) ? (string) file_get_contents($file) : '';
        $contents = preg_replace('/^.*\$\(.*$/m', '', $contents) ?? '';

        try {
            return (new Dotenv())->parse($contents, $file);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * What the files of an environment set together, read in the order
     * Symfony gives them: the later one wins.
     *
     * @return array<string, string>
     */
    public static function valuesFor(string $environment): array
    {
        $files = ['.env', ...($environment === 'test' ? [] : ['.env.local']), '.env.'.$environment, '.env.'.$environment.'.local'];
        $values = [];

        foreach ($files as $file) {
            $values = [...$values, ...self::values(App::path($file))];
        }

        return $values;
    }

    private static function current(string $name): ?string
    {
        foreach ([$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)] as $value) {
            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }
}
