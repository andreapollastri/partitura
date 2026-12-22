<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Download;
use Partitura\Service\ConfigService;
use Partitura\Support\MimeTypes;
use Partitura\Support\MockupAssetResolver;
use Partitura\Support\MockupCssProcessor;
use Partitura\Support\MockupHtmlProcessor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class MockupController
{
    public function __construct(
        protected ConfigService $config,
        protected MockupAssetResolver $assets,
        protected MockupHtmlProcessor $htmlProcessor,
        protected MockupCssProcessor $cssProcessor,
    ) {
    }

    public function __invoke(string $spec, ?string $path = null): Response|BinaryFileResponse
    {
        if (!$this->config->mockupsBrowsable()) {
            throw new NotFoundHttpException();
        }

        if (!$this->isValidSpec($spec)) {
            throw new NotFoundHttpException();
        }

        if ($path === null && str_contains($spec, '.')) {
            $orphan = $this->assets->resolveOrphanAsset($spec);

            if ($orphan !== null) {
                return $this->fileResponse($orphan, $spec);
            }
        }

        $relativePath = $this->resolveRelativePath($path);
        $mockupsRoot = rtrim($this->mockupsRoot(), DIRECTORY_SEPARATOR);
        $specRoot = $mockupsRoot.DIRECTORY_SEPARATOR.$spec;
        $absolutePath = $this->assets->resolveMockupFile($mockupsRoot, $spec.'/'.$relativePath);

        if ($absolutePath === null) {
            $absolutePath = $this->resolveFallbackAsset($specRoot, $spec, $relativePath);
        }

        if ($absolutePath === null || !is_file($absolutePath)) {
            throw new NotFoundHttpException();
        }

        if ($this->isHtml($relativePath)) {
            $html = (string) file_get_contents($absolutePath);

            return new Response(
                $this->htmlProcessor->process($html, $spec, $specRoot, $relativePath),
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            );
        }

        if ($this->isCss($relativePath)) {
            $css = (string) file_get_contents($absolutePath);

            return new Response(
                $this->cssProcessor->process($css, $spec, $specRoot, $relativePath, $this->detectDesignSystemFromFilename($relativePath)),
                200,
                ['Content-Type' => 'text/css; charset=UTF-8']
            );
        }

        return $this->fileResponse($absolutePath, $relativePath);
    }

    protected function resolveFallbackAsset(string $specRoot, string $spec, string $relativePath): ?string
    {
        $resolved = $this->assets->resolveAssetReference(
            $spec,
            $specRoot,
            dirname(str_replace('\\', '/', $relativePath)) === '.'
                ? ''
                : dirname(str_replace('\\', '/', $relativePath)),
            basename($relativePath),
            $this->detectDesignSystemFromFilename($relativePath)
        );

        return $resolved['path'] ?? null;
    }

    protected function detectDesignSystemFromFilename(string $relativePath): ?string
    {
        $basename = basename($relativePath);

        if (preg_match('/^(easyadmin|sonata|ux-toolkit|bootstrap-5|tailwind|adminlte)-tokens\.css$/', $basename, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    protected function fileResponse(string $absolutePath, string $relativePath): BinaryFileResponse
    {
        return Download::file($absolutePath, [
            'Content-Type' => MimeTypes::forPath($relativePath),
        ]);
    }

    protected function isValidSpec(string $spec): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $spec);
    }

    protected function resolveRelativePath(?string $path): string
    {
        $path = trim($path ?? '', '/');

        if ($path === '') {
            return 'index.html';
        }

        return $path;
    }

    protected function mockupsRoot(): string
    {
        return $this->assets->mockupsRoot();
    }

    protected function isHtml(string $relativePath): bool
    {
        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        return in_array($extension, ['html', 'htm'], true);
    }

    protected function isCss(string $relativePath): bool
    {
        return strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)) === 'css';
    }
}
