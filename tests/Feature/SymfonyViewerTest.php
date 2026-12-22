<?php

declare(strict_types=1);

use Partitura\Service\Symfony\DumpRecorder;
use Partitura\Service\Symfony\MailRecorder;
use Partitura\Service\SymfonyViewerService;
use Partitura\Support\App;
use Partitura\Support\Cache;
use Partitura\Tests\Support\Shop\ChargeCard;
use Partitura\Tests\Support\Shop\SendInvoice;
use Partitura\Tests\Support\Shop\ShipOrder;
use Partitura\Tests\Support\Shop\Tasks;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Symfony\Component\VarDumper\VarDumper;

/**
 * A folder outside the application for what the recorders keep, so a test
 * never reads — or leaves behind — the records of the shared skeleton.
 * Keeping is asked for by name: under `test` it is off unless it is.
 */
function recordFolder(bool $mail = true, bool $dumps = true): string
{
    $folder = sys_get_temp_dir().'/partitura-symfony-'.bin2hex(random_bytes(6));

    option('symfony_viewer.path', $folder);
    option('symfony_viewer.mail', $mail);
    option('symfony_viewer.dumps', $dumps);

    $GLOBALS['partitura_symfony_folders'][] = $folder;

    return $folder;
}

/**
 * Put a silent handler under the recorder, so a dump of a test is kept and
 * not printed over the output of the suite. Answers what reached it.
 */
function silentDumps(): ArrayObject
{
    $seen = new ArrayObject();

    VarDumper::setHandler(static function (mixed $var) use ($seen): void {
        $seen->append($var);
    });
    DumpRecorder::install();

    return $seen;
}

function sendMail(Email $mail): void
{
    $mailer = App::runtime()->optional('mailer');
    assert($mailer instanceof MailerInterface);
    $mailer->send($mail->from(new Address('app@example.test', 'The App')));
}

/**
 * Messenger on the database: one message that waits, one that is delayed,
 * one a worker holds, and one that failed.
 */
function messagesInTheDatabase(): void
{
    test()->application(['framework' => ['messenger' => [
        'failure_transport' => 'failed',
        'transports' => ['async' => 'doctrine://default', 'failed' => 'doctrine://default?queue_name=failed', 'now' => 'sync://'],
        'routing' => [SendInvoice::class => 'async', ChargeCard::class => ['async', 'now']],
    ]]]);

    $receivers = App::runtime()->optional('messenger.receivers');
    $receivers->get('async')->send(new Envelope(new SendInvoice()));
    $receivers->get('async')->send(new Envelope(new SendInvoice(43)));
    $receivers->get('async')->send(new Envelope(new ChargeCard(), [new DelayStamp(3_600_000)]));
    $receivers->get('async')->get();
    $receivers->get('failed')->send(new Envelope(new ChargeCard(), [
        new SentToFailureTransportStamp('async'),
        new RedeliveryStamp(3),
        ErrorDetailsStamp::create(new RuntimeException("Gateway refused password=hunter2-do-not-show\nand said no more")),
    ]));
}

afterEach(function (): void {
    foreach ($GLOBALS['partitura_symfony_folders'] ?? [] as $folder) {
        shell_exec('rm -rf '.escapeshellarg($folder));
    }

    $GLOBALS['partitura_symfony_folders'] = [];
});

it('puts Symfony in the Workspace group, under Logs', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $html = $this->get('/partitura')->assertOk()->getContent();

    expect($html)->toContain('>Symfony</a>')
        ->and(strpos($html, '>Symfony</a>'))->toBeGreaterThan(strpos($html, '>Logs</a>'))
        ->and(strpos($html, '>Symfony</a>'))->toBeLessThan(strpos($html, '>Git</a>'));
});

it('shows what each service runs on, and never a password', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->variable('SHOP_MAILER_DSN', 'smtp://mailer:smtp-pass-do-not-show@smtp.example.test:2525?verify_peer=0');
    $this->variable('SHOP_REDIS', 'redis://:redis-pass-do-not-show@cache.example.test:6380/2');
    $this->application(['framework' => [
        'mailer' => ['dsn' => '%env(SHOP_MAILER_DSN)%'],
        'messenger' => ['transports' => ['async' => 'sync://']],
        'cache' => ['app' => 'cache.adapter.array', 'default_redis_provider' => '%env(SHOP_REDIS)%', 'pools' => ['catalogue' => null]],
        'lock' => '%env(SHOP_REDIS)%',
    ]]);

    $drivers = collect(service(SymfonyViewerService::class)->drivers())->keyBy('service');

    expect($drivers['Mailer'])->toMatchArray(['name' => 'main', 'driver' => 'smtp', 'facts' => ['smtp.example.test:2525']])
        ->and($drivers['Database']['driver'])->toBe('pdo_sqlite')
        ->and($drivers['Database']['facts'])->toBe(['database var/database.sqlite'])
        ->and($drivers['Messenger'])->toMatchArray(['name' => 'async', 'driver' => 'sync'])
        ->and($drivers['Messenger']['note'])->toContain('nothing waits')
        ->and($drivers['Cache']['driver'])->toBe('array')
        ->and($drivers['Cache']['facts'])->toContain('pools catalogue')
        ->and($drivers['Lock'])->toMatchArray(['driver' => 'redis', 'facts' => ['cache.example.test:6380']])
        ->and($drivers['Session']['name'])->toBe('mock');

    $this->get('/partitura/symfony')
        ->assertOk()
        ->assertSee('smtp.example.test:2525', false)
        ->assertSee('A message is handled inside the request that dispatches it', false)
        ->assertSee('Scheduled tasks', false)
        ->assertDontSee('smtp-pass-do-not-show', false)
        ->assertDontSee('redis-pass-do-not-show', false);
});

it('names the variable that is missing, and still shows the rest', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->application(['framework' => ['mailer' => ['dsn' => '%env(SHOP_MISSING_DSN)%']]]);

    $drivers = collect(service(SymfonyViewerService::class)->drivers())->keyBy('service');

    expect($drivers['Mailer']['note'])->toContain('SHOP_MISSING_DSN')
        ->and($drivers['Cache']['driver'])->toBe('filesystem');

    $this->get('/partitura/symfony')->assertOk()->assertSee('SHOP_MISSING_DSN', false);
    $this->get('/partitura/symfony/mail')->assertOk();
});

it('says what is compiled and what is not', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->application(['twig' => ['default_path' => '%kernel.project_dir%/templates']]);
    mkdir(App::cachePath('twig/1a'), 0755, true);
    file_put_contents(App::cachePath('twig/1a/a.php'), '<?php // one');
    file_put_contents(App::cachePath('twig/1a/b.php'), '<?php // two');
    file_put_contents(project_path('.env.local.php'), "<?php return ['APP_ENV' => 'test'];");

    $caches = collect(service(SymfonyViewerService::class)->caches())->keyBy('key');

    expect($caches['variables']['cached'])->toBeTrue()
        ->and($caches['variables']['warning'])->toContain('.env.local.php')
        ->and($caches['container']['cached'])->toBeTrue()
        ->and($caches['container']['warning'])->toContain('Debug is off')
        ->and($caches['views']['state'])->toBe('2 compiled')
        ->and($caches)->not->toHaveKey('assets')
        ->and($caches['application']['state'])->toBe('filesystem');

    $this->get('/partitura/symfony')
        ->assertOk()
        ->assertSee('Caches', false)
        ->assertSee('bin/console cache:clear', false)
        ->assertSee('rm .env.local.php', false);

    unlink(project_path('.env.local.php'));
});

it('says when the compiled assets hide a change to them', function (): void {
    file_put_contents(project_path('importmap.php'), '<?php return [];');

    expect(collect(service(SymfonyViewerService::class)->caches())->firstWhere('key', 'assets'))->toMatchArray(['cached' => false, 'state' => 'Not compiled', 'warning' => null]);

    mkdir(project_path('public/assets'), 0755, true);
    file_put_contents(project_path('public/assets/manifest.json'), '{}');

    expect(collect(service(SymfonyViewerService::class)->caches())->firstWhere('key', 'assets')['warning'])->toContain('public/assets/');
});

it('counts what a file cache holds, and says when a pool does not answer', function (): void {
    Cache::put('customer:42', 'Ada', 60);
    Cache::put('customer:43', 'Grace', 60);

    $application = collect(service(SymfonyViewerService::class)->caches())->firstWhere('key', 'application');

    expect($application['cached'])->toBeTrue()
        ->and($application['detail'])->toContain('entries')->toContain('var/cache/pools');

    $this->variable('SHOP_CACHE', 'not-a-dsn');
    $this->application(['framework' => ['cache' => ['app' => 'cache.adapter.array', 'default_redis_provider' => 'redis://localhost']]]);

    expect(collect(service(SymfonyViewerService::class)->caches())->firstWhere('key', 'application')['detail'])->toContain('lost at the end of each request');
});

it('lists the scheduled tasks, the next one due first', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->application(['framework' => ['scheduler' => ['enabled' => true]]]);
    Tasks::$called = 0;

    $read = service(SymfonyViewerService::class)->schedule();
    $tasks = collect($read['tasks'])->keyBy('command');

    expect($read['error'])->toBeNull()
        ->and($read['schedules'])->toBe([['name' => 'default', 'tasks' => 4, 'stateful' => false, 'locked' => false, 'last_missed' => false]])
        ->and($read['tasks'][0]['command'])->toBe(Tasks::class.'::prune()')
        ->and($read['tasks'][0]['kind'])->toBe('service')
        ->and($read['tasks'][0]['expression'])->toContain('every 1 minute')
        ->and($tasks['bin/console invoices:send --force'])->toMatchArray(['kind' => 'console', 'expression' => '0 2 * * *', 'via' => []])
        ->and($tasks['bin/console invoices:send --force']['next_label'])->toEndWith('02:00')
        ->and($tasks[SendInvoice::class])->toMatchArray(['kind' => 'message', 'via' => ['async']])
        ->and($tasks['Callback']['kind'])->toBe('callback')
        // Asking what a callback gives would run it.
        ->and(Tasks::$called)->toBe(0);

    $this->get('/partitura/symfony/scheduler')
        ->assertOk()
        ->assertSee('bin/console invoices:send --force', false)
        ->assertSee('0 2 * * *', false)
        ->assertSee('via async', false)
        ->assertSee('scheduler_default', false)
        ->assertSee('does not remember its last run', false);

    $this->get('/partitura/symfony')->assertOk()->assertSee('Next: Partitura\Tests\Support\Shop\Tasks::prune()', false);
});

it('says so when nothing is scheduled', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    $this->get('/partitura/symfony/scheduler')
        ->assertOk()
        ->assertSee('No task is scheduled.', false);
});

it('counts a message that names its transport itself, unless the configuration routes it', function (array $routing, array $async, array $later): void {
    $this->application(['framework' => ['messenger' => [
        'transports' => ['async' => 'doctrine://default', 'later' => 'doctrine://default?queue_name=later'],
        'routing' => $routing,
    ]]]);
    $viewer = service(SymfonyViewerService::class);

    expect($viewer->messenger('async')['transport']['messages_routed'])->toBe($async)
        ->and($viewer->messenger('later')['transport']['messages_routed'])->toBe($later);
})->with([
    'the attribute alone' => [[], [ShipOrder::class], []],
    'beside another message' => [[SendInvoice::class => 'later'], [ShipOrder::class], [SendInvoice::class]],
    'the configuration says otherwise' => [[ShipOrder::class => 'later'], [], [ShipOrder::class]],
    'through its namespace' => [['Partitura\\Tests\\Support\\*' => 'later'], [], ['Partitura\\Tests\\Support\\*']],
])->skip(!class_exists(AsMessage::class), 'The attribute came with Symfony 7.2.');

it('shows the messages that wait, the ones a worker holds, and the ones that failed', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    messagesInTheDatabase();

    $messenger = service(SymfonyViewerService::class)->messenger();
    $transport = $messenger['transport'];

    expect($transport['error'])->toBeNull()
        ->and($transport['name'])->toBe('async')
        ->and($transport['totals'])->toBe(['waiting' => 1, 'delayed' => 1, 'running' => 1])
        ->and(array_column($transport['messages'], 'message'))->toEqualCanonicalizing([SendInvoice::class, SendInvoice::class, ChargeCard::class])
        ->and(array_column($transport['messages'], 'state'))->toEqualCanonicalizing(['running', 'waiting', 'delayed'])
        ->and($transport['messages'][2])->toMatchArray(['message' => ChargeCard::class, 'state' => 'delayed'])
        ->and($transport['messages_routed'])->toContain(ChargeCard::class, SendInvoice::class)
        ->and($messenger['failed']['count'])->toBe(1)
        ->and($messenger['failed']['messages'][0])->toMatchArray(['message' => ChargeCard::class, 'transport' => 'failed', 'from' => 'async']);

    $this->get('/partitura/symfony/messenger')
        ->assertOk()
        ->assertSee(SendInvoice::class, false)
        ->assertSee('Running', false)
        ->assertSee('Delayed', false)
        ->assertSee('RuntimeException: Gateway refused', false)
        ->assertSee('bin/console messenger:failed:retry '.$messenger['failed']['messages'][0]['id'], false)
        ->assertSee('bin/console messenger:consume async', false)
        ->assertDontSee('hunter2-do-not-show', false);

    $this->get('/partitura/symfony')
        ->assertOk()
        ->assertSee('Messages waiting', false)
        ->assertSee('Last: <span title="'.ChargeCard::class.'">ChargeCard</span>', false);
});

it('reads another transport when it is asked for, and only one that is configured', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    messagesInTheDatabase();

    $this->get('/partitura/symfony/messenger?transport=now')
        ->assertOk()
        ->assertSee('nothing ever waits here', false)
        // The failed messages belong to no transport of the page: they stay.
        ->assertSee('Gateway refused', false);

    expect(service(SymfonyViewerService::class)->messenger('no-such-transport')['transport']['name'])->toBe('async')
        ->and(service(SymfonyViewerService::class)->messenger('failed')['transport']['totals']['waiting'])->toBe(1);
});

it('tells a table that is not there yet from a database that does not answer', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $this->application(['framework' => ['messenger' => ['failure_transport' => 'failed', 'transports' => ['async' => 'doctrine://default?auto_setup=0', 'failed' => 'doctrine://default?queue_name=failed&auto_setup=0']]]]);

    $this->get('/partitura/symfony/messenger')
        ->assertOk()
        ->assertSee('Messenger creates it with the first message', false)
        ->assertSee('No message failed.', false);

    $this->variable('DATABASE_URL', 'sqlite:////no/such/folder/shop.sqlite');

    $this->get('/partitura/symfony/messenger')
        ->assertOk()
        ->assertSee('did not answer', false)
        ->assertSee('bin/console messenger:setup-transports', false);

    $this->get('/partitura/symfony')->assertOk()->assertSee('The transport did not answer.', false);
});

it('keeps the mail the application sends', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    file_put_contents(project_path('templates/invoice.html.twig'), '<html><head><title>Invoice</title></head><body><h1>Invoice {{ number }}</h1><a href="https://app.example.test/invoices/42">Open</a><script>alert(1)</script></body></html>');
    $this->application(['twig' => ['default_path' => '%kernel.project_dir%/templates']]);
    $folder = recordFolder();

    sendMail((new Email())->to(new Address('ada@example.test', 'Ada Lovelace'))->cc('grace@example.test')->subject('Welcome')->text('Welcome aboard, Ada.'));
    sendMail((new TemplatedEmail())->to('ada@example.test')->subject('Your invoice')->htmlTemplate('invoice.html.twig')->context(['number' => 42])->attach('PDF-BYTES', 'invoice-42.pdf', 'application/pdf'));

    $mail = service(SymfonyViewerService::class)->mail();

    expect($mail['recording'])->toBeTrue()
        ->and($mail['transport'])->toBe('null')
        ->and($mail['records'])->toHaveCount(2)
        ->and($mail['records'][0]['subject'])->toBe('Your invoice')
        ->and($mail['records'][0]['source'])->toBe('invoice.html.twig')
        ->and($mail['records'][0]['attachments'])->toBe([['name' => 'invoice-42.pdf', 'type' => 'application/pdf', 'size' => 9]])
        ->and($mail['records'][1]['subject'])->toBe('Welcome')
        ->and($mail['records'][1]['to'])->toBe([['address' => 'ada@example.test', 'name' => 'Ada Lovelace']])
        ->and($mail['records'][1]['from'])->toBe([['address' => 'app@example.test', 'name' => 'The App']])
        ->and($mail['records'][1]['message_id'])->not->toBe('')
        // The folder keeps itself out of the repository.
        ->and(file_get_contents($folder.'/.gitignore'))->toBe("*\n");

    $this->get('/partitura/symfony/mail')
        ->assertOk()
        ->assertSee('Your invoice', false)
        ->assertSee('Welcome', false)
        ->assertSee('ada@example.test', false)
        ->assertSee('invoice.html.twig', false)
        ->assertSee('1 attachment', false)
        ->assertSee('Every mail sent is kept', false);

    // The text of a mail, with who it went to.
    $this->get('/partitura/symfony/mail/'.$mail['records'][1]['id'])
        ->assertOk()
        ->assertSee('Ada Lovelace &lt;ada@example.test&gt;', false)
        ->assertSee('grace@example.test', false)
        ->assertSee('Welcome aboard, Ada.', false)
        ->assertDontSee('<iframe', false);

    // The HTML of a mail only ever inside a frame that runs no script.
    $html = $this->get('/partitura/symfony/mail/'.$mail['records'][0]['id'])
        ->assertOk()
        ->assertSee('invoice-42.pdf', false)
        ->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false)
        ->assertSee('&lt;head&gt;&lt;base target=&quot;_blank&quot;&gt;&lt;title&gt;Invoice', false)
        ->assertSee('&lt;h1&gt;Invoice 42&lt;/h1&gt;', false)
        ->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('PDF-BYTES');

    $this->get('/partitura/symfony')->assertOk()->assertSee('Mail kept', false)->assertSee('Every mail sent is kept.', false);
});

it('opens no mail that is not one of the folder', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    $folder = recordFolder();

    sendMail((new Email())->to('ada@example.test')->subject('One')->text('One'));
    file_put_contents($folder.'/secret.json', '{"subject":"not a record"}');

    $id = service(SymfonyViewerService::class)->mail()['records'][0]['id'];

    $this->get('/partitura/symfony/mail/'.$id)->assertOk();
    $this->get('/partitura/symfony/mail/'.substr($id, 0, -1).(str_ends_with($id, '0') ? '1' : '0'))->assertNotFound();
    $this->get('/partitura/symfony/mail/secret')->assertNotFound();
    $this->get('/partitura/symfony/mail/..%2Fsecret')->assertNotFound();

    expect(service(SymfonyViewerService::class)->message('../mail/'.$id))->toBeNull()
        ->and(service(SymfonyViewerService::class)->mail()['records'])->toHaveCount(1);
});

it('keeps only the newest records, and forgets them all when asked', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    recordFolder();
    option('symfony_viewer.keep', 2);

    foreach (['First', 'Second', 'Third'] as $subject) {
        sendMail((new Email())->to('ada@example.test')->subject($subject)->text($subject));
    }

    $store = service(MailRecorder::class)->store();

    expect(array_column($store->all(), 'subject'))->toBe(['Third', 'Second'])
        ->and(glob($store->directory().'/*'))->toHaveCount(4);

    $this->post('/partitura/symfony/mail/clear')
        ->assertRedirect('/partitura/symfony/mail')
        ->assertSessionHas('partitura_success', 'Forgot 2 mails.');

    expect($store->count())->toBe(0)
        ->and(glob($store->directory().'/*'))->toBe([]);

    $this->get('/partitura/symfony/mail')->assertOk()->assertSee('No mail yet.', false)->assertDontSee('Forget them all', false);
});

it('keeps the mail on a developer machine only, unless it is asked for', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    recordFolder();
    option('symfony_viewer.mail', null);

    $send = static fn () => sendMail((new Email())->to('ada@example.test')->subject('Reset')->text('Reset link'));
    $store = service(MailRecorder::class)->store();

    // While the tests of a project run, nothing is kept.
    $send();
    expect($store->count())->toBe(0);

    $this->get('/partitura/symfony/mail')->assertOk()->assertSee('Mail is not kept here', false);

    $this->environment('dev');
    $send();
    expect($store->count())->toBe(1);

    option('symfony_viewer.mail', false);
    $send();
    expect($store->count())->toBe(1);

    $this->get('/partitura/symfony/mail')->assertOk()->assertSee('Keeping the mail is switched off.', false);

    // A shared host: never by default.
    $this->environment('staging');
    option('symfony_viewer.mail', null);
    $send();
    expect($store->count())->toBe(1);

    // Kept where the page is served — behind the sign-in — when it is asked for.
    option('symfony_viewer.mail', true);
    $send();
    expect($store->count())->toBe(2);

    // Never where the page is closed: production without PARTITURA_FORCE_IN_PROD.
    $this->environment('prod');
    $send();
    expect($store->count())->toBe(2);
});

it('sends the mail all the same when it cannot be kept', function (): void {
    recordFolder();
    $blocked = sys_get_temp_dir().'/partitura-symfony-blocked-'.bin2hex(random_bytes(6));
    $GLOBALS['partitura_symfony_folders'][] = $blocked;
    file_put_contents($blocked, 'a file where the folder should be');
    option('symfony_viewer.path', $blocked);

    sendMail((new Email())->to('ada@example.test')->subject('Still sent')->text('Still sent'));

    expect(service(MailRecorder::class)->store()->count())->toBe(0);
});

it('keeps what dump() prints, with the line that dumped it', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    recordFolder();
    $seen = silentDumps();

    $line = __LINE__ + 1;
    dump(['customer' => 'Ada', 'total' => 42]);
    dump('second');

    $dumps = service(SymfonyViewerService::class)->dumps();

    expect($dumps['recording'])->toBeTrue()
        ->and($dumps['records'])->toHaveCount(2)
        ->and($dumps['records'][1]['text'])->toContain('"customer" => "Ada"', '"total" => 42')
        ->and($dumps['records'][1]['file'])->toEndWith('tests/Feature/SymfonyViewerTest.php')
        ->and($dumps['records'][1]['line'])->toBe($line)
        ->and($dumps['records'][1]['context'])->toStartWith('bin/console')
        ->and($dumps['records'][0]['text'])->toBe('"second"')
        // The handler that was there still gets every value.
        ->and($seen)->toHaveCount(2)
        ->and($seen[0])->toBe(['customer' => 'Ada', 'total' => 42]);

    $this->get('/partitura/symfony/dumps')
        ->assertOk()
        ->assertSee('&quot;customer&quot; =&gt; &quot;Ada&quot;', false)
        ->assertSee('SymfonyViewerTest.php:'.$line, false)
        ->assertSee('Every dump is kept', false)
        // Nothing stands between dump() and the recorder here; Herd would.
        ->assertDontSee('is taking the dumps', false);

    expect(DumpRecorder::takenBy())->toBeNull();

    $this->post('/partitura/symfony/dumps/clear')
        ->assertRedirect('/partitura/symfony/dumps')
        ->assertSessionHas('partitura_success', 'Forgot 2 dumps.');

    $this->get('/partitura/symfony/dumps')->assertOk()->assertSee('No dump yet.', false);
});

it('names the template and the line of a dump written in Twig', function (): void {
    file_put_contents(project_path('templates/order.html.twig'), "<h1>Order</h1>\n\n<p>\n    {% dump total %}\n</p>\n");
    $this->application(['twig' => ['default_path' => '%kernel.project_dir%/templates'], 'debug' => []]);
    recordFolder();
    silentDumps();

    App::runtime()->optional('twig')->render('order.html.twig', ['total' => 42]);

    $record = service(DumpRecorder::class)->store()->all()[0];

    expect($record['file'])->toBe('templates/order.html.twig')
        ->and($record['line'])->toBe(4)
        ->and($record['text'])->toBe('42');
});

it('stays in front of the handler DebugBundle puts in place at the first dump', function (): void {
    $this->application(['debug' => []]);
    recordFolder();

    // The first one makes the bundle set another handler over this one.
    dump('first');
    dump('second');
    dump('third');

    expect(array_column(service(DumpRecorder::class)->store()->all(), 'text'))->toBe(['"third"', '"second"', '"first"']);

    // What it would print when the process ends is not for the suite.
    $collector = $this->container()->get('data_collector.dump');
    $collector->reset();
});

it('stands in front of the dump handler once, whatever was there', function (): void {
    recordFolder();
    $seen = silentDumps();

    // Asked again — as every kernel of a test suite does — it does
    // not wrap itself.
    DumpRecorder::install();
    DumpRecorder::install();
    dump('once');

    expect($seen)->toHaveCount(1)
        ->and(service(DumpRecorder::class)->store()->count())->toBe(1);

    // With no handler before it, the component picks its own and the
    // recorder stays in front of it.
    $output = CliDumper::$defaultOutput;
    CliDumper::$defaultOutput = 'php://memory';

    try {
        VarDumper::setHandler(null);
        DumpRecorder::install();
        dump('twice');
        dump('thrice');
    } finally {
        CliDumper::$defaultOutput = $output;
    }

    expect($seen)->toHaveCount(1)
        ->and(array_column(service(DumpRecorder::class)->store()->all(), 'text'))->toBe(['"thrice"', '"twice"', '"once"']);
});

it('keeps no dump where it is not asked to', function (): void {
    recordFolder(dumps: false);
    $seen = silentDumps();

    dump('not kept');

    option('symfony_viewer.dumps', null);
    dump('not kept while the tests run');

    expect($seen)->toHaveCount(2)
        ->and(service(DumpRecorder::class)->store()->count())->toBe(0);

    $this->environment('dev');
    dump('kept on a developer machine');

    expect(service(DumpRecorder::class)->store()->count())->toBe(1);
});

it('stays behind the dashboard sign-in on a shared environment, for admins and developers', function (): void {
    $this->console('partitura:install')->assertSuccessful();
    recordFolder();

    sharedHost();

    foreach (['', '/scheduler', '/messenger', '/mail', '/dumps'] as $tab) {
        $this->get('/partitura/symfony'.$tab)->assertStatus(503);
    }

    dashboardUser('andrea');
    dashboardUser('pm', 'correct-horse-battery', 'pm');

    $this->get('/partitura/symfony')->assertRedirect('/partitura/login');

    signInDashboard('pm')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertDontSee('>Symfony</a>', false);
    $this->get('/partitura/symfony/mail')->assertForbidden();
    dashboardPost('/partitura/symfony/mail/clear')->assertForbidden();
    dashboardPost('/partitura/logout');

    signInDashboard('andrea')->assertRedirect();
    $this->get('/partitura')->assertOk()->assertSee('>Symfony</a>', false);

    foreach (['', '/scheduler', '/messenger', '/mail', '/dumps'] as $tab) {
        $this->get('/partitura/symfony'.$tab)->assertOk();
    }

    option('symfony_viewer.dumps', null);

    $this->get('/partitura/symfony/dumps')
        ->assertOk()
        ->assertSee('kept only on a developer', false)
        ->assertSee('PARTITURA_SYMFONY_VIEWER_DUMPS=true', false);
});

it('hides the Symfony page in production and when it is switched off', function (): void {
    $this->console('partitura:install')->assertSuccessful();

    option('symfony_viewer.enabled', false);

    $this->get('/partitura/symfony')->assertNotFound();
    $this->get('/partitura/symfony/mail')->assertNotFound();
    $this->get('/partitura')->assertOk()->assertDontSee('>Symfony</a>', false);

    option('symfony_viewer.enabled', true);
    $this->environment('prod');

    $this->get('/partitura/symfony')->assertNotFound();
    $this->get('/partitura/symfony/messenger')->assertNotFound();
    $this->withSession(['_token' => 'symfony-viewer-test']);
    $this->post('/partitura/symfony/dumps/clear', ['_token' => 'symfony-viewer-test'])->assertNotFound();
});
