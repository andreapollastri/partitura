<?php

declare(strict_types=1);

namespace Partitura\Http;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Download
{
    /**
     * @param array<string, string> $headers
     */
    public static function file(string $path, array $headers = []): BinaryFileResponse
    {
        return new BinaryFileResponse($path, 200, $headers);
    }

    /**
     * @param callable(): void $write
     * @param array<string, string> $headers
     */
    public static function stream(callable $write, string $name, array $headers = []): StreamedResponse
    {
        return new StreamedResponse($write(...), 200, $headers + [
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                str_replace(['/', '\\'], '-', $name),
                preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '-', $name) ?: 'download',
            ),
        ]);
    }
}
