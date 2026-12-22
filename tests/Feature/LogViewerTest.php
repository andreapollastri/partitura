<?php

declare(strict_types=1);

use Carbon\Carbon;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Partitura\Mcp\RunCommandTool;
use Partitura\Service\DashboardAuthService;
use Partitura\Service\DiagnosticsService;
use Partitura\Service\LogViewerService;
use Partitura\Support\Totp;
use Partitura\Tests\Support\Console;
use Partitura\Tests\Support\McpCall;

/**
 * A folder of logs outside the application, so a test never reads — or
 * leaves behind — the log of the shared skeleton.
 *
 * @param array<string, string> $files
 */
function logFolder(array $files = []): string
{
    $folder = sys_get_temp_dir().'/partitura-logs-'.bin2hex(random_bytes(6));
    mkdir($folder, 0755, true);

    foreach ($files as $name => $contents) {
        if (!is_dir(dirname($folder.'/'.$name))) {
            mkdir(dirname($folder.'/'.$name), 0755, true);
        }

        file_put_contents($folder.'/'.$name, $contents);
    }

    option('log_viewer.path', $folder);
    test()->variable('TEST_LOG_FILE', $folder.'/dev.log');
    // The pages the test opens log too: not in the file it reads.
    test()->application(['monolog' => ['handlers' => ['main' => ['type' => 'stream', 'path' => '%env(TEST_LOG_FILE)%', 'level' => 'emergency']]]]);

    $GLOBALS['partitura_log_folders'][] = $folder;

    return $folder;
}

/**
 * What Monolog writes for an exception: the message, the context as JSON
 * with the exception and its stack inside, on as many lines as the stack.
 */
function thrownEntry(string $time, string $message = 'SQLSTATE[23000]: Integrity constraint violation', int $line = 88): string
{
    return '['.str_replace(' ', 'T', $time).'.482113+00:00] request.ERROR: '.$message.' {"userId":7,"exception":"[object] (Doctrine\\\\DBAL\\\\Exception\\\\UniqueConstraintViolationException(code: 23000): '.$message.' at /var/www/html/src/Service/CustomerImporter.php:'.$line.')'."\n"
        .'[stacktrace]'."\n"
        .'#0 /var/www/html/vendor/doctrine/dbal/src/Connection.php(779): Doctrine\\\\DBAL\\\\Connection->convertException()'."\n"
        .'#1 /var/www/html/src/Service/CustomerImporter.php('.$line.'): Doctrine\\\\DBAL\\\\Connection->insert()'."\n"
        .'#2 /var/www/html/src/Kernel.php(12): App\\\\Service\\\\CustomerImporter->import()'."\n"
        .'#3 /var/www/html/vendor/symfony/http-kernel/HttpKernel.php(54): App\\\\Controller\\\\CustomerController->store()'."\n"
        .'#4 /var/www/html/public/index.php(17): Symfony\\\\Component\\\\HttpKernel\\\\Kernel->handle()'."\n"
        .'#5 {main}'."\n"
        .'"} []'."\n";
}

function sampleLog(): string
{
    return "[2026-10-01T08:00:00.000000+00:00] app.INFO: Worker started [] []\n"
        ."[2026-10-01T09:15:00.120000+00:00] doctrine.WARNING: Slow query {\"ms\":1840,\"connection\":\"mysql\"} []\n"
        .thrownEntry('2026-10-01 10:00:00')
        ."[2026-10-01T10:05:00.000000+00:00] cache.DEBUG: Cache miss for customer:42 [] []\n"
        ."[2026-10-01T11:00:00.000000+00:00] security.INFO: Login attempt {\"email\":\"ada@example.test\",\"password\":\"hunter2-do-not-show\"} []\n"
        ."[2026-10-01T11:30:00.000000+00:00] app.ERROR: Payment gateway refused: Authorization: Bearer live-token-do-not-show [] []\n"
        .thrownEntry('2026-10-01 12:00:00', 'SQLSTATE[23000]: Integrity constraint violation', 88)
        ."[2026-10-01T12:30:00.000000+00:00] app.CRITICAL: Disk almost full on /dev/sda1 [] []\n";
}

afterEach(function (): void {
    foreach ($GLOBALS['partitura_log_folders'] ?? [] as $folder) {
        shell_exec('rm -rf '.escapeshellarg($folder));
    }

    $GLOBALS['partitura_log_folders'] = [];
});

it('lists the log files and opens the one the application writes to', function (): void {
    $folder = logFolder([
        'dev.log' => sampleLog(),
        'worker.log' => "plain line\n",
        'archive/dev-2026-09-30.log' => "[2026-09-30 10:00:00] app.INFO: Yesterday \n",
        'notes.txt' => 'not a log',
    ]);
    touch($folder.'/worker.log', time() - 60);
    touch($folder.'/archive/dev-2026-09-30.log', time() - 3600);

    $files = service(LogViewerService::class)->files();

    expect(array_column($files, 'key'))->toBe(['dev.log', 'worker.log', 'archive/dev-2026-09-30.log'])
        ->and($files[0]['current'])->toBeTrue()
        ->and($files[1]['current'])->toBeFalse();

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('Logs', false)
        ->assertSee('<code>dev.log</code>', false)
        ->assertSee('The application writes here', false)
        ->assertSee('/partitura/logs/worker', false)
        ->assertSee('/partitura/logs/archive/dev-2026-09-30', false)
        ->assertDontSee('notes.txt', false)
        ->assertSee('Disk almost full', false);

    $this->get('/partitura/logs/archive/dev-2026-09-30')
        ->assertOk()
        ->assertSee('Yesterday', false)
        ->assertDontSee('The application writes here', false);

    $html = $this->get('/partitura')->assertOk()->getContent();

    expect($html)->toContain('>Logs</a>')
        ->and(strpos($html, '>Database</a>'))->toBeLessThan(strpos($html, '>Logs</a>'))
        ->and(strpos($html, '>Logs</a>'))->toBeLessThan(strpos($html, '>Git</a>'));
});

it('reads a log as entries, the newest first, with the exception taken apart', function (): void {
    logFolder(['dev.log' => sampleLog()]);
    $logs = service(LogViewerService::class);

    $page = $logs->read($logs->current());
    $entries = $page['entries'];

    expect($entries)->toHaveCount(8)
        ->and($page['next'])->toBeNull()
        ->and($page['resume'])->toBeNull()
        ->and(array_column($entries, 'level'))->toBe(['critical', 'error', 'error', 'info', 'debug', 'error', 'warning', 'info'])
        ->and($entries[0]['message'])->toBe('Disk almost full on /dev/sda1')
        ->and($entries[0]['time'])->toBe('2026-10-01 12:30:00')
        ->and($entries[0]['channel'])->toBe('app')
        // Monolog writes a context and an extra that are empty as `[] []`.
        ->and($entries[7]['message'])->toBe('Worker started');

    $thrown = $entries[1];

    expect($thrown['message'])->toBe('SQLSTATE[23000]: Integrity constraint violation')
        ->and($thrown['exception']['class'])->toBe('Doctrine\DBAL\Exception\UniqueConstraintViolationException')
        ->and($thrown['exception']['short'])->toBe('UniqueConstraintViolationException')
        ->and($thrown['exception']['code'])->toBe('23000')
        // The path of the server is read as a file of the project.
        ->and($thrown['exception']['where'])->toBe('src/Service/CustomerImporter.php:88')
        ->and($thrown['where'])->toBe('src/Service/CustomerImporter.php:88')
        ->and($thrown['context'])->toContain('"userId": 7')
        ->and($thrown['frames_total'])->toBe(6)
        ->and($thrown['frames_app'])->toBe(2)
        ->and($thrown['frames'][0])->toMatchArray(['index' => 0, 'file' => 'vendor/doctrine/dbal/src/Connection.php', 'line' => 779, 'app' => false])
        ->and($thrown['frames'][1])->toMatchArray(['file' => 'src/Service/CustomerImporter.php', 'line' => 88, 'app' => true, 'call' => 'Doctrine\DBAL\Connection->insert()'])
        // A file that is in this checkout opens in the file manager.
        ->and($thrown['frames'][2]['url'])->toEndWith('/partitura/files/project/src/Kernel.php')
        // The front controller is in every stack: it is not the application's own code.
        ->and($thrown['frames'][4])->toMatchArray(['file' => 'public/index.php', 'app' => false])
        ->and($thrown['frames'][5])->toMatchArray(['file' => '', 'call' => '{main}']);

    // A context that is JSON is told apart from the message.
    expect($entries[6]['message'])->toBe('Slow query')
        ->and($entries[6]['context'])->toContain('"ms": 1840');

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('UniqueConstraintViolationException', false)
        ->assertSee('src/Service/CustomerImporter.php:88', false)
        ->assertSee('2 in the application', false)
        ->assertSee('8 entries from 2026-10-01 08:00:00 to 2026-10-01 12:30:00', false)
        ->assertSee('Error <b>3</b>', false)
        ->assertSee('Critical <b>1</b>', false);
});

it('never shows a secret a log quotes', function (): void {
    logFolder(['dev.log' => sampleLog()]);

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('[REDACTED]', false)
        ->assertSee('ada@example.test', false)
        ->assertDontSee('hunter2-do-not-show', false)
        ->assertDontSee('live-token-do-not-show', false);

    // A search for the secret finds nothing: a match would tell its value.
    $this->get('/partitura/logs?q=hunter2')
        ->assertOk()
        ->assertSee('No entry matches.', false)
        ->assertDontSee('Login attempt', false);

    $this->get('/partitura/logs?view=groups&q=live-token')
        ->assertOk()
        ->assertSee('No entry matches.', false);
});

it('filters by level, by words, and by period', function (): void {
    Carbon::setTestNow('2026-10-01 12:45:00');
    logFolder(['dev.log' => sampleLog()]);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    // A level returns itself and every one more severe.
    expect(array_column($logs->read($file, ['level' => 'error'])['entries'], 'level'))->toBe(['critical', 'error', 'error', 'error'])
        ->and(array_column($logs->read($file, ['level' => 'warning'])['entries'], 'level'))->toBe(['critical', 'error', 'error', 'error', 'warning'])
        ->and($logs->read($file, ['level' => 'critical'])['entries'])->toHaveCount(1)
        // An unknown level is no filter.
        ->and($logs->read($file, ['level' => 'loud'])['entries'])->toHaveCount(8);

    // Every word must be there, in any case; quotes keep a phrase together.
    expect($logs->read($file, ['search' => 'customerimporter integrity'])['entries'])->toHaveCount(2)
        ->and($logs->read($file, ['search' => 'integrity worker'])['entries'])->toHaveCount(0)
        ->and($logs->read($file, ['search' => '"Slow query"'])['entries'])->toHaveCount(1)
        ->and($logs->read($file, ['search' => '"query Slow"'])['entries'])->toHaveCount(0);

    expect(array_column($logs->read($file, ['since' => '1h'])['entries'], 'time'))->toBe(['2026-10-01 12:30:00', '2026-10-01 12:00:00'])
        ->and($logs->read($file, ['since' => '2026-10-01 11:00'])['entries'])->toHaveCount(4)
        ->and($logs->read($file, ['since' => '30d'])['entries'])->toHaveCount(8)
        // What cannot be read as a moment is no filter.
        ->and($logs->read($file, ['since' => 'whenever'])['entries'])->toHaveCount(8)
        ->and($logs->understandsSince('7d'))->toBeTrue()
        ->and($logs->understandsSince('whenever'))->toBeFalse();

    $this->get('/partitura/logs?level=error&q=gateway')
        ->assertOk()
        ->assertSee('Payment <mark>gateway</mark> refused', false)
        ->assertSee('1 entry found', false)
        ->assertSee('Error and worse', false)
        ->assertDontSee('Disk almost full', false);

    Carbon::setTestNow();
});

it('pages back through a file from the entry the page above stopped at', function (): void {
    option('log_viewer.per_page', 3);
    logFolder(['dev.log' => sampleLog()]);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    $first = $logs->read($file);
    $second = $logs->read($file, ['before' => $first['next']]);
    $third = $logs->read($file, ['before' => $second['next']]);

    expect(array_column($first['entries'], 'time'))->toBe(['2026-10-01 12:30:00', '2026-10-01 12:00:00', '2026-10-01 11:30:00'])
        ->and(array_column($second['entries'], 'time'))->toBe(['2026-10-01 11:00:00', '2026-10-01 10:05:00', '2026-10-01 10:00:00'])
        ->and(array_column($third['entries'], 'time'))->toBe(['2026-10-01 09:15:00', '2026-10-01 08:00:00'])
        ->and($third['next'])->toBeNull();

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('before='.$first['next'], false)
        ->assertSee('Older', false)
        ->assertDontSee('Newest', false);

    $this->get('/partitura/logs?before='.$first['next'])
        ->assertOk()
        ->assertSee('Login attempt', false)
        ->assertDontSee('Disk almost full', false)
        ->assertSee('Newest', false);
});

it('counts the repeats, the thing logged the most first', function (): void {
    $log = sampleLog();

    for ($minute = 10; $minute < 15; ++$minute) {
        $log .= "[2026-10-01 13:{$minute}:00] app.WARNING: Retrying job 4{$minute} for customer 'acme-{$minute}' \n";
    }

    // The same exception thrown from another line is another bug.
    $log .= thrownEntry('2026-10-01 14:00:00', 'SQLSTATE[23000]: Integrity constraint violation', 102);

    logFolder(['dev.log' => $log]);
    $logs = service(LogViewerService::class);

    $groups = $logs->groups($logs->current());
    $rows = $groups['groups'];

    expect($groups['entries'])->toBe(14)
        ->and($groups['total'])->toBe(9)
        ->and($rows[0]['count'])->toBe(5)
        ->and($rows[0]['message'])->toBe("Retrying job 414 for customer 'acme-14'")
        ->and($rows[0]['first'])->toBe('2026-10-01 13:10:00')
        ->and($rows[0]['last'])->toBe('2026-10-01 13:14:00')
        ->and($rows[1]['count'])->toBe(2)
        ->and($rows[1]['where'])->toBe('src/Service/CustomerImporter.php:88')
        ->and($rows[2]['count'])->toBe(1);

    expect($logs->groups($logs->current(), ['level' => 'error'])['total'])->toBe(4);

    $this->get('/partitura/logs?view=groups')
        ->assertOk()
        ->assertSee('×5', false)
        ->assertSee('×2', false)
        ->assertSee('9 of 9 things logged, in 14 entries', false)
        ->assertSee('Every time it was logged', false);
});

it('reads what Monolog itself writes for an exception with a cause', function (string $formatter): void {
    $folder = logFolder();

    try {
        try {
            throw new InvalidArgumentException('The "currency" is not one we take');
        } catch (InvalidArgumentException $cause) {
            throw new RuntimeException('Import failed for customer 42', 7, $cause);
        }
    } catch (RuntimeException $exception) {
        $format = $formatter === 'json' ? new JsonFormatter() : new LineFormatter(null, null, true);
        $format->includeStacktraces();
        $logger = new Logger('app', [(new StreamHandler($folder.'/dev.log'))->setFormatter($format)]);
        $logger->error($exception->getMessage(), ['customer' => 42, 'exception' => $exception]);
    }

    $logs = service(LogViewerService::class);
    $entry = $logs->read($logs->current())['entries'][0];

    expect($entry['level'])->toBe('error')
        ->and($entry['message'])->toBe('Import failed for customer 42')
        ->and($entry['exception']['class'])->toBe('RuntimeException')
        ->and($entry['exception']['code'])->toBe('7')
        ->and($entry['exception']['file'])->toEndWith('tests/Feature/LogViewerTest.php')
        ->and($entry['previous'])->toHaveCount(1)
        ->and($entry['previous'][0]['class'])->toBe('InvalidArgumentException')
        ->and($entry['previous'][0]['message'])->toBe('The "currency" is not one we take')
        ->and($entry['context'])->toContain('"customer": 42')
        ->and($entry['frames'])->not->toBeEmpty()
        ->and($entry['ago'])->not->toBeNull();

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('Caused by', false)
        ->assertSee('InvalidArgumentException', false);
})->with(['line', 'json']);

it('reads the JSON the recipe of Monolog sets in production', function (): void {
    $json = fn (string $time, string $level, string $message, array $context = [], string $channel = 'app'): string => json_encode([
        'message' => $message, 'context' => $context, 'level' => 400, 'level_name' => $level, 'channel' => $channel,
        'datetime' => $time.'.100000+00:00', 'extra' => new stdClass(),
    ])."\n";

    logFolder(['dev.log' => $json('2026-10-01T10:00:00', 'INFO', 'Matched route "home".', ['route' => 'home'], 'request')
        .$json('2026-10-01T10:00:01', 'ERROR', 'Login refused', ['password' => 'hunter2-do-not-show'], 'security')
        .$json('2026-10-01T10:00:02', 'ERROR', 'Order 41 failed')
        .$json('2026-10-01T10:00:03', 'ERROR', 'Order 42 failed')]);
    $logs = service(LogViewerService::class);
    $file = $logs->current();
    $entries = $logs->read($file)['entries'];

    expect($logs->overview($file))->toMatchArray(['format' => 'json', 'entries' => 4, 'levels' => ['error' => 3, 'info' => 1], 'from' => '2026-10-01T10:00:00', 'to' => '2026-10-01T10:00:03'])
        ->and(array_column($entries, 'message'))->toBe(['Order 42 failed', 'Order 41 failed', 'Login refused', 'Matched route "home".'])
        ->and(array_column($entries, 'channel'))->toBe(['app', 'app', 'security', 'request'])
        ->and($entries[3]['context'])->toContain('"route": "home"')
        ->and($entries[2]['context'])->toContain('[REDACTED]')
        ->and($entries[2]['body'])->not->toContain('hunter2')
        ->and($logs->read($file, ['level' => 'error', 'since' => '2026-10-01 10:00:02'])['entries'])->toHaveCount(2)
        ->and($logs->groups($file)['total'])->toBe(3)
        ->and($logs->groups($file)['groups'][0]['count'])->toBe(2);
});

it('reads a file that is not in a format of Monolog a line at a time', function (): void {
    logFolder(['worker.log' => "Processing: App\\Jobs\\SendInvoice\nProcessed:  App\\Jobs\\SendInvoice\n\nFailed:     App\\Jobs\\SyncStock\n"]);
    $logs = service(LogViewerService::class);
    $file = $logs->find('worker.log');

    expect($logs->overview($file))->toMatchArray(['format' => 'plain', 'entries' => 3, 'levels' => []])
        ->and(array_column($logs->read($file)['entries'], 'message'))->toBe(['Failed:     App\Jobs\SyncStock', 'Processed:  App\Jobs\SendInvoice', 'Processing: App\Jobs\SendInvoice'])
        // No levels and no dates: those filters are left out, the words are not.
        ->and($logs->read($file, ['level' => 'error', 'since' => '1h'])['entries'])->toHaveCount(3)
        ->and($logs->read($file, ['search' => 'syncstock'])['entries'])->toHaveCount(1);

    $this->get('/partitura/logs/worker')
        ->assertOk()
        ->assertSee('read a line at a time', false)
        ->assertSee('SyncStock', false)
        ->assertDontSee('name="level"', false);
});

it('finds every entry of a large file once, whatever the piece it falls in', function (): void {
    $folder = logFolder();
    $handle = fopen($folder.'/dev.log', 'wb');
    fwrite($handle, "a line written before the first entry\n");

    // Entries of every length, so the pieces the file is read in cut them
    // in the header, in the message, and in the stack.
    for ($index = 1; $index <= 6000; ++$index) {
        $level = $index % 50 === 0 ? 'ERROR' : 'INFO';
        $entry = sprintf("[2026-10-01 %02d:%02d:%02d] app.%s: entry-%05d %s \n", intdiv($index, 3600) % 24, intdiv($index, 60) % 60, $index % 60, $level, $index, str_repeat('x', $index % 211));

        if ($index % 7 === 0) {
            $entry .= str_repeat("#0 /var/www/html/vendor/package/src/File.php(12): Some\\\\Class->call()\n", 1 + $index % 5);
        }

        fwrite($handle, $entry);
    }

    // One entry far longer than a piece: its start is kept, the rest counted.
    fwrite($handle, '[2026-10-02 00:00:00] app.ERROR: entry-huge '.str_repeat('y', 700000)." \n");
    fwrite($handle, "[2026-10-02 00:00:01] app.INFO: entry-last \n");
    fclose($handle);

    expect(filesize($folder.'/dev.log'))->toBeGreaterThan(1500000);

    option('log_viewer.scan_mb', 1);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    $overview = $logs->overview($file);

    // The counts are of the megabyte one request reads.
    expect($overview['complete'])->toBeFalse()
        ->and($overview['entries'])->toBeLessThan(6002)
        ->and($overview['to'])->toBe('2026-10-02 00:00:01');

    $seen = [];
    $before = null;
    $requests = 0;

    do {
        $page = $logs->read($file, ['limit' => 200, 'before' => $before]);

        foreach ($page['entries'] as $entry) {
            $seen[] = $entry['message'];
        }

        $before = $page['next'] ?? $page['resume'];
    } while ($before !== null && ++$requests < 200);

    expect($seen)->toHaveCount(6003)
        ->and($seen[0])->toBe('entry-last')
        ->and($seen[1])->toStartWith('entry-huge yyyy')
        ->and($seen[2])->toStartWith('entry-06000')
        ->and($seen[6001])->toStartWith('entry-00001')
        ->and($seen[6002])->toBe('a line written before the first entry')
        ->and(array_unique(array_map(static fn (string $message): string => substr($message, 0, 11), $seen)))->toHaveCount(6003);

    // The huge one says how long it was, and that its start is what is shown.
    $huge = $logs->read($file, ['search' => 'entry-huge'])['entries'][0];

    expect($huge['truncated'])->toBeTrue()
        ->and($huge['bytes'])->toBeGreaterThan(700000)
        ->and(strlen($huge['body']))->toBeLessThan(20000);

    // A search that the megabyte does not answer says where it stopped.
    $search = $logs->read($file, ['search' => 'entry-00001 ']);

    expect($search['entries'])->toBe([])
        ->and($search['resume'])->toBeGreaterThan(0);

    $this->get('/partitura/logs?q=entry-00001')
        ->assertOk()
        ->assertSee('Keep reading older', false)
        ->assertSee('before='.$search['resume'], false);
});

it('downloads the log with the secrets redacted, or as written on a developer machine', function (): void {
    logFolder(['dev.log' => sampleLog()]);

    $response = $this->get('/partitura/logs/dev?download=1')->assertOk();

    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('dev.log')
        ->and($response->headers->get('Content-Type'))->toContain('text/plain');

    $redacted = $response->streamedContent();

    expect($redacted)->toContain('Disk almost full')
        ->toContain('"password":"[REDACTED]"')
        ->not->toContain('hunter2-do-not-show')
        ->not->toContain('live-token-do-not-show')
        // Every line of the file is there, in the order it was written.
        ->and(substr_count($redacted, "\n"))->toBe(substr_count(sampleLog(), "\n"));

    expect($this->get('/partitura/logs/dev?download=1&secrets=1')->assertOk()->streamedContent())->toBe(sampleLog());

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('Download log', false)
        ->assertSee('Secrets as written', false);

    $this->console('partitura:install')->assertSuccessful();
    dashboardUser('andrea');
    sharedHost();

    $this->get('/partitura/logs/dev?download=1')->assertRedirect('/partitura/login');
    signInDashboard('andrea')->assertRedirect();

    // On a shared host the secrets stay redacted, asked for or not — an admin's too.
    expect($this->get('/partitura/logs/dev?download=1&secrets=1')->assertOk()->streamedContent())
        ->not->toContain('hunter2-do-not-show');

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('Download log', false)
        ->assertDontSee('Secrets as written', false)
        ->assertSee('Secrets are redacted on a shared host.', false);

    sharedHost('development');
    signInDashboard('andrea')->assertRedirect();

    expect($this->get('/partitura/logs/dev?download=1&secrets=1')->assertOk()->streamedContent())
        ->not->toContain('hunter2-do-not-show');
});

it('opens nothing that is not a log of the folder', function (): void {
    $folder = logFolder(['dev.log' => sampleLog(), 'secret.txt' => 'not a log']);
    file_put_contents(dirname($folder).'/outside-'.basename($folder).'.log', 'outside');
    symlink(dirname($folder).'/outside-'.basename($folder).'.log', $folder.'/linked.log');

    try {
        foreach (['missing', 'missing.log', 'secret', 'secret.txt', 'linked', 'linked.log', '../outside-'.basename($folder), '../outside-'.basename($folder).'.log', '..%2Foutside-'.basename($folder), '..%2Foutside-'.basename($folder).'.log', '%2Fetc%2Fhosts'] as $name) {
            $this->get('/partitura/logs/'.$name)->assertNotFound();
            $this->get('/partitura/logs/'.$name.'?download=1')->assertNotFound();
        }

        expect(array_column(service(LogViewerService::class)->files(), 'key'))->toBe(['dev.log']);
    } finally {
        unlink(dirname($folder).'/outside-'.basename($folder).'.log');
    }
});

it('names a log in the address without its .log, and still answers the address that had it', function (): void {
    logFolder([
        'dev.log' => sampleLog(),
        'archive/Worker.LOG' => "plain line\n",
        'archive/q#1 50%.log' => "another line\n",
    ]);

    // A web server may keep `.log` for itself: no link of the page ends in it.
    $html = $this->get('/partitura/logs')->assertOk()->getContent();

    expect($html)->toContain('/partitura/logs/archive/Worker"')
        ->toContain('/partitura/logs/archive/q%231%2050%25"')
        ->toContain('action="http://localhost/partitura/logs/dev"')
        ->and(preg_match('#/partitura/logs/[^"?]*\.log["?]#i', $html))->toBe(0);

    $this->get('/partitura/logs/archive/Worker')->assertOk()->assertSee('plain line', false);
    $this->get('/partitura/logs/archive/q%231%2050%25')->assertOk()->assertSee('another line', false);

    expect($this->get('/partitura/logs/dev?download=1')->assertOk()->headers->get('Content-Disposition'))->toContain('dev.log');

    // The address a bookmark kept leads to the new one, with what it asked for.
    $this->get('/partitura/logs/dev.log')->assertRedirect('/partitura/logs/dev');
    $this->get('/partitura/logs/dev.log?level=error&q=disk')->assertRedirect('/partitura/logs/dev?level=error&q=disk');
    $this->get('/partitura/logs/archive/Worker.LOG?download=1')->assertRedirect('/partitura/logs/archive/Worker?download=1');
});

it('says so when there is no log yet', function (): void {
    logFolder();

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('No log yet.', false)
        ->assertDontSee('Download log', false);

    option('log_viewer.path', sys_get_temp_dir().'/partitura-no-such-folder');

    $this->get('/partitura/logs')->assertOk()->assertSee('No log yet.', false);
});

it('shows the logs to admins, developers, and product managers on a shared host — not to a product manager in production', function (): void {
    logFolder(['dev.log' => sampleLog()]);
    $this->console('partitura:install')->assertSuccessful();

    sharedHost();
    $this->get('/partitura/logs')->assertStatus(503);

    dashboardUser('andrea');
    dashboardUser('pm', 'correct-horse-battery', 'pm');
    dashboardUser('ext', 'correct-horse-battery', 'ext');

    $this->get('/partitura/logs')->assertRedirect('/partitura/login');

    signInDashboard('ext')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertDontSee('>Logs</a>', false);
    $this->get('/partitura/logs')->assertForbidden();
    dashboardPost('/partitura/logout');

    signInDashboard('pm')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertSee('>Logs</a>', false);
    $this->get('/partitura/logs')->assertOk()->assertSee('Disk almost full', false);
    dashboardPost('/partitura/logout');

    // Production: the product manager loses the logs.
    forcedProduction();
    service(DashboardAuthService::class)->enableTotp('pm', $secret = Totp::generateSecret());
    signInDashboard('pm')->assertRedirect('/partitura/two-factor');
    dashboardPost('/partitura/two-factor', ['code' => totpCode($secret)])->assertRedirect();
    $this->get('/partitura')->assertOk()->assertDontSee('>Logs</a>', false);
    $this->get('/partitura/logs')->assertForbidden();
});

it('hides the log viewer in production and when it is switched off', function (): void {
    logFolder(['dev.log' => sampleLog()]);
    $this->console('partitura:install')->assertSuccessful();

    option('log_viewer.enabled', false);

    $this->get('/partitura/logs')->assertNotFound();
    $this->get('/partitura/logs/dev')->assertNotFound();
    $this->get('/partitura')->assertOk()->assertDontSee('>Logs</a>', false);

    option('log_viewer.enabled', true);
    $this->environment('prod');

    $this->get('/partitura/logs')->assertNotFound();
    $this->get('/partitura/logs/dev?download=1')->assertNotFound();
});

it('gives the skills the logs as lean entries, through the console', function (): void {
    logFolder(['dev.log' => sampleLog(), 'worker.log' => "plain line\n"]);

    expect(Console::call('partitura:logs', ['--level' => 'error', '--limit' => 2]))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['file']['name'])->toBe('dev.log')
        ->and($data['redacted'])->toBeTrue()
        ->and($data['format'])->toBe('monolog')
        ->and($data['holds']['levels'])->toBe(['critical' => 1, 'error' => 3, 'warning' => 1, 'info' => 2, 'debug' => 1])
        ->and($data['holds']['whole_file'])->toBeTrue()
        ->and($data['filters'])->toBe(['level' => 'error and worse'])
        ->and($data['more'])->toBeTrue()
        ->and($data['entries'])->toHaveCount(2)
        ->and($data['entries'][0])->toBe(['time' => '2026-10-01 12:30:00', 'level' => 'critical', 'channel' => 'app', 'message' => 'Disk almost full on /dev/sda1'])
        ->and($data['entries'][1])->toMatchArray([
            'class' => 'Doctrine\DBAL\Exception\UniqueConstraintViolationException',
            'where' => 'src/Service/CustomerImporter.php:88',
            // The frames of the application, not the ones of the framework.
            'frames' => [
                'src/Service/CustomerImporter.php:88 Doctrine\DBAL\Connection->insert()',
                'src/Kernel.php:12 App\Service\CustomerImporter->import()',
            ],
        ]);

    expect(Console::call('partitura:logs', ['--group' => true, '--search' => 'integrity']))->toBe(0);

    $grouped = json_decode(Console::output(), true)['data'];

    expect($grouped['grouped'])->toBeTrue()
        ->and($grouped['matched'])->toBe(2)
        ->and($grouped['distinct'])->toBe(1)
        ->and($grouped['entries'][0])->toMatchArray(['count' => 2, 'first' => '2026-10-01 10:00:00', 'time' => '2026-10-01 12:00:00']);

    expect(Console::call('partitura:logs', ['--search' => 'login']))->toBe(0)
        ->and(Console::output())->toContain('[REDACTED]')->not->toContain('hunter2-do-not-show');

    expect(Console::call('partitura:logs', ['--files' => true]))->toBe(0);

    $files = json_decode(Console::output(), true);

    expect($files['kind'])->toBe('log_files')
        ->and(array_column($files['data']['files'], 'name'))->toEqualCanonicalizing(['dev.log', 'worker.log']);

    expect(Console::call('partitura:logs', ['--file' => 'worker.log']))->toBe(0)
        ->and(json_decode(Console::output(), true)['data']['entries'])->toBe([['message' => 'plain line']]);
});

it('refuses what the logs command cannot read', function (): void {
    logFolder(['dev.log' => sampleLog()]);

    $this->console('partitura:logs', ['--level' => 'loud'])->assertExitCode(2);
    $this->console('partitura:logs', ['--since' => 'whenever'])->assertExitCode(2);
    $this->console('partitura:logs', ['--file' => '../.env'])->assertExitCode(4);

    option('diagnostics.enabled', false);

    $this->console('partitura:logs')->assertExitCode(4);
});

it('answers the logs command with nothing when nothing was logged', function (): void {
    logFolder();

    expect(Console::call('partitura:logs', ['--group' => true, '--level' => 'warning']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['file'])->toBeNull()
        ->and($data['entries'])->toBe([])
        ->and($data['hint'])->toContain('No .log file');
});

it('lets an agent read the logs through the MCP tool', function (): void {
    logFolder(['dev.log' => sampleLog()]);

    McpCall::tool(RunCommandTool::class, ['command' => 'partitura:logs', 'parameters' => ['--group' => true, '--level' => 'error', '--since' => '2026-10-01']])
        ->assertHasNoErrors()
        ->assertSee('CustomerImporter')
        ->assertDontSee('hunter2-do-not-show');
});

it('redacts a secret written as JSON, and leaves code alone', function (): void {
    $service = service(DiagnosticsService::class);

    expect($service->redact('Login {"email":"a@b.test","password":"hunter2","api_token":"abc123","remember":true}'))
        ->toBe('Login {"email":"a@b.test","password":"[REDACTED]","api_token":"[REDACTED]","remember":true}')
        ->and($service->redact('{"client_secret":"a \"quoted\" value","count":3}'))
        ->toBe('{"client_secret":"[REDACTED]","count":3}')
        // `Password::min()` is a call, not a password.
        ->and($service->redact('#3 /app/Rules.php(12): Illuminate\Validation\Rules\Password::min()'))
        ->toBe('#3 /app/Rules.php(12): Illuminate\Validation\Rules\Password::min()')
        ->and($service->redact('password: hunter2'))->toBe('password: [REDACTED]')
        ->and($service->redact('password=hunter2 failed login'))->toBe('password=[REDACTED] failed login');
});

it('has the bug and error skills read the logs every time', function (): void {
    $root = dirname(__DIR__, 2);
    $bug = (string) file_get_contents($root.'/skills/partitura-bug/SKILL.md');
    $error = (string) file_get_contents($root.'/skills/partitura-error/SKILL.md');

    expect($bug)->toContain('php bin/console partitura:logs --group --level=warning --since=7d')
        ->toContain('**every time**')
        ->toContain('- **Logs:**')
        ->not->toContain('optional runtime snapshot')
        ->and($error)->toContain('php bin/console partitura:logs --group --search=')
        ->toContain('**every time**')
        ->and(strlen($error))->toBeLessThanOrEqual(10500);

    foreach ([$bug, $error] as $skill) {
        preg_match_all('/partitura:([a-z0-9-]+)/', $skill, $matches);

        foreach (array_unique($matches[1]) as $command) {
            expect(array_key_exists('partitura:'.$command, Console::all()))->toBeTrue($command);
        }
    }
});

it('opens a log that was just emptied', function (): void {
    logFolder(['dev.log' => '']);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    expect($logs->overview($file))->toMatchArray(['entries' => 0, 'complete' => true])
        ->and($logs->read($file)['entries'])->toBe([])
        ->and($logs->groups($file)['groups'])->toBe([]);

    $this->get('/partitura/logs')->assertOk()->assertSee('This log is empty.', false);

    expect(Console::call('partitura:logs'))->toBe(0)
        ->and(json_decode(Console::output(), true)['data']['entries'])->toBe([]);
});

it('redacts the lists, the numbers, and the JSON in a string a context holds', function (): void {
    $service = service(DiagnosticsService::class);

    // What `$request->headers->all()` and a body logged as text look like.
    $line = 'Request {"headers":{"cookie":["MOCKSESSID=abc123"],"x-api-key":["sk-abc"],"php-auth-pw":["s3cret"],"accept":["*/*"]},'
        .'"body":"{\"password\":\"hunter2\",\"name\":\"Ada\"}","api_key":987654,"tokens":{"access":"aaa","refresh":["bbb","c]c"]},'
        .'"prompt_tokens":1500,"token_ttl":3600,"remember_token":null,"user":"ada"}';

    expect($service->redact($line))->toBe(
        'Request {"headers":{"cookie":"[REDACTED]","x-api-key":"[REDACTED]","php-auth-pw":"[REDACTED]","accept":["*/*"]},'
        .'"body":"{\"password\":\"[REDACTED]\",\"name\":\"Ada\"}","api_key":"[REDACTED]","tokens":"[REDACTED]",'
        // How many tokens, and how long one lives, is not a secret.
        .'"prompt_tokens":1500,"token_ttl":3600,"remember_token":null,"user":"ada"}'
    )
        // A value the line cuts short is hidden to the end of the line.
        ->and($service->redact('{"email":"a@b.test","password":"hunter2 cut in the mid'))->toBe('{"email":"a@b.test","password":"[REDACTED]"')
        ->and($service->redact('{"cookie":["a=1","b=2'))->toBe('{"cookie":"[REDACTED]"')
        // What is redacted stays redacted, and stays JSON.
        ->and($service->redact($service->redact($line)))->toBe($service->redact($line))
        ->and(json_decode(substr($service->redact($line), 8), true))->toBeArray();

    // A value far longer than a pattern can follow is still one value.
    $long = $service->redact('{"file":"'.str_repeat('QUJD', 50000).'","password":"hunter2","secret":"'.str_repeat('ab\"', 30000).'","next":"visible"}');

    expect($long)->toEndWith('","password":"[REDACTED]","secret":"[REDACTED]","next":"visible"}');
});

it('shows nothing of a line it could not check for secrets', function (): void {
    $service = service(DiagnosticsService::class);
    $jit = ini_get('pcre.jit');
    $limit = ini_get('pcre.backtrack_limit');

    // A pattern that gives up: the line is hidden, not shown as it was written.
    ini_set('pcre.jit', '0');
    ini_set('pcre.backtrack_limit', '1');

    try {
        expect($service->redact('{"file":"x","password":"hunter2"}'))->toBe(DiagnosticsService::UNCHECKED)
            ->and($service->redact('password=hunter2 failed login'))->toBe(DiagnosticsService::UNCHECKED);
    } finally {
        ini_set('pcre.jit', (string) $jit);
        ini_set('pcre.backtrack_limit', (string) $limit);
    }

    expect($service->redact('password=hunter2 failed login'))->toBe('password=[REDACTED] failed login');
});

it('redacts a secret that sits where an entry or a line is cut', function (): void {
    // The value starts before the 16 KB an entry shows and ends after them.
    $entry = '[2026-10-01 10:00:00] app.INFO: Import '.json_encode([
        'rows' => str_repeat('r', 16300),
        'password' => 'hunter2-do-not-show-'.str_repeat('p', 400),
        'after' => 'the cut',
    ])." \n";

    // The key ends one piece of the download, its value starts the next.
    $head = '[2026-10-01 11:00:00] app.INFO: Dump {"rows":"';
    $tail = '","password":"';
    $line = $head.str_repeat('d', 1048576 - strlen($head) - strlen($tail)).$tail.'hunter2-do-not-show","after":"the piece"}'." \n";

    $log = $entry.$line."[2026-10-01 12:00:00] app.INFO: Last \n";

    logFolder(['dev.log' => $log]);
    $logs = service(LogViewerService::class);
    $entries = $logs->read($logs->current())['entries'];

    expect($entries)->toHaveCount(3)
        ->and($entries[2]['truncated'])->toBeTrue()
        ->and(strlen($entries[2]['body']))->toBeLessThanOrEqual(16384)
        ->and($entries[2]['body'])->toContain('"password":"[REDACTED]"')
        ->and(implode(' ', array_column($entries, 'body')))->not->toContain('hunter2');

    $this->get('/partitura/logs')->assertOk()->assertDontSee('hunter2', false);

    $download = $this->get('/partitura/logs/dev?download=1')->assertOk()->streamedContent();

    expect($download)->not->toContain('hunter2')
        ->toContain('more bytes of this line left out: too long to check for secrets]')
        ->toContain('app.INFO: Last')
        ->and(substr_count($download, "\n"))->toBe(3)
        // As written, on a developer machine, every byte is there.
        ->and($this->get('/partitura/logs/dev?download=1&secrets=1')->assertOk()->streamedContent() === $log)->toBeTrue();
});

it('shows the start of an entry longer than the pieces a file is read in', function (): void {
    $first = "[2026-10-01 08:00:00] app.INFO: First \n";
    $thrown = thrownEntry('2026-10-01 10:00:00');

    // The entry starts 60 bytes before the end of a piece, counted from the
    // end of the file as the reader counts them, and fills two more.
    $long = $thrown.str_repeat('z', 2 * 262144 + 60 - strlen($thrown) - 1)."\n";

    logFolder(['dev.log' => $first.$long]);
    $logs = service(LogViewerService::class);
    $entry = $logs->read($logs->current())['entries'][0];

    expect($entry['bytes'])->toBe(2 * 262144 + 60)
        ->and($entry['truncated'])->toBeTrue()
        ->and($entry['exception']['class'])->toBe('Doctrine\DBAL\Exception\UniqueConstraintViolationException')
        ->and($entry['where'])->toBe('src/Service/CustomerImporter.php:88')
        ->and($entry['frames_total'])->toBe(6)
        ->and($entry['frames_app'])->toBe(2)
        ->and($logs->read($logs->current(), ['search' => 'CustomerController'])['entries'])->toHaveCount(1)
        ->and($logs->groups($logs->current())['groups'][0]['where'])->toBe('src/Service/CustomerImporter.php:88');
});

it('tells the message from a context that holds a brace of its own', function (): void {
    $entry = static fn (string $time, string $sql): string => '['.$time.'] app.ERROR: Import {failed} for a customer {"sql":"'.$sql.'","userId":7,"exception":"[object] (RuntimeException(code: 0): Import failed at /var/www/html/src/Service/CustomerImporter.php:88)'."\n"
        .'[stacktrace]'."\n"
        .'#0 {main}'."\n"
        .'"} '."\n";

    logFolder(['dev.log' => $entry('2026-10-01 10:00:00', 'insert into t values {x}').$entry('2026-10-01 11:00:00', 'insert into t values {y} and {z}')]);
    $logs = service(LogViewerService::class);
    $read = $logs->read($logs->current())['entries'][0];

    expect($read['message'])->toBe('Import {failed} for a customer')
        ->and($read['context'])->toContain('"sql": "insert into t values {y} and {z}"')->toContain('"userId": 7')
        // The same thing logged twice, whatever its context held.
        ->and($logs->groups($logs->current()))->toMatchArray(['total' => 1, 'entries' => 2]);
});

it('finds a class name as it is shown and as it was written', function (): void {
    logFolder(['dev.log' => sampleLog(), 'worker.log' => "Failed: App\\Jobs\\SyncStock\n"]);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    // Monolog doubles the backslashes; the page shows them single.
    expect($logs->read($file, ['search' => 'Doctrine\DBAL\Exception\UniqueConstraintViolationException'])['entries'])->toHaveCount(2)
        ->and($logs->read($file, ['search' => 'Doctrine\\\\DBAL\\\\Exception\\\\UniqueConstraintViolationException'])['entries'])->toHaveCount(2)
        ->and($logs->groups($file, ['search' => 'Exception\UniqueConstraintViolationException'])['entries'])->toBe(2)
        ->and($logs->read($file, ['search' => 'Doctrine\DBAL\NoSuchException'])['entries'])->toHaveCount(0)
        ->and($logs->read($logs->find('worker.log'), ['search' => 'App\Jobs\SyncStock'])['entries'])->toHaveCount(1)
        ->and($logs->read($logs->find('worker.log'), ['search' => 'App\\\\Jobs\\\\SyncStock'])['entries'])->toHaveCount(1);

    $this->get('/partitura/logs?q='.rawurlencode('Doctrine\DBAL\Exception\UniqueConstraintViolationException'))
        ->assertOk()
        ->assertSee('2 entries found', false)
        ->assertSee('<dt><mark>Doctrine\DBAL\Exception\UniqueConstraintViolationException</mark></dt>', false);

    expect(Console::call('partitura:logs', ['--search' => 'Doctrine\DBAL\Exception\UniqueConstraintViolationException']))->toBe(0)
        ->and(json_decode(Console::output(), true)['data']['entries'])->toHaveCount(2);
});

it('stops reading where the period asked for ends', function (): void {
    Carbon::setTestNow('2026-10-03 12:00:00');
    $folder = logFolder();
    $handle = fopen($folder.'/dev.log', 'wb');

    for ($index = 0; $index < 14000; ++$index) {
        fwrite($handle, sprintf("[2026-10-01 %02d:%02d:%02d] app.INFO: Old entry %05d %s \n", intdiv($index, 3600), intdiv($index, 60) % 60, $index % 60, $index, str_repeat('x', 60)));
    }

    // Two processes write at once: one entry a little out of its place.
    fwrite($handle, "[2026-10-03 11:50:00] app.INFO: Recent, written first \n");
    fwrite($handle, "[2026-10-03 11:40:00] app.INFO: Just before the hour \n");
    fwrite($handle, "[2026-10-03 11:55:00] app.INFO: Recent \n");
    fclose($handle);

    option('log_viewer.scan_mb', 1);
    $logs = service(LogViewerService::class);
    $file = $logs->current();

    expect($file['size'])->toBeGreaterThan(1048576);

    $day = $logs->read($file, ['since' => '15m']);

    // Nothing older can match: the page does not offer to keep reading.
    expect(array_column($day['entries'], 'message'))->toBe(['Recent', 'Recent, written first'])
        ->and($day['next'])->toBeNull()
        ->and($day['resume'])->toBeNull()
        ->and($logs->groups($file, ['since' => '15m']))->toMatchArray(['entries' => 2, 'complete' => true])
        // Without a period the megabyte is read, and there is more.
        ->and($logs->read($file, ['search' => 'nowhere'])['resume'])->toBeGreaterThan(0);

    $this->get('/partitura/logs?since=1h')
        ->assertOk()
        ->assertSee('3 entries found', false)
        ->assertDontSee('Keep reading older', false);

    expect(Console::call('partitura:logs', ['--since' => '1h']))->toBe(0)
        ->and(json_decode(Console::output(), true)['data'])->toMatchArray(['more' => false]);

    Carbon::setTestNow();
});

it('counts the repeats of a log where nothing repeats without keeping every entry', function (): void {
    $folder = logFolder();
    $handle = fopen($folder.'/dev.log', 'wb');
    $letters = static fn (int $number): string => strtr(str_pad(base_convert((string) $number, 10, 26), 4, '0', STR_PAD_LEFT), '0123456789', 'qrstuvwxyz');

    for ($index = 0; $index < 10040; ++$index) {
        fwrite($handle, sprintf("[2026-10-01 10:00:00] app.INFO: Signed in as %s@example.test \n", $letters($index)));
    }

    fwrite($handle, str_repeat("[2026-10-01 11:00:00] app.WARNING: Slow query \n", 3));
    fclose($handle);

    $logs = service(LogViewerService::class);
    $groups = $logs->groups($logs->current());

    expect($groups['entries'])->toBe(10043)
        ->and($groups['total'])->toBe(10000)
        ->and($groups['capped'])->toBeTrue()
        ->and($groups['groups'][0])->toMatchArray(['count' => 3, 'message' => 'Slow query'])
        ->and($groups['groups'][1]['message'])->toBe('Signed in as '.$letters(10039).'@example.test');

    $this->get('/partitura/logs?view=groups')
        ->assertOk()
        ->assertSee('of more than 10,000 things logged, in 10,043 entries', false);

    expect(Console::call('partitura:logs', ['--group' => true, '--limit' => 2]))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['distinct'])->toBe(10000)
        ->and($data['hint'])->toContain('More than 10,000 different things');
});

it('reads a folder given from the root of the project, wherever it runs from', function (): void {
    $folder = logFolder(['dev.log' => sampleLog()]);
    $up = str_repeat('../', substr_count(trim(str_replace('\\', '/', (string) realpath(project_path())), '/'), '/') + 1);

    option('log_viewer.path', $up.ltrim((string) realpath($folder), '/'));

    $logs = service(LogViewerService::class);

    expect($logs->directory())->toStartWith(project_path())
        ->and(array_column($logs->files(), 'key'))->toBe(['dev.log']);

    $working = getcwd();
    chdir(sys_get_temp_dir());

    try {
        expect(array_column($logs->files(), 'key'))->toBe(['dev.log']);
        $this->get('/partitura/logs')->assertOk()->assertSee('Disk almost full', false);
    } finally {
        chdir($working);
    }
});

it('says the application writes to a file only when it does', function (): void {
    $folder = logFolder(['dev.log' => sampleLog(), 'worker.log' => "plain line\n"]);
    touch($folder.'/worker.log', time() - 60);

    // The logs of the application go nowhere in this folder.
    test()->application(['monolog' => ['handlers' => ['main' => ['type' => 'stream', 'path' => 'php://stderr']]]]);

    $logs = service(LogViewerService::class);

    expect(array_column($logs->files(), 'current'))->toBe([false, false])
        // The newest one is still the one that opens.
        ->and($logs->current()['key'])->toBe('dev.log');

    $this->get('/partitura/logs')
        ->assertOk()
        ->assertSee('Disk almost full', false)
        ->assertDontSee('The application writes here', false);

    expect(Console::call('partitura:logs', ['--files' => true]))->toBe(0)
        ->and(array_column(json_decode(Console::output(), true)['data']['files'], 'current'))->toBe([false, false]);
});

it('does not say a file read by line was filtered by level or by period', function (): void {
    logFolder(['dev.log' => sampleLog(), 'worker.log' => "Processing: App\\Jobs\\SendInvoice\nFailed: App\\Jobs\\SyncStock\n"]);

    expect(Console::call('partitura:logs', ['--file' => 'worker.log', '--level' => 'error', '--since' => '1h', '--search' => 'failed']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['format'])->toBe('plain')
        ->and($data['filters'])->toBe(['search' => 'failed'])
        ->and($data['hint'])->toContain('--level and --since were left out')
        ->and($data['entries'])->toBe([['message' => 'Failed: App\Jobs\SyncStock']]);

    expect(Console::call('partitura:logs', ['--level' => 'error', '--since' => '2026-10-01']))->toBe(0);

    $data = json_decode(Console::output(), true)['data'];

    expect($data['filters'])->toBe(['level' => 'error and worse', 'since' => '2026-10-01'])
        ->and($data)->not->toHaveKey('hint');
});

it('remembers what it read of a file for one request only', function (): void {
    logFolder(['dev.log' => sampleLog()]);
    $logs = service(LogViewerService::class);

    expect(service(LogViewerService::class))->toBe($logs);

    // What a worker does between two requests.
    test()->refresh();

    expect(service(LogViewerService::class))->not->toBe($logs);
});
