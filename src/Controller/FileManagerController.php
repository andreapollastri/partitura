<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Partitura\Http\Download;
use Partitura\Http\Redirect;
use Partitura\Http\Request;
use Partitura\Service\Auth\AuthAuditService;
use Partitura\Service\Auth\DashboardSession;
use Partitura\Service\ConfigService;
use Partitura\Service\CustomSkillService;
use Partitura\Service\FileManagerService;
use Partitura\Support\App;
use Partitura\Support\ZipStream;
use Partitura\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FileManagerController
{
    public function __construct(
        protected ConfigService $config,
        protected FileManagerService $files,
        protected CustomSkillService $customSkills,
        protected DashboardSession $session,
        protected AuthAuditService $audit,
    ) {
    }

    public function index(): View
    {
        $this->guard();

        return View::make('dashboard/files', [
            'folders' => $this->files->summary(),
        ]);
    }

    public function browse(string $root, ?string $path = null): View
    {
        $this->guard();

        $data = $this->files->browse($root, (string) $path);

        if ($data === null) {
            throw new NotFoundHttpException();
        }

        return View::make('dashboard/files-browse', array_merge($data, [
            'can_download' => $this->canDownload(),
            'secrets_revealed' => $this->files->revealsSecrets(),
            'zip' => $data['is_directory'] && $this->canDownload() ? $this->files->url($root, (string) $data['directory'], 'zip') : null,
            'folders' => array_values($this->files->roots()),
            'browse' => fn (string $to = ''): string => $this->files->url($root, $to),
            'raw' => fn (string $of, bool $download = false): string => $this->files->url($root, $of, 'raw').($download ? '?download=1' : ''),
        ]));
    }

    /**
     * A folder as a zip, as the listing shows it, written while it downloads.
     */
    public function zip(string $root, ?string $path = null): StreamedResponse|Redirect
    {
        $this->guard();
        $this->guardDownloads();

        $zip = $this->files->zipEntries($root, (string) $path);

        if ($zip === null) {
            throw new NotFoundHttpException();
        }

        if ($zip['files'] === []) {
            return $this->back($root, (string) $path)->with('partitura_error', 'There is nothing in this folder to put in a zip.');
        }

        $this->audit->record('files.zip', [
            'root' => $root,
            'path' => (string) $path,
            'files' => count($zip['files']),
            'actor' => $this->session->name() ?? 'dashboard',
        ]);

        return Download::stream(static function () use ($zip): void {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }

            $writer = new ZipStream(static function (string $chunk): void {
                echo $chunk;
            });

            foreach ($zip['files'] as $file) {
                if ($file['content'] !== null) {
                    $writer->add($file['path'], $file['content']);

                    continue;
                }

                $handle = @fopen((string) $file['absolute'], 'rb');

                if ($handle === false) {
                    continue;
                }

                $writer->begin($file['path']);

                while (!feof($handle)) {
                    $writer->append((string) fread($handle, 1048576));
                }

                fclose($handle);
                $writer->end();
            }

            if ($zip['truncated']) {
                $writer->add('ZIP-TRUNCATED.txt', "This zip stopped at the size limit of the file manager (PARTITURA_FILE_MANAGER_MAX_ZIP_MB). Download the folders inside one by one.\n");
            }

            $writer->finish();
        }, $zip['name'], [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function raw(Request $request, string $root, string $path): BinaryFileResponse|Response
    {
        $this->guard();

        if ($request->boolean('download')) {
            $this->guardDownloads();
        }

        // A file that holds credentials goes out the way it is shown: the
        // names of its keys, and asterisks where the values are.
        $masked = $this->files->masked($root, $path);

        if ($masked !== null) {
            return new Response($masked, 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$this->downloadName($path).'"',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'no-store',
            ]);
        }

        $absolute = $this->files->file($root, $path);

        if ($absolute === null) {
            throw new NotFoundHttpException();
        }

        $delivery = $this->files->delivery($absolute);
        $inline = $delivery['inline'] && !$request->boolean('download');

        $headers = ['Content-Type' => $inline ? $delivery['type'] : 'application/octet-stream'];

        // An uploaded file is never trusted: no scripts and no requests of
        // its own, even for an SVG opened in its own tab. Browsers refuse to
        // show a sandboxed PDF, and a PDF cannot reach the page anyway.
        if ($delivery['type'] !== 'application/pdf') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox";
        }

        $response = Download::file($absolute, $headers);
        $response->setContentDisposition($inline ? 'inline' : 'attachment', $this->downloadName($absolute));

        return $response;
    }

    public function upload(Request $request, string $root): JsonResponse|Redirect
    {
        $this->guardWrites($request);

        $directory = (string) $request->input('path', '');
        $files = $request->file('files') ?? [];
        $files = is_array($files) ? $files : [$files];
        $paths = $request->input('paths', []);

        try {
            if ($files === []) {
                throw new \InvalidArgumentException('Choose at least one file or folder to upload.');
            }

            $result = $this->keepingSkillsRegistered($root, $directory, fn (): array => $this->files->upload(
                $root,
                $directory,
                $files,
                is_array($paths) ? array_values($paths) : [],
                $request->boolean('replace')
            ));
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $root, $directory, $e->getMessage());
        }

        $stored = count($result['stored']);
        $skipped = count($result['skipped']);
        $message = $stored === 1 ? '1 file uploaded.' : $stored.' files uploaded.';

        if ($skipped > 0) {
            $message .= ' '.($skipped === 1 ? '1 was skipped.' : $skipped.' were skipped.');
        }

        if ($request->expectsJson()) {
            return new JsonResponse(array_merge($result, ['message' => $message]), $stored === 0 && $skipped > 0 ? 422 : 200);
        }

        return $this->back($root, $directory)
            ->with($stored > 0 ? 'partitura_success' : 'partitura_error', $message)
            ->with('partitura_details', array_map(
                static fn (array $item): string => $item['path'].' — '.$item['reason'],
                $result['skipped']
            ));
    }

    public function folder(Request $request, string $root): JsonResponse|Redirect
    {
        $this->guardWrites($request);

        $directory = (string) $request->input('path', '');

        try {
            $created = $this->keepingSkillsRegistered($root, $directory, fn (): array => $this->files->createFolder(
                $root,
                $directory,
                (string) $request->input('name', '')
            ));
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $root, $directory, $e->getMessage());
        }

        return $this->back($root, $created['path'])
            ->with('partitura_success', 'Folder “'.$created['name'].'” created.');
    }

    public function rename(Request $request, string $root): JsonResponse|Redirect
    {
        $this->guardWrites($request);

        $path = (string) $request->input('path', '');
        $directory = $this->directoryOf($path);

        try {
            $renamed = $this->keepingSkillsRegistered($root, $path, fn (): array => $this->files->rename(
                $root,
                $path,
                (string) $request->input('name', '')
            ));
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $root, $directory, $e->getMessage());
        }

        $message = '“'.$renamed['from'].'” is now “'.$renamed['name'].'”.';

        if ($renamed['is_directory'] && $this->files->isSkillFolder($root, $renamed['path'])) {
            $message .= ' The slash command follows the name in SKILL.md — update it there too.';
        }

        // Stay where the user was: the folder that holds the renamed item, or
        // the item itself when it was open on screen.
        $target = $request->boolean('open') ? $renamed['path'] : $directory;

        return $this->back($root, $target)->with('partitura_success', $message);
    }

    public function destroy(Request $request, string $root): JsonResponse|Redirect
    {
        $this->guardWrites($request);

        $path = (string) $request->input('path', '');
        $directory = $this->directoryOf($path);
        $kept = [];

        try {
            $deleted = $this->keepingSkillsRegistered($root, $path, fn (): array => $this->files->delete($root, $path), $kept);
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $root, $directory, $e->getMessage());
        }

        $message = $deleted['is_directory']
            ? 'Folder “'.$deleted['name'].'” deleted'.($deleted['removed'] > 1 ? ' with everything in it.' : '.')
            : '“'.$deleted['name'].'” deleted.';

        $response = $this->back($root, $deleted['parent'])->with('partitura_success', $message);

        if ($kept !== []) {
            $response->with('partitura_details', array_map(
                static fn (string $mirror): string => $mirror.' — a registered copy that no longer matched the skill was left in place. Remove it by hand.',
                $kept
            ));
        }

        return $response;
    }

    /**
     * Custom skills are copied into the skill folders of the agents.
     * A change under `.partitura/skills/{name}/` drops the mirror of that
     * skill first and mirrors what is left afterwards, so a deleted file or
     * a deleted skill does not live on as a slash command.
     *
     * @template T
     *
     * @param callable(): T $change
     * @param list<string> $kept
     *
     * @return T
     */
    protected function keepingSkillsRegistered(string $root, string $path, callable $change, array &$kept = []): mixed
    {
        if ($root !== 'skills') {
            return $change();
        }

        try {
            $skill = explode('/', $this->files->normalize($path))[0];
        } catch (\InvalidArgumentException) {
            $skill = '';
        }

        if ($skill !== '') {
            $kept = $this->customSkills->unregister($skill)['kept'];
        }

        try {
            return $change();
        } finally {
            try {
                $conflicts = CustomSkillService::conflicts($this->customSkills->registerAll());

                if ($conflicts !== []) {
                    App::session()->flash('partitura_details', $conflicts);
                }
            } catch (\Throwable) {
                // The files are saved; the Skills page registers on its next visit.
            }
        }
    }

    protected function directoryOf(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $position = strrpos($path, '/');

        return $position === false ? '' : substr($path, 0, $position);
    }

    protected function downloadName(string $absolute): string
    {
        $name = (string) preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '_', basename($absolute));

        return $name === '' ? 'download' : $name;
    }

    protected function back(string $root, string $path): Redirect
    {
        try {
            $path = $this->files->normalize($path);
        } catch (\InvalidArgumentException) {
            $path = '';
        }

        return Redirect::to($this->files->url($root, $path));
    }

    protected function failed(Request $request, string $root, string $directory, string $message): JsonResponse|Redirect
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message, 'stored' => [], 'skipped' => []], 422);
        }

        return $this->back($root, $directory)->with('partitura_error', $message);
    }

    protected function guard(): void
    {
        if (!$this->config->fileManagerBrowsable()) {
            throw new NotFoundHttpException();
        }

        // The values of an env file: as they are outside production, and to
        // an admin in production; masked for anyone else.
        $this->files->revealSecrets(!App::inProduction() || $this->session->isAdmin());
    }

    /**
     * Files leave the dashboard for admins only, in every environment.
     */
    protected function canDownload(): bool
    {
        return $this->session->isAdmin();
    }

    protected function guardDownloads(): void
    {
        if (!$this->canDownload()) {
            throw new AccessDeniedHttpException('Only an admin downloads from the file manager.');
        }
    }

    protected function guardWrites(Request $request): void
    {
        $this->guard();

        $root = $this->files->root((string) $request->route('root'));

        if ($root === null || $root['read_only']) {
            throw new NotFoundHttpException();
        }
    }
}
