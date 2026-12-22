<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Download;
use Partitura\Service\ConfigService;
use Partitura\Support\MimeTypes;
use Partitura\Support\MockupAssetResolver;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MockupAssetsController
{
    public function __construct(
        protected ConfigService $config,
        protected MockupAssetResolver $assets,
    ) {
    }

    public function __invoke(string $path): Response|BinaryFileResponse
    {
        if (!$this->config->mockupAssetsBrowsable()) {
            throw new NotFoundHttpException();
        }

        $absolutePath = $this->assets->resolveDesignSystemsFile($path);

        if ($absolutePath === null) {
            throw new NotFoundHttpException();
        }

        return Download::file($absolutePath, [
            'Content-Type' => MimeTypes::forPath($path),
        ]);
    }
}
