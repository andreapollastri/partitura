<?php

declare(strict_types=1);

namespace Partitura\Support;

use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\String\u;

final class Str
{
    public static function after(string $subject, string $search): string
    {
        return $search === '' ? $subject : array_reverse(explode($search, $subject, 2))[0];
    }

    public static function ascii(string $value): string
    {
        return u($value)->ascii()->toString();
    }

    /**
     * `front-desk_checkIn` → `Front Desk Check In`.
     */
    public static function headline(string $value): string
    {
        $words = preg_split('/[\s_-]+|(?<=[\p{Ll}\d])(?=\p{Lu})/u', $value, -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1), $words));
    }

    public static function studly(string $value): string
    {
        return str_replace(' ', '', self::headline($value));
    }

    /**
     * Whether a name matches a pattern with `*` in it.
     *
     * @param string|iterable<string> $patterns
     */
    public static function is(string|iterable $patterns, string $value): bool
    {
        foreach (is_iterable($patterns) ? $patterns : [$patterns] as $pattern) {
            if ($pattern === $value || preg_match('#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).'\z#su', $value) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function limit(string $value, int $limit = 100, string $end = '...'): string
    {
        return mb_strwidth($value, 'UTF-8') <= $limit ? $value : rtrim(mb_strimwidth($value, 0, $limit, '', 'UTF-8')).$end;
    }

    public static function slug(string $value, string $separator = '-'): string
    {
        return (new AsciiSlugger('en', ['en' => ['@' => 'at']]))->slug(str_replace(['_', "'", '’', '.'], ['-', '', '', ''], $value), $separator)->lower()->toString();
    }

    public static function random(int $length = 16): string
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $random = '';

        for ($i = 0; $i < $length; ++$i) {
            $random .= $alphabet[random_int(0, 61)];
        }

        return $random;
    }

    public static function uuid(): string
    {
        return Uuid::v4()->toRfc4122();
    }

    /**
     * One that sorts by the time it was made.
     */
    public static function orderedUuid(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public static function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/iD', $value) === 1;
    }
}
