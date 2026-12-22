<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Request;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\SearchService;
use Partitura\Support\App;
use Partitura\Support\Markdown;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The search of the top bar: every result the signed-in role may open,
 * as JSON for the command menu (Ctrl/⌘ K) and as a page of its own; and
 * the reader of the documents the search finds under `.partitura/`.
 */
class SearchController
{
    public function __construct(
        protected ConfigService $config,
        protected SearchService $search,
        protected DashboardSession $session,
    ) {
    }

    public function index(Request $request): View
    {
        $this->guard();

        $query = trim((string) $request->query('q', ''));
        $in = (string) $request->query('in', '');
        $only = array_key_exists($in, SearchService::GROUPS) ? [$in] : null;

        $results = $this->search->search($query, $this->allows(), $only !== null ? 200 : 25, $only);
        $all = $only !== null ? $this->search->search($query, $this->allows(), 1) : $results;

        return View::make('dashboard/search', [
            'query' => $query,
            'in' => $only !== null ? $in : null,
            'results' => $results,
            'counts' => array_column($all['groups'], 'total', 'key'),
            'total' => $all['total'],
        ]);
    }

    public function json(Request $request): JsonResponse
    {
        $this->guard();

        $query = trim((string) $request->query('q', ''));
        $results = $this->search->search($query, $this->allows(), 4);

        return new JsonResponse([
            'query' => $results['query'],
            'total' => $results['total'],
            'url' => App::url('partitura.dashboard.search', ['q' => $results['query']]),
            'groups' => array_map(static fn (array $group): array => [
                'key' => $group['key'],
                'label' => $group['label'],
                'icon' => $group['icon'],
                'total' => $group['total'],
                'more_url' => $group['total'] > count($group['results'])
                    ? App::url('partitura.dashboard.search', ['q' => $results['query'], 'in' => $group['key']])
                    : null,
                'results' => array_map(static fn (array $result): array => [
                    'title_html' => $result['title_html'],
                    'meta' => $result['meta'],
                    'snippet_html' => $result['snippet_html'],
                    'url' => $result['url'],
                ], $group['results']),
            ], $results['groups']),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * A Markdown or text document under `.partitura/docs/` or
     * `.partitura/research/`, read-only.
     */
    public function document(Request $request, string $path): View
    {
        $this->guard();

        $path = str_replace('\\', '/', $path);
        $folder = explode('/', $path)[0];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (!in_array($folder, SearchService::DOCUMENT_FOLDERS, true)
            || !in_array($extension, ['md', 'markdown', 'txt'], true)
            || str_contains($path, '..')) {
            throw new NotFoundHttpException();
        }

        $base = realpath($this->config->absolutePath('.partitura/'.$folder));
        $file = realpath($this->config->absolutePath('.partitura/'.$path));

        if ($base === false || $file === false || !is_file($file) || !str_starts_with($file, $base.DIRECTORY_SEPARATOR)) {
            throw new NotFoundHttpException();
        }

        $content = (string) file_get_contents($file);
        $title = basename($path);

        // The page heads with the document's title: its own `# Title` is not said twice.
        if (preg_match('/\A\s*#\s+(.+?)\s*$/m', $content, $match) === 1) {
            $title = trim($match[1]);
            $content = (string) preg_replace('/\A\s*#\s+.+?\R/', '', $content, 1);
        }

        return View::make('dashboard/document', [
            'title' => $title,
            'path' => '.partitura/'.$path,
            'html' => $extension === 'txt' ? null : Markdown::toHtml($content),
            'text' => $extension === 'txt' ? $content : null,
            'updated_at' => date('Y-m-d H:i', (int) filemtime($file)),
            'query' => trim((string) $request->query('q', '')),
        ]);
    }

    /**
     * @return callable(string): bool
     */
    protected function allows(): callable
    {
        return fn (string $area): bool => $this->session->allows($area);
    }

    protected function guard(): void
    {
        if (!$this->config->dashboardBrowsable()) {
            throw new NotFoundHttpException();
        }
    }
}
