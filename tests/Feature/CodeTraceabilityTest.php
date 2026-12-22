<?php

declare(strict_types=1);

use Partitura\Service\CodeTraceabilityService;
use Partitura\Service\ConfigService;
use Partitura\Tests\Support\Console;

it('adds traceability PHPDoc while preserving existing tags', function (): void {
    $source = <<<'PHP'
<?php

class TraceFixture
{
    public function plain(): void
    {
    }

    /**
     * Old API.
     *
     * @deprecated Use plain().
     */
    public function old(): void
    {
    }

    public function closure(): callable
    {
        return function (): void {};
    }
}
PHP;

    $service = service(CodeTraceabilityService::class);
    [$annotated, $changed] = $service->annotate(
        $source,
        'US-001 | Login | TASK-01: Create model',
        ['.partitura/docs/devs/auth.md']
    );

    expect($changed)->toBe(3)
        ->and(substr_count($annotated, 'US-001 | Login | TASK-01: Create model'))->toBe(3)
        ->and(substr_count($annotated, '@see .partitura/docs/devs/auth.md'))->toBe(3)
        ->and($annotated)->toContain('@deprecated Use plain().');

    [$secondPass, $secondChanged] = $service->annotate(
        $annotated,
        'US-001 | Login | TASK-01: Create model',
        ['.partitura/docs/devs/auth.md']
    );

    expect($secondChanged)->toBe(0)
        ->and($secondPass)->toBe($annotated);
});

it('backfills existing code through trace-code and honors the setting', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    addSpec();
    planSpec();

    $directory = project_path('app/TraceabilityFixtures');
    $file = $directory.'/Example.php';
    is_dir($directory) || mkdir($directory, 0755, true);
    file_put_contents($file, "<?php\n\nclass Example\n{\n    public function run(): void {}\n}\n");

    try {
        $this->console('partitura:trace-code', [
            'spec' => 'US-001',
            '--task' => 'TASK-01',
            '--see' => ['.partitura/docs/devs/auth.md'],
            '--path' => [$file],
        ])->assertSuccessful();

        expect(file_get_contents($file))
            ->toContain('US-001 | Login | TASK-01: Create model')
            ->toContain('@see .partitura/docs/devs/auth.md');

        service(ConfigService::class)->updateSettings(['traceability_comments' => false]);

        expect(Console::call('partitura:trace-code', [
            'spec' => 'US-001',
            '--see' => ['.partitura/docs/devs/auth.md'],
            '--path' => [$file],
        ]))->toBe(4)
            ->and(Console::output())->toContain('Traceability comments are disabled');
    } finally {
        @unlink($file);
        @rmdir($directory);
        @rmdir(dirname($directory));
    }
});
