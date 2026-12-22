<?php

declare(strict_types=1);

use Partitura\Service\ConfigService;
use Partitura\Service\FileManagerService;
use Partitura\Support\MockupAssetResolver;
use Partitura\Tests\Support\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

function material(string $relative, string $contents = 'x'): string
{
    $path = project_path('.partitura/'.$relative);

    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0755, true);
    }

    file_put_contents($path, $contents);

    return $path;
}

/**
 * Outside the `testing` environment the CSRF check is live, so a write has
 * to carry the session token like the dashboard forms do.
 *
 * @param array<string, mixed> $data
 *
 * @return array<string, mixed>
 */
function signed(array $data = []): array
{
    return $data + ['_token' => csrfToken()];
}

it('lists the five material folders with what each one is for', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/files')
        ->assertOk()
        ->assertSee('File manager')
        ->assertSee('.partitura/brand/', false)
        ->assertSee('Logo, palette, typography, and the brand guide.', false)
        ->assertSee('.partitura/client-materials/', false)
        ->assertSee('Briefs, analyses, and documents supplied by the client.', false)
        ->assertSee('.partitura/design-systems/', false)
        ->assertSee('Visual references and tokens the mockups are built on.', false)
        ->assertSee('.partitura/legacy/', false)
        ->assertSee('Snapshots of the old system to port or migrate.', false)
        ->assertSee('.partitura/skills/', false)
        ->assertSee('Your custom skills, one folder per slash command.', false)
        // and the project itself, to read
        ->assertSee('/partitura/files/project', false)
        ->assertSee('The application itself: code, config, templates, and tests. Folders that start with a dot (.git, .partitura) are left out.', false)
        ->assertSee('Read only', false)
        ->assertSee('Counted without vendor/, node_modules/', false);

    $this->get('/partitura')
        ->assertOk()
        ->assertSee('>File manager</a>', false);
});

it('browses a folder, its tree, and hides housekeeping files', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/logos/dark/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
    material('brand/guide.md', "# Brand guide\n\nUse the **fjord** blue.");

    $this->get('/partitura/files/brand')
        ->assertOk()
        ->assertSee('guide.md', false)
        ->assertSee('logos', false)
        ->assertSee('/partitura/files/brand/logos/dark', false)
        ->assertDontSee('.gitkeep', false);

    $this->get('/partitura/files/brand/logos/dark')
        ->assertOk()
        ->assertSee('mark.svg', false)
        ->assertSee('.partitura/brand/logos/dark/', false);

    $this->get('/partitura/files/brand/guide.md')
        ->assertOk()
        ->assertSee('<strong>fjord</strong>', false)
        ->assertSee('/partitura/files/raw/brand/guide.md?download=1', false);

    $this->get('/partitura/files/brand/logos/dark/mark.svg')
        ->assertOk()
        ->assertSee('<img src="http://localhost/partitura/files/raw/brand/logos/dark/mark.svg"', false);
});

it('uploads a folder and rebuilds its tree', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->post('/partitura/files/client-materials/upload', [
        'path' => '',
        'files' => [
            uploaded('brief.md', '# Brief'),
            uploaded('flow.txt', 'checkout'),
            uploaded('.DS_Store', 'junk'),
            uploaded('HEAD', 'ref: refs/heads/main'),
        ],
        'paths' => [
            'kickoff/brief.md',
            'kickoff/wireframes/checkout/flow.txt',
            'kickoff/.DS_Store',
            'kickoff/.git/HEAD',
        ],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('stored', [
            'kickoff/brief.md',
            'kickoff/wireframes/checkout/flow.txt',
        ])
        ->assertJsonPath('skipped', []);

    expect(project_path('.partitura/client-materials/kickoff/brief.md'))->toBeFile()
        ->and(file_get_contents(project_path('.partitura/client-materials/kickoff/wireframes/checkout/flow.txt')))->toBe('checkout')
        ->and(file_exists(project_path('.partitura/client-materials/kickoff/.DS_Store')))->toBeFalse()
        ->and(is_dir(project_path('.partitura/client-materials/kickoff/.git')))->toBeFalse();

    $this->get('/partitura/files/client-materials/kickoff/wireframes')
        ->assertOk()
        ->assertSee('checkout', false);
});

it('keeps an existing file unless replace is on', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('legacy/schema.sql', 'old');

    $this->post('/partitura/files/legacy/upload', [
        'files' => [uploaded('schema.sql', 'new')],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('stored', [])
        ->assertJsonPath('skipped.0.path', 'schema.sql');

    expect(file_get_contents(project_path('.partitura/legacy/schema.sql')))->toBe('old');

    $this->post('/partitura/files/legacy/upload', [
        'files' => [uploaded('schema.sql', 'new')],
        'replace' => '1',
    ])->assertRedirect('/partitura/files/legacy');

    expect(file_get_contents(project_path('.partitura/legacy/schema.sql')))->toBe('new');
});

it('refuses an upload that would leave the folder', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->post('/partitura/files/brand/upload', [
        'files' => [uploaded('evil.txt', 'x')],
        'paths' => ['../../evil.txt'],
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('stored', []);

    $this->post('/partitura/files/brand/upload', [
        'path' => '../',
        'files' => [uploaded('evil.txt', 'x')],
    ], ['Accept' => 'application/json'])->assertStatus(422);

    expect(file_exists(project_path('.partitura/evil.txt')))->toBeFalse()
        ->and(file_exists(project_path('evil.txt')))->toBeFalse();
});

it('creates, renames, and deletes folders and files', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/old name.png', 'png');

    $this->post('/partitura/files/brand/folder', ['path' => '', 'name' => 'Logos'])
        ->assertRedirect('/partitura/files/brand/Logos');

    expect(project_path('.partitura/brand/Logos/.gitkeep'))->toBeFile();

    $this->post('/partitura/files/brand/rename', ['path' => 'old name.png', 'name' => 'mark #1.png'])
        ->assertRedirect('/partitura/files/brand')
        ->assertSessionHas('partitura_success');

    expect(project_path('.partitura/brand/mark #1.png'))->toBeFile()
        ->and(file_exists(project_path('.partitura/brand/old name.png')))->toBeFalse();

    $this->get('/partitura/files/brand')
        ->assertOk()
        ->assertSee('/partitura/files/brand/mark%20%231.png', false);

    $this->get('/partitura/files/brand/mark%20%231.png')->assertOk();

    $this->post('/partitura/files/brand/rename', ['path' => 'Logos', 'name' => 'Marks'])
        ->assertRedirect('/partitura/files/brand');

    material('brand/Marks/nested/deep.txt', 'deep');

    $this->post('/partitura/files/brand/delete', ['path' => 'Marks'])
        ->assertRedirect('/partitura/files/brand')
        ->assertSessionHas('partitura_success');

    expect(is_dir(project_path('.partitura/brand/Marks')))->toBeFalse();

    $this->post('/partitura/files/brand/delete', ['path' => 'mark #1.png'])
        ->assertRedirect('/partitura/files/brand');

    expect(file_exists(project_path('.partitura/brand/mark #1.png')))->toBeFalse()
        ->and(is_dir(project_path('.partitura/brand')))->toBeTrue();
});

it('rejects names and targets that are not allowed', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/a.txt', 'a');
    material('brand/b.txt', 'b');

    $this->post('/partitura/files/brand/rename', ['path' => 'a.txt', 'name' => 'b.txt'])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/rename', ['path' => 'a.txt', 'name' => '../a.txt'])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/rename', ['path' => 'a.txt', 'name' => '.gitkeep'])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/rename', ['path' => '', 'name' => 'renamed'])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/delete', ['path' => ''])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/delete', ['path' => '../docs'])
        ->assertSessionHas('partitura_error');

    $this->post('/partitura/files/brand/folder', ['path' => '', 'name' => 'a/b'])
        ->assertSessionHas('partitura_error');

    expect(file_get_contents(project_path('.partitura/brand/a.txt')))->toBe('a')
        ->and(file_get_contents(project_path('.partitura/brand/b.txt')))->toBe('b')
        ->and(is_dir(project_path('.partitura/brand')))->toBeTrue()
        ->and(is_dir(project_path('.partitura/docs')))->toBeTrue();
});

it('never reads outside the folder', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    service(ConfigService::class)->updateSettings(['effort' => 'STANDARD']);

    $this->get('/partitura/files/brand/../config.yaml')->assertNotFound();
    $this->get('/partitura/files/brand/%2E%2E/config.yaml')->assertNotFound();
    $this->get('/partitura/files/raw/brand/%2E%2E/config.yaml')->assertNotFound();
    $this->get('/partitura/files/docs')->assertNotFound();
    $this->get('/partitura/files/raw/docs/PRD.md')->assertNotFound();
    $this->post('/partitura/files/docs/delete', ['path' => 'PRD.md'])->assertNotFound();

    $files = service(FileManagerService::class);

    expect($files->browse('brand', '../config.yaml'))->toBeNull()
        ->and($files->file('brand', '../config.yaml'))->toBeNull()
        ->and($files->browse('unknown'))->toBeNull();
});

it('lists a symlink without following it', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $outside = sys_get_temp_dir().'/partitura-outside-'.bin2hex(random_bytes(6));
    mkdir($outside);
    file_put_contents($outside.'/secret.txt', 'secret');

    $link = project_path('.partitura/legacy/escape');

    if (!@symlink($outside, $link)) {
        @unlink($outside.'/secret.txt');
        @rmdir($outside);
        $this->markTestSkipped('Symlinks are not available on this filesystem.');
    }

    try {
        $this->get('/partitura/files/legacy')->assertOk()->assertSee('escape', false);
        $this->get('/partitura/files/legacy/escape')->assertNotFound();
        $this->get('/partitura/files/legacy/escape/secret.txt')->assertNotFound();
        $this->get('/partitura/files/raw/legacy/escape/secret.txt')->assertNotFound();

        $this->post('/partitura/files/legacy/upload', [
            'path' => 'escape',
            'files' => [uploaded('in.txt', 'x')],
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/partitura/files/legacy/delete', ['path' => 'escape'])
            ->assertSessionHas('partitura_success');

        expect(is_link($link))->toBeFalse()
            ->and(file_get_contents($outside.'/secret.txt'))->toBe('secret')
            ->and(file_exists($outside.'/in.txt'))->toBeFalse();
    } finally {
        @unlink($link);
        @unlink($outside.'/secret.txt');
        @rmdir($outside);
    }
});

it('serves images inline and everything that can run as a download', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/logo.png', 'png-bytes');
    material('brand/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    material('legacy/index.html', '<script>alert(1)</script>');

    $image = $this->get('/partitura/files/raw/brand/logo.png')->assertOk();

    expect($image->headers->get('Content-Type'))->toBe('image/png')
        ->and($image->headers->get('Content-Disposition'))->toContain('inline')
        ->and($image->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $svg = $this->get('/partitura/files/raw/brand/mark.svg')->assertOk();

    expect($svg->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and($svg->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");

    $html = $this->get('/partitura/files/raw/legacy/index.html')->assertOk();

    expect($html->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($html->headers->get('Content-Disposition'))->toContain('attachment');

    $forced = $this->get('/partitura/files/raw/brand/logo.png?download=1')->assertOk();

    expect($forced->headers->get('Content-Disposition'))->toContain('attachment');

    $this->get('/partitura/files/legacy/index.html')
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('marks the packaged design systems', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('design-systems/acme/tokens.css', ':root{}');

    $html = $this->get('/partitura/files/design-systems')
        ->assertOk()
        ->assertSee('easyadmin', false)
        ->assertSee('acme', false)
        ->assertSee('Packaged', false)
        ->getContent();

    expect(substr_count($html, '>Packaged</span>'))->toBe(count(MockupAssetResolver::PACKAGED));
});

it('keeps the copies the agents have of a custom skill in step', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $skill = "---\nname: staging-gate\ndescription: Confirm staging is green before promote.\n---\n\n# Staging gate\n";

    $this->post('/partitura/files/skills/upload', [
        'files' => [
            uploaded('SKILL.md', $skill),
            uploaded('checklist.md', '- [ ] green'),
        ],
        'paths' => ['staging-gate/SKILL.md', 'staging-gate/checklist.md'],
    ], ['Accept' => 'application/json'])->assertOk();

    expect(project_path('.agents/skills/staging-gate/SKILL.md'))->toBeFile()
        ->and(project_path('.agents/skills/staging-gate/checklist.md'))->toBeFile();

    $this->post('/partitura/files/skills/delete', ['path' => 'staging-gate/checklist.md'])
        ->assertRedirect('/partitura/files/skills/staging-gate');

    expect(project_path('.agents/skills/staging-gate/SKILL.md'))->toBeFile()
        ->and(file_exists(project_path('.agents/skills/staging-gate/checklist.md')))->toBeFalse();

    $this->post('/partitura/files/skills/delete', ['path' => 'staging-gate'])
        ->assertRedirect('/partitura/files/skills');

    expect(is_dir(project_path('.partitura/skills/staging-gate')))->toBeFalse()
        ->and(is_dir(project_path('.agents/skills/staging-gate')))->toBeFalse()
        ->and(project_path('.partitura/skills/.gitkeep'))->toBeFile();
});

it('leaves a registered copy that is not the skill it mirrors', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('skills/deploy/SKILL.md', "---\nname: deploy\ndescription: Ours.\n---\n");

    mkdir(project_path('.agents/skills/deploy'), 0755, true);
    file_put_contents(project_path('.agents/skills/deploy/SKILL.md'), "---\nname: deploy\ndescription: Someone else's.\n---\n");

    $this->post('/partitura/files/skills/delete', ['path' => 'deploy'])
        ->assertRedirect('/partitura/files/skills')
        ->assertSessionHas('partitura_details');

    expect(is_dir(project_path('.partitura/skills/deploy')))->toBeFalse()
        ->and(file_get_contents(project_path('.agents/skills/deploy/SKILL.md')))->toContain("Someone else's.");
});

/**
 * @return array<string, string>
 */
function fileManagerZip(string $bytes): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'lp-files-');
    file_put_contents($file, $bytes);
    $zip = new ZipArchive();
    $files = [];

    try {
        expect($zip->open($file, ZipArchive::CHECKCONS))->toBeTrue();

        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $files[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
        }
    } finally {
        $zip->close();
        @unlink($file);
    }

    return $files;
}

/**
 * The bytes of a file the manager sends. A file on disk is read from there;
 * a stream is read with streamedContent().
 */
function fileManagerBody(TestResponse $response): string
{
    $raw = $response->baseResponse;

    if ($raw instanceof BinaryFileResponse) {
        return (string) file_get_contents($raw->getFile()->getPathname());
    }

    return $response->streamedContent();
}

it('is for admins alone on a shared environment', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/logo.png', 'png');
    material('client-materials/contract.md', '# Confidential');

    sharedHost();

    // No user yet: closed, and nothing can be written.
    $this->get('/partitura/files')->assertStatus(503);
    $this->get('/partitura/files/raw/client-materials/contract.md')->assertStatus(503);
    $this->post('/partitura/files/brand/delete', signed(['path' => 'logo.png']))->assertStatus(503);

    dashboardUser('andrea');
    dashboardUser('dev', 'correct-horse-battery', 'dev');

    $this->get('/partitura/files/zip/brand')->assertRedirect('/partitura/login');
    $this->get('/partitura/files/brand')->assertRedirect('/partitura/login');
    signInDashboard('dev')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertDontSee('>File manager</a>', false);
    $this->get('/partitura/files')->assertForbidden();
    $this->get('/partitura/files/client-materials/contract.md')->assertForbidden();
    $this->get('/partitura/files/raw/client-materials/contract.md?download=1')->assertForbidden();
    $this->get('/partitura/files/zip/client-materials')->assertForbidden();
    dashboardPost('/partitura/files/brand/delete', ['path' => 'logo.png'])->assertForbidden();
    dashboardPost('/partitura/files/brand/upload', ['files' => [uploaded('x.txt', 'x')]])->assertForbidden();
    expect(project_path('.partitura/brand/logo.png'))->toBeFile()
        ->and(file_exists(project_path('.partitura/brand/x.txt')))->toBeFalse();
    dashboardPost('/partitura/logout');

    signInDashboard('andrea')->assertRedirect('/partitura');
    $this->get('/partitura')->assertOk()->assertSee('>File manager</a>', false);
    $this->get('/partitura/files/brand')->assertOk()->assertSee('Upload files', false)->assertSee('Download zip', false);
    dashboardPost('/partitura/files/brand/delete', ['path' => 'logo.png'])->assertRedirect('/partitura/files/brand');

    expect(file_exists(project_path('.partitura/brand/logo.png')))->toBeFalse();
});

it('zips what a folder shows, and shows an env file as it is outside production', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('client-materials/contract.md', '# Confidential contract');
    material('client-materials/app/.env', "APP_NAME=Fjord\nDB_PASSWORD=hunter2-env\n");
    material('client-materials/app/id_rsa', "-----BEGIN OPENSSH PRIVATE KEY-----\nprivate-key-bytes\n");
    material('client-materials/app/data.sqlite', 'SQLite format 3 rows');
    material('client-materials/app/worker.log', "[2026-10-01 12:00:00] local.ERROR: login failed {\"password\":\"hunter2-log\"}\n");

    // Outside production the values of .env are shown and downloaded as they are.
    $this->get('/partitura/files/client-materials/app/.env')->assertOk()->assertSee('hunter2-env', false)->assertDontSee('values hidden', false);
    $download = $this->get('/partitura/files/raw/client-materials/app/.env?download=1')->assertOk();
    expect($download->headers->get('Content-Disposition'))->toContain('attachment')
        ->and(fileManagerBody($download))->toBe("APP_NAME=Fjord\nDB_PASSWORD=hunter2-env\n");

    $this->get('/partitura/files/client-materials')->assertOk()->assertSee('Download zip', false)->assertSee('/partitura/files/zip/client-materials', false);

    $response = $this->get('/partitura/files/zip/client-materials')->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('client-materials-')->toContain('.zip');
    $files = fileManagerZip($response->streamedContent());

    expect(array_keys($files))->toContain('contract.md', 'app/.env', 'app/id_rsa', 'app/worker.log')
        ->and($files)->not->toHaveKey('app/data.sqlite')
        ->and($files['contract.md'])->toBe('# Confidential contract')
        ->and($files['app/.env'])->toContain('hunter2-env')
        ->and($files['app/id_rsa'])->not->toContain('private-key-bytes')
        ->and($files['app/worker.log'])->not->toContain('hunter2-log')->toContain('[REDACTED]');

    // A folder of its own zips alone; an empty one says so.
    expect(array_keys(fileManagerZip($this->get('/partitura/files/zip/client-materials/app')->assertOk()->streamedContent())))->toContain('.env');
    mkdir(project_path('.partitura/client-materials/empty'), 0755, true);
    $this->get('/partitura/files/zip/client-materials/empty')->assertRedirect()->assertSessionHas('partitura_error');
    $this->get('/partitura/files/zip/client-materials/../brand')->assertNotFound();
    $this->get('/partitura/files/zip/nowhere')->assertNotFound();

    // Masked again where the rule asks it: production, for anyone but an admin.
    $files = service(FileManagerService::class);
    $files->revealSecrets(false);
    expect($files->masked('client-materials', 'app/.env'))->toContain('DB_PASSWORD=')->not->toContain('hunter2-env')
        ->and($files->file('client-materials', 'app/.env'))->toBeNull();
    $zip = $files->zipEntries('client-materials', 'app');
    expect(collect($zip['files'])->firstWhere('path', '.env')['content'])->not->toContain('hunter2-env');

    // An admin in production sees it as it is.
    dashboardUser('andrea');
    forcedProduction();
    signInDashboard('andrea')->assertRedirect('/partitura/two-factor/setup');
    $this->get('/partitura/two-factor/setup')->assertOk();
    dashboardPost('/partitura/two-factor/setup', ['code' => totpCode(totpSetupSecret())])->assertRedirect('/partitura');
    $this->get('/partitura/files/client-materials/app/.env')->assertOk()->assertSee('hunter2-env', false);
    expect(array_keys(fileManagerZip($this->get('/partitura/files/zip/client-materials')->assertOk()->streamedContent())))->toContain('app/.env');
});

it('hides the file manager in production and when it is switched off', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('brand/logo.png', 'png');

    option('file_manager.enabled', false);

    $this->get('/partitura/files')->assertNotFound();
    $this->get('/partitura/files/brand')->assertNotFound();
    $this->get('/partitura/files/raw/brand/logo.png')->assertNotFound();
    $this->post('/partitura/files/brand/delete', ['path' => 'logo.png'])->assertNotFound();
    $this->get('/partitura')->assertOk()->assertDontSee('>File manager</a>', false);

    option('file_manager.enabled', true);
    $this->environment('prod');

    $this->get('/partitura/files')->assertNotFound();
    $this->get('/partitura/files/brand')->assertNotFound();
    $this->get('/partitura/files/raw/brand/logo.png')->assertNotFound();
    $this->post('/partitura/files/brand/delete', signed(['path' => 'logo.png']))->assertNotFound();

    expect(project_path('.partitura/brand/logo.png'))->toBeFile();
});

it('follows a material path moved in the project config', function (): void {
    $config = service(ConfigService::class);
    $config->writeProjectConfig(['paths' => ['client_materials' => 'intake/client/']]);

    mkdir(project_path('intake/client'), 0755, true);
    file_put_contents(project_path('intake/client/brief.md'), '# Brief');

    try {
        $this->get('/partitura/files')
            ->assertOk()
            ->assertSee('intake/client/', false);

        $this->get('/partitura/files/client-materials')
            ->assertOk()
            ->assertSee('brief.md', false);
    } finally {
        @unlink(project_path('intake/client/brief.md'));
        @unlink(project_path('intake/client/.gitkeep'));
        @rmdir(project_path('intake/client'));
        @unlink(project_path('intake/.gitkeep'));
        @rmdir(project_path('intake'));
    }
});

it('shows a folder that does not exist yet as empty, without creating it', function (): void {
    service(ConfigService::class)->writeProjectConfig();

    $brand = project_path('.partitura/brand');
    @unlink($brand.'/.gitkeep');
    rmdir($brand);

    $this->get('/partitura/files')->assertOk()->assertSee('Empty', false);

    $this->get('/partitura/files/brand')
        ->assertOk()
        ->assertSee('This folder is empty.', false);

    expect(is_dir($brand))->toBeFalse();

    $this->get('/partitura/files/brand/missing')->assertNotFound();

    $this->post('/partitura/files/brand/upload', [
        'files' => [uploaded('logo.svg', '<svg/>')],
    ], ['Accept' => 'application/json'])->assertOk();

    expect($brand.'/logo.svg')->toBeFile();
});

/**
 * A scratch folder at the top of the project, gone when the test ends: the
 * application the tests run in is shared and lives under vendor/.
 *
 * @param callable(string $probe): void $callback
 */
function withProjectProbe(callable $callback): void
{
    $probe = project_path('lp-probe');

    if (is_dir($probe)) {
        shell_exec('rm -rf '.escapeshellarg($probe));
    }

    mkdir($probe.'/deep/deeper', 0755, true);

    try {
        $callback($probe);
    } finally {
        shell_exec('rm -rf '.escapeshellarg($probe));
    }
}

it('browses the project without the folders that start with a dot', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        file_put_contents($probe.'/notes.md', "# Notes\n\nFrom the project.");
        file_put_contents($probe.'/.editorconfig', "root = true\n");
        file_put_contents($probe.'/.gitignore', "/vendor\n");

        foreach (['.git', '.github/workflows', '.idea', '.cache/deep'] as $folder) {
            mkdir($probe.'/'.$folder, 0755, true);
            file_put_contents($probe.'/'.$folder.'/inside.txt', 'hidden with its folder');
        }

        // A repository, whichever test runs first.
        commitTestGitChange('Start');

        expect(is_dir(project_path('.partitura')))->toBeTrue()
            ->and(is_dir(project_path('.git')))->toBeTrue();

        $top = $this->get('/partitura/files/project')
            ->assertOk()
            ->assertSee('Project', false)
            ->assertSee('Read only', false)
            ->assertSee('/partitura/files/project/lp-probe', false)
            ->assertSee('/partitura/files/project/composer.json', false)
            // a file that starts with a dot is a project file like any other
            ->assertSee('/partitura/files/project/.env', false)
            ->assertSee('/partitura/files/project/.gitignore', false)
            // nothing on the page writes
            ->assertDontSee('data-upload-pick="files"', false)
            ->assertDontSee('class="dropzone"', false)
            ->assertDontSee('enctype="multipart/form-data"', false)
            ->assertDontSee('id="rename-dialog"', false)
            ->assertDontSee('id="delete-dialog"', false)
            ->assertDontSee('id="folder-dialog"', false)
            ->assertDontSee('data-dialog="rename-dialog"', false)
            ->assertDontSee('data-dialog="delete-dialog"', false)
            ->getContent();

        // No folder that starts with a dot is listed, whatever it is called.
        expect(preg_match('#/partitura/files/project/\.(partitura|git|github|idea|agents|claude)(["/])#', $top))->toBe(0);

        // The same page of a material folder does write.
        $this->get('/partitura/files/brand')
            ->assertOk()
            ->assertSee('data-upload-pick="files"', false)
            ->assertSee('id="folder-dialog"', false);

        $listing = $this->get('/partitura/files/project/lp-probe')
            ->assertOk()
            ->assertSee('notes.md', false)
            ->assertSee('deep', false)
            ->assertSee('/partitura/files/project/lp-probe/.editorconfig', false)
            ->assertSee('/partitura/files/project/lp-probe/.gitignore', false)
            ->getContent();

        expect(preg_match('#/partitura/files/project/lp-probe/\.(git|github|idea|cache)(["/])#', $listing))->toBe(0)
            ->and($listing)->toContain('1 folder');

        $this->get('/partitura/files/project/lp-probe/notes.md')
            ->assertOk()
            ->assertSee('From the project.', false)
            ->assertSee('Download', false)
            ->assertDontSee('data-dialog="rename-dialog"', false)
            ->assertDontSee('data-dialog="delete-dialog"', false);

        $this->get('/partitura/files/project/lp-probe/.editorconfig')
            ->assertOk()
            ->assertSee('root = true', false);

        $this->get('/partitura/files/raw/project/lp-probe/notes.md')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        foreach ([
            '/partitura/files/project/.partitura',
            '/partitura/files/project/.partitura/config.yaml',
            '/partitura/files/raw/project/.partitura/config.yaml',
            '/partitura/files/project/.git',
            '/partitura/files/raw/project/.git/HEAD',
            '/partitura/files/project/lp-probe/.git',
            '/partitura/files/raw/project/lp-probe/.git/inside.txt',
            '/partitura/files/project/lp-probe/.github',
            '/partitura/files/project/lp-probe/.github/workflows',
            '/partitura/files/raw/project/lp-probe/.github/workflows/inside.txt',
            '/partitura/files/project/lp-probe/.idea/inside.txt',
            '/partitura/files/raw/project/lp-probe/.cache/deep/inside.txt',
            '/partitura/files/project/lp-probe/../.partitura/config.yaml',
            '/partitura/files/project/lp-probe/%2e%2e/.partitura/config.yaml',
        ] as $url) {
            expect($this->get($url)->getStatusCode())->toBe(404, $url);
        }

        // A material folder keeps the folders it was given, dot or not.
        material('legacy/old/.well-known/security.txt', 'Contact: mailto:a@example.test');
        $this->get('/partitura/files/legacy/old')->assertOk()->assertSee('.well-known', false);
        $this->get('/partitura/files/legacy/old/.well-known/security.txt')->assertOk()->assertSee('Contact:', false);
    });
});

it('shows a file that holds credentials with every value hidden', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        $mask = FileManagerService::MASK;

        expect($mask)->toBe('*****************');

        file_put_contents($probe.'/.env', implode("\n", [
            '# Application',
            'APP_NAME="Fjord Invoices"',
            'APP_KEY=base64:do-not-leak-1',
            'export STRIPE_SECRET=sk_live_do-not-leak-2',
            'EMPTY_ONE=',
            'MULTI="first do-not-leak-3',
            'second do-not-leak-4"',
            '#OLD_KEY=do-not-leak-5',
            '',
            'DB_PASSWORD = do-not-leak-6',
        ]));
        file_put_contents($probe.'/.env.production', 'DB_PASSWORD=do-not-leak');
        file_put_contents($probe.'/.env.example', 'APP_KEY=');
        file_put_contents($probe.'/auth.json', json_encode([
            'http-basic' => ['repo.example.test' => ['username' => 'do-not-leak-user', 'password' => 'do-not-leak-pass']],
            'github-oauth' => ['github.com' => 'do-not-leak-token'],
            'bearer' => [],
        ]));
        file_put_contents($probe.'/.npmrc', "registry=https://registry.example.test/\n//registry.example.test/:_authToken=do-not-leak\n");
        file_put_contents($probe.'/.netrc', "machine example.test login do-not-leak-user password do-not-leak-pass\n");
        file_put_contents($probe.'/.pgpass', "db.example.test:5432:app:do-not-leak-user:do-not-leak-pass\n");
        file_put_contents($probe.'/oauth-private.key', "-----BEGIN PRIVATE KEY-----\ndo-not-leak\n-----END PRIVATE KEY-----\n");
        file_put_contents($probe.'/database.sqlite', 'do-not-leak');
        file_put_contents($probe.'/prod.decrypt.private.php', "<?php\n\nreturn 'do-not-leak';\n");
        file_put_contents($probe.'/.env.local.php', "<?php return array (\n  'APP_ENV' => 'prod',\n  'DATABASE_URL' => 'do-not-leak',\n);\n");

        $this->get('/partitura/files/project/lp-probe')
            ->assertOk()
            ->assertSee('.env.production', false)
            ->assertSee('oauth-private.key', false)
            ->assertSee('Values hidden', false)
            ->assertSee('Not shown', false)
            ->assertDontSee('do-not-leak', false);

        // Outside production an env file is shown and downloaded as it is.
        $this->get('/partitura/files/project/lp-probe/.env')
            ->assertOk()
            ->assertSee('do-not-leak-1', false)
            ->assertDontSee('This file holds credentials.', false);
        expect($this->get('/partitura/files/raw/project/lp-probe/.env?download=1')->assertOk()->headers->get('Content-Disposition'))->toContain('.env');

        // Masked where the rule asks it — production, for anyone but an admin.
        $files = service(FileManagerService::class);
        $files->revealSecrets(false);
        $env = (string) $files->masked('project', 'lp-probe/.env');

        // The names of the keys are there, and so are the comments.
        foreach (['# Application', 'APP_NAME='.$mask, 'APP_KEY='.$mask, 'export STRIPE_SECRET='.$mask, 'EMPTY_ONE='.$mask, 'MULTI='.$mask, '#OLD_KEY='.$mask, 'DB_PASSWORD ='.$mask] as $line) {
            expect($env)->toContain($line);
        }

        expect($env)->not->toContain('do-not-leak')
            ->not->toContain('Fjord Invoices')
            // eight lines carry a value; the second line of the value written
            // over two is masked whole
            ->and(substr_count($env, $mask))->toBe(8)
            ->and($env)->toContain("MULTI={$mask}\n{$mask}\n");

        $auth = json_decode($this->get('/partitura/files/raw/project/lp-probe/auth.json')->assertOk()->getContent(), true);

        expect($auth)->toBe([
            'http-basic' => ['repo.example.test' => ['username' => $mask, 'password' => $mask]],
            'github-oauth' => ['github.com' => $mask],
            'bearer' => $mask,
        ]);

        $download = $this->get('/partitura/files/raw/project/lp-probe/.npmrc?download=1')->assertOk();

        expect($download->headers->get('Content-Disposition'))->toBe('attachment; filename=".npmrc"')
            ->and($download->headers->get('Content-Type'))->toBe('text/plain; charset=UTF-8')
            ->and($download->getContent())->not->toContain('do-not-leak');

        $this->get('/partitura/files/project/lp-probe/auth.json')
            ->assertOk()
            ->assertSee('This file holds credentials.', false)
            ->assertSee('Download, values hidden', false)
            ->assertSee('http-basic', false)
            ->assertSee('username', false)
            ->assertDontSee('do-not-leak', false);

        // A request turned the rule back on for this machine: the service is asked again, masked.
        $files->revealSecrets(false);

        expect($files->masked('project', 'lp-probe/.npmrc'))->toBe("registry={$mask}\n//registry.example.test/:_authToken={$mask}\n")
            ->and($files->masked('project', 'lp-probe/.netrc'))->toBe("machine example.test login {$mask} password {$mask}\n")
            ->and($files->masked('project', 'lp-probe/.pgpass'))->toBe("db.example.test:5432:app:{$mask}\n")
            ->and($files->masked('project', 'lp-probe/oauth-private.key'))->toBe($mask."\n")
            ->and($files->masked('project', 'lp-probe/prod.decrypt.private.php'))->toBe($mask."\n")
            ->and($files->masked('project', 'lp-probe/.env.local.php'))->toContain("'DATABASE_URL' =".$mask)->not->toContain('do-not-leak')
            ->and($files->masked('project', 'lp-probe/.env.production'))->toBe('DB_PASSWORD='.$mask)
            // a template and an ordinary file are not masked
            ->and($files->masked('project', 'lp-probe/.env.example'))->toBeNull()
            ->and($files->masked('project', 'lp-probe/missing'))->toBeNull();

        foreach (['.env', '.env.production', 'auth.json', '.npmrc', '.netrc', '.pgpass', 'oauth-private.key', 'prod.decrypt.private.php', 'database.sqlite'] as $name) {
            // The path of the real bytes is never handed out while masked.
            expect($files->file('project', 'lp-probe/'.$name))->toBeNull($name);
        }

        foreach (['auth.json', '.npmrc', '.netrc', '.pgpass', 'oauth-private.key', 'prod.decrypt.private.php', 'database.sqlite'] as $name) {
            expect($this->get('/partitura/files/project/lp-probe/'.$name)->assertOk()->getContent())->not->toContain('do-not-leak');
        }

        $files->revealSecrets(false);

        // A database is neither shown nor served.
        $this->get('/partitura/files/project/lp-probe/database.sqlite')
            ->assertOk()
            ->assertSee('is a database, so it is neither shown nor downloaded from the dashboard.', false)
            ->assertDontSee('/partitura/files/raw/', false);

        expect($this->get('/partitura/files/raw/project/lp-probe/database.sqlite')->getStatusCode())->toBe(404);

        $this->get('/partitura/files/project/lp-probe/.env.example')
            ->assertOk()
            ->assertSee('APP_KEY=', false)
            ->assertDontSee('This file holds credentials.', false);

        // The env file at the top of the project. The test writes its
        // own and puts back what was there.
        $rootEnv = project_path('.env');
        $previous = is_file($rootEnv) ? file_get_contents($rootEnv) : false;
        file_put_contents($rootEnv, "APP_NAME=Fjord\nAPP_KEY=base64:do-not-leak-root\n");

        try {
            // Outside production it is read as it is; masked, it keeps the names alone.
            $this->get('/partitura/files/project/.env')->assertOk()->assertSee('do-not-leak-root', false);
            $files->revealSecrets(false);
            expect($files->masked('project', '.env'))->toContain('APP_KEY='.$mask)->not->toContain('do-not-leak');
        } finally {
            if ($previous === false) {
                @unlink($rootEnv);
            } else {
                file_put_contents($rootEnv, $previous);
            }
        }

        // The material folders mask the same files.
        material('legacy/old/.env', 'LEGACY_TOKEN=do-not-leak');

        $this->get('/partitura/files/legacy/old/.env')
            ->assertOk()
            ->assertSee('LEGACY_TOKEN=do-not-leak', false);

        $files->revealSecrets(false);
        expect($files->masked('legacy', 'old/.env'))->toBe('LEGACY_TOKEN='.$mask);
    });
});

it('refuses every write to the project', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        file_put_contents($probe.'/keep.txt', 'kept');

        $writes = [
            ['/partitura/files/project/upload', ['path' => 'lp-probe', 'files' => [uploaded('shell.php', '<?php')]]],
            ['/partitura/files/project/folder', ['path' => 'lp-probe', 'name' => 'made']],
            ['/partitura/files/project/rename', ['path' => 'lp-probe/keep.txt', 'name' => 'moved.txt']],
            ['/partitura/files/project/delete', ['path' => 'lp-probe/keep.txt']],
        ];

        foreach ($writes as [$url, $data]) {
            expect($this->post($url, signed($data))->getStatusCode())->toBeIn([404, 405], $url);
        }

        $files = service(FileManagerService::class);

        expect(fn () => $files->upload('project', 'lp-probe', [uploaded('shell.php', '<?php')]))
            ->toThrow(InvalidArgumentException::class, 'read only')
            ->and(fn () => $files->createFolder('project', 'lp-probe', 'made'))
            ->toThrow(InvalidArgumentException::class, 'read only')
            ->and(fn () => $files->rename('project', 'lp-probe/keep.txt', 'moved.txt'))
            ->toThrow(InvalidArgumentException::class, 'read only')
            ->and(fn () => $files->delete('project', 'lp-probe/keep.txt'))
            ->toThrow(InvalidArgumentException::class, 'read only');

        expect(file_get_contents($probe.'/keep.txt'))->toBe('kept')
            ->and(is_file($probe.'/shell.php'))->toBeFalse()
            ->and(is_dir($probe.'/made'))->toBeFalse()
            ->and($files->writableRootKeys())->toBe(['brand', 'client-materials', 'design-systems', 'legacy', 'skills']);
    });
});

it('does not reach .partitura through a link inside the project', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        symlink(project_path('.partitura'), $probe.'/state');

        $this->get('/partitura/files/project/lp-probe')
            ->assertOk()
            ->assertSee('state', false);

        foreach ([
            '/partitura/files/project/lp-probe/state',
            '/partitura/files/project/lp-probe/state/config.yaml',
            '/partitura/files/raw/project/lp-probe/state/config.yaml',
        ] as $url) {
            expect($this->get($url)->getStatusCode())->toBe(404, $url);
        }
    });
});

it('unfolds the project tree along the open folder only', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        mkdir($probe.'/sibling/inside', 0755, true);

        $data = service(FileManagerService::class)->browse('project', 'lp-probe/deep');
        $top = collect($data['tree']['nodes'])->keyBy('name');

        expect($top->has('lp-probe'))->toBeTrue()
            ->and($top->has('src'))->toBeTrue()
            ->and($top->has('.partitura'))->toBeFalse()
            ->and($top->has('.git'))->toBeFalse()
            ->and($top->keys()->filter(fn (string $name): bool => str_starts_with($name, '.'))->all())->toBe([])
            // a folder off the path stays folded, whatever it holds
            ->and($top['src']['children'])->toBe([])
            ->and($top['lp-probe']['open'])->toBeTrue();

        $probeChildren = collect($top['lp-probe']['children'])->keyBy('name');

        expect($probeChildren->keys()->all())->toBe(['deep', 'sibling'])
            ->and($probeChildren['deep']['active'])->toBeTrue()
            ->and(collect($probeChildren['deep']['children'])->pluck('name')->all())->toBe(['deeper'])
            ->and($probeChildren['sibling']['children'])->toBe([]);

        // A material folder is still unfolded whole.
        material('brand/logos/dark/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $brand = service(FileManagerService::class)->browse('brand');

        expect($brand['tree']['nodes'][0]['name'])->toBe('logos')
            ->and($brand['tree']['nodes'][0]['children'][0]['name'])->toBe('dark');
    });
});

it('counts the project without vendor, node_modules, and the folders that start with a dot', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        mkdir($probe.'/vendor/pkg', 0755, true);
        mkdir($probe.'/node_modules/pkg', 0755, true);
        file_put_contents($probe.'/vendor/pkg/big.bin', str_repeat('v', 4096));
        file_put_contents($probe.'/node_modules/pkg/big.bin', str_repeat('n', 4096));
        mkdir($probe.'/.git/objects', 0755, true);
        file_put_contents($probe.'/.git/objects/pack.bin', str_repeat('g', 4096));
        file_put_contents($probe.'/.hidden-file', 'dot');
        file_put_contents($probe.'/counted.txt', 'counted');

        $measure = (new ReflectionClass(FileManagerService::class))->getMethod('measure');
        $measure->setAccessible(true);

        $whole = $measure->invoke(service(FileManagerService::class), $probe, false);
        $project = $measure->invoke(service(FileManagerService::class), $probe, true);

        expect($whole['bytes'])->toBe(4096 * 3 + 3 + 7)
            // the file that starts with a dot counts, the folder does not
            ->and($project['bytes'])->toBe(3 + 7)
            ->and($project['files'])->toBe(2)
            // deep/ and deep/deeper/ — vendor/, node_modules/ and .git/ are not walked
            ->and($project['folders'])->toBe(2);

        $top = $measure->invoke(service(FileManagerService::class), project_path(), true);
        $state = $measure->invoke(service(FileManagerService::class), project_path('.partitura'), false);

        expect($state['files'])->toBeGreaterThan(10)
            ->and($top['truncated'])->toBeFalse();
    });
});

it('reads a PDF in the page instead of sending it to its own tab', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    material('client-materials/brief.pdf', "%PDF-1.4\n%%EOF");
    material('client-materials/notes.md', '# Notes');

    $html = $this->get('/partitura/files/client-materials/brief.pdf')
        ->assertOk()
        ->assertSee('id="pdf-reader"', false)
        ->assertSee('data-src="http://localhost/partitura/files/raw/client-materials/brief.pdf"', false)
        ->assertSee('role="toolbar"', false)
        ->assertSee('Two pages side by side', false)
        ->assertSee('Zoom in', false)
        ->assertSee('Previous page', false)
        ->assertSee('Full screen', false)
        ->assertSee('Download brief.pdf', false)
        // without scripts, or without the library, the file still opens
        ->assertSee('<noscript>', false)
        ->assertSee('The reader could not start here, so the PDF opens in its own tab.', false)
        ->getContent();

    // The library is pinned to a version and checked against its hash.
    expect($html)->toMatch('#<script src="https://cdnjs\.cloudflare\.com/ajax/libs/pdf\.js/3\.11\.174/pdf\.min\.js" integrity="sha384-[A-Za-z0-9+/=]+" crossorigin="anonymous"#')
        ->toContain('data-worker="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js"');

    // The bytes the reader asks for are served inline, as a PDF.
    $raw = $this->get('/partitura/files/raw/client-materials/brief.pdf')->assertOk();

    expect($raw->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($raw->headers->get('Content-Disposition'))->toStartWith('inline');

    // Any other file has no reader on its page.
    $this->get('/partitura/files/client-materials/notes.md')
        ->assertOk()
        ->assertDontSee('id="pdf-reader"', false)
        ->assertDontSee('pdf.min.js', false);
});

it('adds, renames, and deletes in the five material folders and nowhere else', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $files = service(FileManagerService::class);

    expect($files->writableRootKeys())->toBe(['brand', 'client-materials', 'design-systems', 'legacy', 'skills'])
        ->and(array_keys(array_filter($files->roots(), fn (array $root): bool => $root['read_only'])))->toBe(['project']);

    $folders = [
        'brand' => '.partitura/brand',
        'client-materials' => '.partitura/client-materials',
        'design-systems' => '.partitura/design-systems',
        'legacy' => '.partitura/legacy',
        'skills' => '.partitura/skills',
    ];

    foreach ($folders as $root => $path) {
        $base = project_path($path);

        // a folder is added
        $this->post('/partitura/files/'.$root.'/folder', signed(['path' => '', 'name' => 'probe']))
            ->assertRedirect()
            ->assertSessionHas('partitura_success');
        expect(is_dir($base.'/probe'))->toBeTrue($root.': folder');

        // a file is added
        $this->post('/partitura/files/'.$root.'/upload', signed([
            'path' => 'probe',
            'files' => [uploaded('note.txt', 'kept')],
        ]))->assertRedirect()->assertSessionHas('partitura_success');
        expect(is_file($base.'/probe/note.txt'))->toBeTrue($root.': upload');

        // a file and a folder are renamed
        $this->post('/partitura/files/'.$root.'/rename', signed(['path' => 'probe/note.txt', 'name' => 'renamed.txt']))
            ->assertRedirect()
            ->assertSessionHas('partitura_success');
        $this->post('/partitura/files/'.$root.'/rename', signed(['path' => 'probe', 'name' => 'moved']))
            ->assertRedirect()
            ->assertSessionHas('partitura_success');
        expect(is_file($base.'/moved/renamed.txt'))->toBeTrue($root.': rename')
            ->and(is_dir($base.'/probe'))->toBeFalse($root.': rename');

        // a file and a folder are deleted
        $this->post('/partitura/files/'.$root.'/delete', signed(['path' => 'moved/renamed.txt']))
            ->assertRedirect()
            ->assertSessionHas('partitura_success');
        $this->post('/partitura/files/'.$root.'/delete', signed(['path' => 'moved']))
            ->assertRedirect()
            ->assertSessionHas('partitura_success');
        expect(file_exists($base.'/moved'))->toBeFalse($root.': delete');

        // and the page offers all of it
        $this->get('/partitura/files/'.$root)
            ->assertOk()
            ->assertSee('data-upload-pick="files"', false)
            ->assertSee('data-upload-pick="folder"', false)
            ->assertSee('id="folder-dialog"', false)
            ->assertSee('id="rename-dialog"', false)
            ->assertSee('id="delete-dialog"', false);
    }

    // The project is read: the same requests change nothing there.
    withProjectProbe(function (string $probe): void {
        file_put_contents($probe.'/keep.txt', 'kept');
        $before = scandir($probe);

        foreach ([
            ['folder', ['path' => 'lp-probe', 'name' => 'made']],
            ['upload', ['path' => 'lp-probe', 'files' => [uploaded('added.txt', 'x')]]],
            ['rename', ['path' => 'lp-probe/keep.txt', 'name' => 'moved.txt']],
            ['rename', ['path' => 'lp-probe', 'name' => 'lp-moved']],
            ['delete', ['path' => 'lp-probe/keep.txt']],
            ['delete', ['path' => 'lp-probe']],
        ] as [$action, $data]) {
            expect($this->post('/partitura/files/project/'.$action, signed($data))->getStatusCode())->toBeIn([404, 405], $action);
            expect($this->postJson('/partitura/files/project/'.$action, signed($data))->getStatusCode())->toBeIn([404, 405], $action.' (json)');
        }

        expect(scandir($probe))->toBe($before)
            ->and(file_get_contents($probe.'/keep.txt'))->toBe('kept')
            ->and(is_dir(project_path('lp-moved')))->toBeFalse();
    });
});

it('redacts a log of the project the way the Logs page does', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        mkdir($probe.'/storage/logs', 0755, true);
        file_put_contents($probe.'/storage/logs/laravel.log', implode("\n", [
            '[2026-10-01 10:00:00] production.ERROR: Payment failed for order 41 {"password":"do-not-leak-1","order":41}',
            '[2026-10-01 10:00:01] production.INFO: Authorization: Bearer do-not-leak-2',
            '[2026-10-01 10:00:02] production.INFO: APP_KEY=base64:do-not-leak-3-aaaaaaaaaaaaaaaaaaaaaaaa',
            '[2026-10-01 10:00:03] production.INFO: Order 41 shipped',
            '',
        ]));

        $this->get('/partitura/files/project/lp-probe/storage/logs')
            ->assertOk()
            ->assertSee('laravel.log', false)
            ->assertSee('Secrets redacted', false)
            ->assertDontSee('do-not-leak', false);

        $this->get('/partitura/files/project/lp-probe/storage/logs/laravel.log')
            ->assertOk()
            ->assertSee('Payment failed for order 41', false)
            ->assertSee('Order 41 shipped', false)
            ->assertSee('[REDACTED]', false)
            ->assertSee('This is a log.', false)
            ->assertDontSee('do-not-leak', false);

        $download = $this->get('/partitura/files/raw/project/lp-probe/storage/logs/laravel.log?download=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

        expect($download->headers->get('Content-Disposition'))->toContain('attachment')
            ->and($download->getContent())->toContain('Order 41 shipped')
            ->and($download->getContent())->toContain('[REDACTED]')
            ->and($download->getContent())->not->toContain('do-not-leak');
    });
});

it('leaves what Symfony compiles, the sessions, and the caches out of the project', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    withProjectProbe(function (string $probe): void {
        foreach (['var/cache/dev', 'var/sessions/dev', 'var/share/dev'] as $folder) {
            mkdir($probe.'/'.$folder, 0755, true);
            file_put_contents($probe.'/'.$folder.'/inside.php', '<?php return ["key" => "do-not-leak"];');
        }

        mkdir($probe.'/var/uploads', 0755, true);
        file_put_contents($probe.'/var/uploads/upload.txt', 'an upload');

        $this->get('/partitura/files/project/lp-probe/var')
            ->assertOk()
            ->assertSee('>uploads<', false)
            ->assertDontSee('>cache<', false)
            ->assertDontSee('>sessions<', false)
            ->assertDontSee('>share<', false);

        foreach ([
            '/partitura/files/project/lp-probe/var/cache',
            '/partitura/files/project/lp-probe/var/cache/dev/inside.php',
            '/partitura/files/raw/project/lp-probe/var/cache/dev/inside.php',
            '/partitura/files/project/lp-probe/var/sessions',
            '/partitura/files/project/lp-probe/var/sessions/dev/inside.php',
            '/partitura/files/raw/project/lp-probe/var/share/dev/inside.php',
        ] as $url) {
            expect($this->get($url)->getStatusCode())->toBe(404, $url);
        }

        $this->get('/partitura/files/raw/project/lp-probe/var/uploads/upload.txt?download=1')->assertOk();
    });
});

it('keeps the zeros of a whole size', function (): void {
    $files = service(FileManagerService::class);

    expect($files->formatBytes(512))->toBe('512 B')
        ->and($files->formatBytes(1536))->toBe('1.5 KB')
        ->and($files->formatBytes(10240))->toBe('10 KB')
        ->and($files->formatBytes(20480))->toBe('20 KB')
        ->and($files->formatBytes(104857600))->toBe('100 MB')
        ->and($files->formatBytes(2 * 1024 ** 3))->toBe('2 GB')
        ->and($files->formatBytes(1024 ** 4))->toBe('1,024 GB');
});
